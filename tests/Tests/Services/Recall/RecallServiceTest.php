<?php

/**
 * Tests how recalls and their progress log are stored.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recall;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Services\Recall\LastVisit;
use OpenEMR\Services\Recall\OpenRecall;
use OpenEMR\Services\Recall\RecallBoardSettings;
use OpenEMR\Services\Recall\RecallDetails;
use OpenEMR\Services\Recall\RecallProgressType;
use OpenEMR\Services\Recall\RecallService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RecallServiceTest extends TestCase
{
    /** Seven digits on purpose: the progress key "recall_<pid>" used to be cut off after four. */
    private const PID = 9914301;

    private const OTHER_PID = 9914302;

    private const USER_ID = 77;

    /** Encounter numbers for the fixtures, far above anything a test database hands out. */
    private const ENCOUNTER_BASE = 991430000;

    private RecallService $service;

    private int $encounterCount = 0;

    protected function setUp(): void
    {
        $this->removeFixtures();
        $this->service = new RecallService();
    }

    protected function tearDown(): void
    {
        $this->removeFixtures();
    }

    #[Test]
    public function aPatientCanHaveSeveralRecalls(): void
    {
        $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));

        $this->assertEquals(
            [
                ['r_eventDate' => '2027-03-01', 'r_reason' => 'Vaccination', 'r_provider' => 5, 'r_facility' => 3, 'r_status' => 'open'],
                ['r_eventDate' => '2027-05-01', 'r_reason' => 'Medication review', 'r_provider' => 5, 'r_facility' => 3, 'r_status' => 'open'],
            ],
            $this->recalls(self::PID),
        );
    }

    #[Test]
    public function updatingARecallLeavesThePatientsOtherRecallsAlone(): void
    {
        $first = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));

        $this->service->update($first, $this->details('2027-04-15', 'Second dose'));

        $this->assertSame(['Second dose', 'Medication review'], array_column($this->recalls(self::PID), 'r_reason'));
        $this->assertSame(['2027-04-15', '2027-05-01'], array_column($this->recalls(self::PID), 'r_eventDate'));
    }

    #[Test]
    public function completingARecallKeepsItAndItsProgress(): void
    {
        $recallId = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->recordProgress($recallId, RecallProgressType::Phone, self::USER_ID, '');

        $this->service->complete($recallId, self::USER_ID);

        $row = QueryUtils::querySingleRow("SELECT r_status, r_completed_at, r_completed_by FROM medex_recalls WHERE r_ID = ?", [$recallId]);
        $this->assertIsArray($row);
        $this->assertSame('done', $row['r_status']);
        $this->assertNotNull($row['r_completed_at']);
        $this->assertEquals(self::USER_ID, $row['r_completed_by']);
        $this->assertCount(1, $this->progress(self::PID));
    }

    #[Test]
    public function completingOneRecallLeavesTheOtherOpen(): void
    {
        $vaccination = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));

        $this->service->complete($vaccination, self::USER_ID);

        $this->assertSame(['done', 'open'], array_column($this->recalls(self::PID), 'r_status'));
    }

    #[Test]
    public function aCompletedRecallCanBeReopened(): void
    {
        $recallId = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->complete($recallId, self::USER_ID);

        $this->service->reopen($recallId);

        $row = QueryUtils::querySingleRow("SELECT r_status, r_completed_at, r_completed_by FROM medex_recalls WHERE r_ID = ?", [$recallId]);
        $this->assertSame(['r_status' => 'open', 'r_completed_at' => null, 'r_completed_by' => null], $row);
    }

    #[Test]
    public function logsProgressAgainstTheRecallAndUnderThePatientsKey(): void
    {
        $recallId = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));

        $this->service->recordProgress($recallId, RecallProgressType::Notes, self::USER_ID, 'Left a message');

        $this->assertEquals(
            [['msg_recall_id' => $recallId, 'msg_type' => 'notes', 'msg_reply' => '77', 'msg_extra_text' => 'Left a message']],
            $this->progress(self::PID),
        );
    }

    #[Test]
    public function ignoresProgressForARecallThatDoesNotExist(): void
    {
        $recallId = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->delete($recallId);

        $this->service->recordProgress($recallId, RecallProgressType::Phone, self::USER_ID, '');

        $this->assertSame([], $this->progress(self::PID));
    }

    #[Test]
    public function deletingARecallRemovesOnlyThatRecallAndItsProgress(): void
    {
        $vaccination = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $review = $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));
        $this->service->recordProgress($vaccination, RecallProgressType::Labels, self::USER_ID, 'Label printed locally');
        $this->service->recordProgress($review, RecallProgressType::Phone, self::USER_ID, '');
        $other = $this->service->create(self::OTHER_PID, $this->details('2027-04-01', 'Check-up'));
        $this->service->recordProgress($other, RecallProgressType::Phone, self::USER_ID, '');

        $this->service->delete($vaccination);

        $this->assertSame(['Medication review'], array_column($this->recalls(self::PID), 'r_reason'));
        $this->assertEquals([$review], array_column($this->progress(self::PID), 'msg_recall_id'));
        $this->assertCount(1, $this->recalls(self::OTHER_PID));
        $this->assertCount(1, $this->progress(self::OTHER_PID));
    }

    #[Test]
    public function progressWithoutARecallIdGoesWithThePatientsLastRecall(): void
    {
        $vaccination = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $review = $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));
        // what the MedEx service writes: the patient key only
        QueryUtils::sqlStatementThrowException(
            "INSERT INTO medex_outgoing (msg_pid, msg_pc_eid, msg_type, msg_reply) VALUES (?, ?, 'SMS', 'SENT')",
            [self::PID, RecallService::progressKey(self::PID)],
        );

        $this->service->delete($vaccination);
        $this->assertCount(1, $this->progress(self::PID));

        $this->service->delete($review);
        $this->assertSame([], $this->progress(self::PID));
    }

    #[Test]
    public function knowsWhichPatientARecallBelongsTo(): void
    {
        $recallId = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));

        $this->assertSame(self::PID, $this->service->patientIdOf($recallId));
        $this->assertSame([$recallId], $this->service->recallIdsOfPatient(self::PID));

        $this->service->delete($recallId);

        $this->assertNull($this->service->patientIdOf($recallId));
    }

    #[Test]
    public function storesTheRecallType(): void
    {
        $recallId = $this->service->create(self::PID, $this->details('2027-03-01', 'Second dose', 'vaccination'));

        $this->assertEquals(
            [new OpenRecall($recallId, '2027-03-01', 'vaccination', 'Second dose')],
            $this->service->openRecallsOfPatient(self::PID),
        );

        $this->service->update($recallId, $this->details('2027-03-01', 'Second dose', ''));
        $this->assertSame('', $this->service->openRecallsOfPatient(self::PID)[0]->type);
    }

    #[Test]
    public function listsOnlyThePatientsOpenRecallsEarliestFirst(): void
    {
        $later = $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));
        $earlier = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $done = $this->service->create(self::PID, $this->details('2027-01-01', 'Check-up'));
        $this->service->complete($done, self::USER_ID);
        $this->service->create(self::OTHER_PID, $this->details('2027-02-01', 'Check-up'));

        $this->assertSame([$earlier, $later], array_map(static fn(OpenRecall $r): int => $r->id, $this->service->openRecallsOfPatient(self::PID)));
    }

    #[Test]
    public function completesTheTickedRecallsOfThePatientOnly(): void
    {
        $vaccination = $this->service->create(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $review = $this->service->create(self::PID, $this->details('2027-05-01', 'Medication review'));
        $other = $this->service->create(self::OTHER_PID, $this->details('2027-04-01', 'Check-up'));

        $this->service->completeForPatient(self::PID, [$vaccination, $other], self::USER_ID);

        $this->assertSame(['done', 'open'], array_column($this->recalls(self::PID), 'r_status'));
        $this->assertSame(['open'], array_column($this->recalls(self::OTHER_PID), 'r_status'));
        $this->assertSame([$review], array_map(static fn(OpenRecall $r): int => $r->id, $this->service->openRecallsOfPatient(self::PID)));
    }

    #[Test]
    public function theLastVisitIsTheLatestEncounterUpToToday(): void
    {
        $this->assertNull($this->service->lastVisit(self::PID));

        $this->addEncounter('2025-01-10 09:00:00', 4, 3);
        $this->addEncounter('2025-06-20 11:30:00', 5, 6);
        $this->addEncounter((new \DateTimeImmutable('+10 days'))->format('Y-m-d') . ' 10:00:00', 7, 8);

        $this->assertEquals(new LastVisit('2025-06-20', 5, 6), $this->service->lastVisit(self::PID));
    }

    #[Test]
    public function theNextAppointmentIgnoresPastAndCancelledOnes(): void
    {
        $this->assertNull($this->service->nextAppointmentDate(self::PID));

        $in = static fn(int $days): string => (new \DateTimeImmutable("$days days"))->format('Y-m-d');
        $this->addAppointment($in(-5), '-');
        $this->addAppointment($in(3), 'x');
        $this->addAppointment($in(20), '-');
        $this->addAppointment($in(9), '-');

        $this->assertSame($in(9), $this->service->nextAppointmentDate(self::PID));
    }

    #[Test]
    public function rejectsARecallWithoutAValidDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        RecallDetails::fromForm(['new_reason' => 'Vaccination'], '2027-02-30');
    }

    #[Test]
    public function readsTheRecallFormFields(): void
    {
        $details = RecallDetails::fromForm(
            ['new_reason' => 'Vaccination', 'new_provider' => '5', 'new_facility' => '3', 'new_type' => 'vaccination'],
            '2027-03-01',
        );

        $this->assertEquals($this->details('2027-03-01', 'Vaccination', 'vaccination'), $details);
    }

    private function details(string $date, string $reason, string $type = ''): RecallDetails
    {
        return new RecallDetails(new \DateTimeImmutable($date), $reason, 5, 3, $type);
    }

    private function addEncounter(string $date, int $providerId, int $facilityId): void
    {
        QueryUtils::sqlInsert(
            "INSERT INTO form_encounter (pid, encounter, date, provider_id, facility_id) VALUES (?, ?, ?, ?, ?)",
            [self::PID, self::ENCOUNTER_BASE + ++$this->encounterCount, $date, $providerId, $facilityId],
        );
    }

    private function addAppointment(string $date, string $status): void
    {
        QueryUtils::sqlInsert(
            "INSERT INTO openemr_postcalendar_events (pc_catid, pc_multiple, pc_aid, pc_pid, pc_title, pc_time, pc_eventDate, pc_endDate, pc_startTime, pc_endTime, pc_duration, pc_facility, pc_apptstatus)
             VALUES (5, 0, '1', ?, 'PHPUnit recall test', NOW(), ?, ?, '10:00:00', '10:15:00', 900, 3, ?)",
            [(string) self::PID, $date, $date, $status],
        );
    }

    /**
     * @return list<array<mixed>>
     */
    private function recalls(int $pid): array
    {
        return QueryUtils::fetchRecords(
            "SELECT r_eventDate, r_reason, r_provider, r_facility, r_status FROM medex_recalls WHERE r_pid = ? ORDER BY r_ID",
            [$pid],
        );
    }

    #[Test]
    public function boardSettingsAreStoredAsGlobalsAndCanBeChanged(): void
    {
        $names = array_keys((new RecallBoardSettings())->toGlobals());
        $placeholders = implode(', ', array_fill(0, count($names), '?'));
        $before = QueryUtils::fetchRecords("SELECT gl_name, gl_index, gl_value FROM globals WHERE gl_name IN ($placeholders)", $names);
        $stored = static fn(): array => array_column(
            QueryUtils::fetchRecords("SELECT gl_name, gl_value FROM globals WHERE gl_index = 0 AND gl_name IN ($placeholders)", $names),
            'gl_value',
            'gl_name',
        );

        try {
            $this->service->saveBoardSettings(new RecallBoardSettings(false, true, true));
            $this->assertEquals(['rcb_show_mail' => '0', 'rcb_show_phone' => '1', 'rcb_require_type' => '1'], $stored());

            $this->service->saveBoardSettings(new RecallBoardSettings(true, false, false));
            $this->assertEquals(['rcb_show_mail' => '1', 'rcb_show_phone' => '0', 'rcb_require_type' => '0'], $stored());
        } finally {
            QueryUtils::sqlStatementThrowException("DELETE FROM globals WHERE gl_name IN ($placeholders)", $names);
            foreach ($before as $row) {
                QueryUtils::sqlStatementThrowException(
                    "INSERT INTO globals (gl_name, gl_index, gl_value) VALUES (?, ?, ?)",
                    [$row['gl_name'], $row['gl_index'], $row['gl_value']],
                );
            }
        }
    }

    /**
     * @return list<array<mixed>>
     */
    private function progress(int $pid): array
    {
        return QueryUtils::fetchRecords(
            "SELECT msg_recall_id, msg_type, msg_reply, msg_extra_text FROM medex_outgoing WHERE msg_pc_eid = ? ORDER BY msg_uid",
            [RecallService::progressKey($pid)],
        );
    }

    private function removeFixtures(): void
    {
        QueryUtils::sqlStatementThrowException("DELETE FROM form_encounter WHERE pid IN (?, ?)", [self::PID, self::OTHER_PID]);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM openemr_postcalendar_events WHERE pc_pid IN (?, ?)",
            [(string) self::PID, (string) self::OTHER_PID],
        );
        foreach ([self::PID, self::OTHER_PID] as $pid) {
            QueryUtils::sqlStatementThrowException("DELETE FROM medex_recalls WHERE r_pid = ?", [$pid]);
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM medex_outgoing WHERE msg_pc_eid = ?",
                [RecallService::progressKey($pid)],
            );
        }
    }
}

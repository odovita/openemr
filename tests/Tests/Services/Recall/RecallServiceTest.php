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
use OpenEMR\Services\Recall\RecallDetails;
use OpenEMR\Services\Recall\RecallProgressType;
use OpenEMR\Services\Recall\RecallService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RecallServiceTest extends TestCase
{
    /** medex_outgoing.msg_pc_eid is varchar(11), so "recall_<pid>" only fits a four-digit patient id. */
    private const PID = 9301;

    private const OTHER_PID = 9302;

    private const USER_ID = 77;

    private RecallService $service;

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
    public function storesTheRecallForThePatient(): void
    {
        $recallId = $this->service->replaceForPatient(self::PID, $this->details('2027-03-01', 'Vaccination'));

        $this->assertEquals(
            [[
                'r_ID' => $recallId,
                'r_eventDate' => '2027-03-01',
                'r_reason' => 'Vaccination',
                'r_provider' => 5,
                'r_facility' => 3,
            ]],
            $this->recalls(self::PID),
        );
    }

    #[Test]
    public function aSecondRecallReplacesTheFirstAndItsProgress(): void
    {
        $this->service->replaceForPatient(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->recordProgress(self::PID, RecallProgressType::Phone, self::USER_ID, '');

        $this->service->replaceForPatient(self::PID, $this->details('2027-05-01', 'Medication review'));

        $this->assertSame(['Medication review'], array_column($this->recalls(self::PID), 'r_reason'));
        $this->assertSame([], $this->progress(self::PID));
    }

    #[Test]
    public function logsProgressUnderThePatientsRecallKey(): void
    {
        $this->service->replaceForPatient(self::PID, $this->details('2027-03-01', 'Vaccination'));

        $this->service->recordProgress(self::PID, RecallProgressType::Notes, self::USER_ID, 'Left a message');

        $this->assertSame(
            [['msg_type' => 'notes', 'msg_reply' => '77', 'msg_extra_text' => 'Left a message']],
            $this->progress(self::PID),
        );
    }

    #[Test]
    public function deletesTheRecallAndItsProgressButNotAnotherPatients(): void
    {
        $this->service->replaceForPatient(self::PID, $this->details('2027-03-01', 'Vaccination'));
        $this->service->recordProgress(self::PID, RecallProgressType::Labels, self::USER_ID, 'Label printed locally');
        $this->service->replaceForPatient(self::OTHER_PID, $this->details('2027-04-01', 'Check-up'));
        $this->service->recordProgress(self::OTHER_PID, RecallProgressType::Phone, self::USER_ID, '');

        $this->service->delete(self::PID);

        $this->assertSame([], $this->recalls(self::PID));
        $this->assertSame([], $this->progress(self::PID));
        $this->assertCount(1, $this->recalls(self::OTHER_PID));
        $this->assertCount(1, $this->progress(self::OTHER_PID));
    }

    #[Test]
    public function doesNotDeleteARecallThatBelongsToAnotherPatient(): void
    {
        $recallId = $this->service->replaceForPatient(self::OTHER_PID, $this->details('2027-04-01', 'Check-up'));

        $this->service->delete(self::PID, $recallId);

        $this->assertCount(1, $this->recalls(self::OTHER_PID));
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
            ['new_reason' => 'Vaccination', 'new_provider' => '5', 'new_facility' => '3'],
            '2027-03-01',
        );

        $this->assertEquals($this->details('2027-03-01', 'Vaccination'), $details);
    }

    private function details(string $date, string $reason): RecallDetails
    {
        return new RecallDetails(new \DateTimeImmutable($date), $reason, 5, 3);
    }

    /**
     * @return list<array<mixed>>
     */
    private function recalls(int $pid): array
    {
        return QueryUtils::fetchRecords(
            "SELECT r_ID, r_eventDate, r_reason, r_provider, r_facility FROM medex_recalls WHERE r_pid = ? ORDER BY r_ID",
            [$pid],
        );
    }

    /**
     * @return list<array<mixed>>
     */
    private function progress(int $pid): array
    {
        return QueryUtils::fetchRecords(
            "SELECT msg_type, msg_reply, msg_extra_text FROM medex_outgoing WHERE msg_pc_eid = ? ORDER BY msg_uid",
            [RecallService::progressKey($pid)],
        );
    }

    private function removeFixtures(): void
    {
        foreach ([self::PID, self::OTHER_PID] as $pid) {
            QueryUtils::sqlStatementThrowException("DELETE FROM medex_recalls WHERE r_pid = ?", [$pid]);
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM medex_outgoing WHERE msg_pc_eid = ?",
                [RecallService::progressKey($pid)],
            );
        }
    }
}

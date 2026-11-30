<?php

/**
 * Stores recalls (reminders to bring a patient back) and the steps staff log against them.
 *
 * A patient can have several recalls, each open or done. Recalls live in medex_recalls and their
 * progress log in medex_outgoing. The Recall Board in library/MedEx/API.php delegates here.
 *
 * Deliberately does not extend {@see \OpenEMR\Services\BaseService}: the tables have no UUID and
 * none of BaseService's search, insert and update machinery applies to them.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

use OpenEMR\Common\Database\QueryUtils;

class RecallService
{
    /** The list (Administration > Lists) that holds the recall types. */
    public const TYPE_LIST = 'recall_type';

    /**
     * Adds a recall for a patient. Other recalls of the patient are left alone.
     *
     * @return int the id of the new recall
     */
    public function create(int $pid, RecallDetails $details): int
    {
        return QueryUtils::sqlInsert(
            "INSERT INTO medex_recalls (r_pid, r_type, r_reason, r_eventDate, r_provider, r_facility) VALUES (?, ?, ?, ?, ?, ?)",
            [$pid, $details->type, $details->reason, $details->dueDate->format('Y-m-d'), $details->providerId, $details->facilityId],
        );
    }

    public function update(int $recallId, RecallDetails $details): void
    {
        // r_created = r_created keeps the creation time; the column otherwise updates itself.
        QueryUtils::sqlStatementThrowException(
            "UPDATE medex_recalls SET r_type = ?, r_reason = ?, r_eventDate = ?, r_provider = ?, r_facility = ?, r_created = r_created WHERE r_ID = ?",
            [$details->type, $details->reason, $details->dueDate->format('Y-m-d'), $details->providerId, $details->facilityId, $recallId],
        );
    }

    /**
     * Marks a recall as done. It leaves the board's open list but is kept with its progress log.
     */
    public function complete(int $recallId, int $userId): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE medex_recalls SET r_status = ?, r_completed_at = NOW(), r_completed_by = ?, r_created = r_created WHERE r_ID = ? AND r_status = ?",
            [RecallStatus::Done->value, $userId, $recallId, RecallStatus::Open->value],
        );
    }

    /**
     * Marks the given recalls of a patient as done, as ticked in the encounter or appointment form.
     * Ids that belong to another patient are ignored.
     *
     * @param list<int> $recallIds
     */
    public function completeForPatient(int $pid, array $recallIds, int $userId): void
    {
        foreach ($recallIds as $recallId) {
            if ($this->patientIdOf($recallId) === $pid) {
                $this->complete($recallId, $userId);
            }
        }
    }

    public function reopen(int $recallId): void
    {
        QueryUtils::sqlStatementThrowException(
            "UPDATE medex_recalls SET r_status = ?, r_completed_at = NULL, r_completed_by = NULL, r_created = r_created WHERE r_ID = ?",
            [RecallStatus::Open->value, $recallId],
        );
    }

    /**
     * Deletes a recall and its progress log, for a recall entered by mistake.
     */
    public function delete(int $recallId): void
    {
        $pid = $this->patientIdOf($recallId);
        QueryUtils::sqlStatementThrowException("DELETE FROM medex_recalls WHERE r_ID = ?", [$recallId]);
        QueryUtils::sqlStatementThrowException("DELETE FROM medex_outgoing WHERE msg_recall_id = ?", [$recallId]);

        // Rows written by the MedEx service carry only the patient key. They go with the patient's last recall.
        if ($pid !== null && $this->recallIdsOfPatient($pid) === []) {
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM medex_outgoing WHERE msg_pc_eid = ? AND msg_recall_id IS NULL",
                [self::progressKey($pid)],
            );
        }
    }

    /**
     * @return ?int the patient the recall belongs to, or null when there is no such recall
     */
    public function patientIdOf(int $recallId): ?int
    {
        $pid = QueryUtils::fetchSingleValue("SELECT r_pid FROM medex_recalls WHERE r_ID = ?", 'r_pid', [$recallId]);

        return is_numeric($pid) ? (int) $pid : null;
    }

    /**
     * @return list<int> ids of all recalls of the patient, open and done
     */
    public function recallIdsOfPatient(int $pid): array
    {
        $ids = QueryUtils::fetchTableColumn("SELECT r_ID FROM medex_recalls WHERE r_pid = ? ORDER BY r_ID", 'r_ID', [$pid]);

        return array_map(intval(...), array_values(array_filter($ids, is_numeric(...))));
    }

    /**
     * @return list<OpenRecall> the patient's open recalls, earliest due first
     */
    public function openRecallsOfPatient(int $pid): array
    {
        $rows = QueryUtils::fetchRecords(
            "SELECT r_ID, r_eventDate, r_type, r_reason FROM medex_recalls WHERE r_pid = ? AND r_status = ? ORDER BY r_eventDate, r_ID",
            [$pid, RecallStatus::Open->value],
        );

        $recalls = [];
        foreach ($rows as $row) {
            $recalls[] = new OpenRecall(
                is_numeric($row['r_ID'] ?? null) ? (int) $row['r_ID'] : 0,
                is_string($row['r_eventDate'] ?? null) ? $row['r_eventDate'] : '',
                is_string($row['r_type'] ?? null) ? $row['r_type'] : '',
                is_string($row['r_reason'] ?? null) ? $row['r_reason'] : '',
            );
        }

        return $recalls;
    }

    /**
     * The patient's most recent encounter up to today, or null when there is none.
     */
    public function lastVisit(int $pid): ?LastVisit
    {
        $row = QueryUtils::querySingleRow(
            "SELECT DATE(date) AS visit_date, provider_id, facility_id FROM form_encounter
             WHERE pid = ? AND DATE(date) <= CURDATE() ORDER BY date DESC, id DESC LIMIT 1",
            [$pid],
        );
        if (!is_array($row) || !is_string($row['visit_date'] ?? null)) {
            return null;
        }

        return new LastVisit(
            $row['visit_date'],
            is_numeric($row['provider_id'] ?? null) ? (int) $row['provider_id'] : 0,
            is_numeric($row['facility_id'] ?? null) ? (int) $row['facility_id'] : 0,
        );
    }

    /**
     * @return ?string YYYY-MM-DD of the patient's next calendar appointment from today on that is
     *                 not cancelled, or null when none is scheduled
     */
    public function nextAppointmentDate(int $pid): ?string
    {
        $date = QueryUtils::fetchSingleValue(
            "SELECT MIN(pc_eventDate) AS next_date FROM openemr_postcalendar_events
             WHERE pc_pid = ? AND pc_eventDate >= CURDATE() AND pc_apptstatus NOT IN ('x', '%')",
            'next_date',
            [(string) $pid],
        );

        return is_string($date) ? $date : null;
    }

    /**
     * @return array<string, string> option_id => title of the active recall types, in list order
     */
    public function types(): array
    {
        $rows = QueryUtils::fetchRecords(
            "SELECT option_id, title FROM list_options WHERE list_id = ? AND activity = 1 ORDER BY seq, title",
            [self::TYPE_LIST],
        );

        $types = [];
        foreach ($rows as $row) {
            if (is_string($row['option_id'] ?? null) && is_string($row['title'] ?? null)) {
                $types[$row['option_id']] = xl_list_label($row['title']);
            }
        }

        return $types;
    }

    /**
     * Logs a manual step (phone call, note, printed postcard or label) against a recall.
     * Does nothing when the recall no longer exists.
     */
    public function recordProgress(int $recallId, RecallProgressType $type, int $userId, string $text): void
    {
        $pid = $this->patientIdOf($recallId);
        if ($pid === null) {
            return;
        }

        QueryUtils::sqlStatementThrowException(
            "INSERT INTO medex_outgoing (msg_pid, msg_pc_eid, msg_recall_id, msg_type, msg_reply, msg_extra_text) VALUES (?, ?, ?, ?, ?, ?)",
            [$pid, self::progressKey($pid), $recallId, $type->value, (string) $userId, $text],
        );
    }

    /**
     * Store the practice-wide Recall Board settings. They take effect on the next page load.
     */
    public function saveBoardSettings(RecallBoardSettings $settings): void
    {
        foreach ($settings->toGlobals() as $name => $value) {
            QueryUtils::sqlStatementThrowException(
                "INSERT INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?) ON DUPLICATE KEY UPDATE gl_value = VALUES(gl_value)",
                [$name, $value],
            );
        }
    }

    /**
     * The value of medex_outgoing.msg_pc_eid for a patient's recalls. The MedEx service knows a
     * recall only by this key, so it must not change.
     */
    public static function progressKey(int $pid): string
    {
        return 'recall_' . $pid;
    }
}

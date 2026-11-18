<?php

/**
 * Stores recalls (reminders to bring a patient back) and the steps staff log against them.
 *
 * Recalls live in medex_recalls and their progress log in medex_outgoing, where a recall's rows
 * are addressed as "recall_<pid>". The Recall Board in library/MedEx/API.php delegates here.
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
    /**
     * Stores the recall for a patient. A patient has at most one recall, so an existing one is
     * replaced together with its progress log.
     *
     * @return int the id of the new recall
     */
    public function replaceForPatient(int $pid, RecallDetails $details): int
    {
        $this->delete($pid);

        return QueryUtils::sqlInsert(
            "INSERT INTO medex_recalls (r_pid, r_reason, r_eventDate, r_provider, r_facility) VALUES (?, ?, ?, ?, ?)",
            [$pid, $details->reason, $details->dueDate->format('Y-m-d'), $details->providerId, $details->facilityId],
        );
    }

    /**
     * Deletes a patient's recall and its progress log. With a recall id only that recall is
     * deleted, and only if it belongs to the patient.
     */
    public function delete(int $pid, ?int $recallId = null): void
    {
        if ($recallId !== null) {
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM medex_recalls WHERE r_pid = ? AND r_ID = ?",
                [$pid, $recallId],
            );
        } else {
            QueryUtils::sqlStatementThrowException("DELETE FROM medex_recalls WHERE r_pid = ?", [$pid]);
        }

        QueryUtils::sqlStatementThrowException(
            "DELETE FROM medex_outgoing WHERE msg_pc_eid = ?",
            [self::progressKey($pid)],
        );
    }

    /**
     * Logs a manual step (phone call, note, printed postcard or label) against a patient's recall.
     */
    public function recordProgress(int $pid, RecallProgressType $type, int $userId, string $text): void
    {
        QueryUtils::sqlStatementThrowException(
            "INSERT INTO medex_outgoing (msg_pc_eid, msg_type, msg_reply, msg_extra_text) VALUES (?, ?, ?, ?)",
            [self::progressKey($pid), $type->value, (string) $userId, $text],
        );
    }

    /**
     * The value of medex_outgoing.msg_pc_eid for a patient's recall. The MedEx service uses the
     * same key, so it must not change.
     */
    public static function progressKey(int $pid): string
    {
        return 'recall_' . $pid;
    }
}

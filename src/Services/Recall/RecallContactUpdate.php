<?php

/**
 * Decides which contact details from the recall form are written to the patient's chart.
 *
 * The recall form shows the patient's phone numbers, email, address and contact permissions so
 * staff can correct them while entering a recall. A field is written only when it was filled in
 * and differs from the chart: a field that stayed empty, for example because the form could not
 * load the patient's data, never clears what the chart already holds.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

final class RecallContactUpdate
{
    /** Recall form field => patient_data column. */
    private const FIELDS = [
        'new_phone_home' => 'phone_home',
        'new_phone_cell' => 'phone_cell',
        'new_email' => 'email',
        'new_email_allow' => 'hipaa_allowemail',
        'new_voice' => 'hipaa_voice',
        'new_allowsms' => 'hipaa_allowsms',
        'new_address' => 'street',
        'new_postal_code' => 'postal_code',
        'new_city' => 'city',
        'new_state' => 'state',
    ];

    /** The patient_data columns the recall form can change. */
    public const COLUMNS = [
        'phone_home',
        'phone_cell',
        'email',
        'hipaa_allowemail',
        'hipaa_voice',
        'hipaa_allowsms',
        'street',
        'postal_code',
        'city',
        'state',
    ];

    /**
     * @param array<mixed> $current the patient's patient_data row (at least {@see self::COLUMNS})
     * @param array<mixed> $form    the submitted recall form
     * @return array<string, string> patient_data column => new value, only for changed fields
     */
    public static function changes(array $current, array $form): array
    {
        $changes = [];
        foreach (self::FIELDS as $field => $column) {
            $submitted = $form[$field] ?? null;
            if (!is_string($submitted)) {
                continue;
            }
            $submitted = trim($submitted);
            if ($submitted === '') {
                continue;
            }
            $stored = $current[$column] ?? null;
            if (is_string($stored) && $stored === $submitted) {
                continue;
            }
            $changes[$column] = $submitted;
        }

        return $changes;
    }
}

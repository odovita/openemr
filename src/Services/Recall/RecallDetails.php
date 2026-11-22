<?php

/**
 * What a user enters for a recall: when the patient is due, why, and who is responsible.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

final readonly class RecallDetails
{
    /**
     * @param string $type option_id from the recall_type list, or '' when the recall has no type
     */
    public function __construct(
        public \DateTimeImmutable $dueDate,
        public string $reason,
        public int $providerId,
        public int $facilityId,
        public string $type = '',
    ) {
    }

    /**
     * Parses the recall form. The date must already be in YYYY-MM-DD form.
     *
     * @param array<mixed> $form
     * @throws \InvalidArgumentException when the date is missing or not a calendar date
     */
    public static function fromForm(array $form, string $isoDate): self
    {
        $dueDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate);
        if ($dueDate === false || $dueDate->format('Y-m-d') !== $isoDate) {
            throw new \InvalidArgumentException('A recall needs a valid date');
        }

        $reason = $form['new_reason'] ?? '';
        $provider = $form['new_provider'] ?? 0;
        $facility = $form['new_facility'] ?? 0;
        $type = $form['new_type'] ?? '';

        return new self(
            $dueDate,
            is_string($reason) ? $reason : '',
            is_numeric($provider) ? (int) $provider : 0,
            is_numeric($facility) ? (int) $facility : 0,
            is_string($type) ? $type : '',
        );
    }
}

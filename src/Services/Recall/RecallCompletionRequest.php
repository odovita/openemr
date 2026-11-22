<?php

/**
 * Reads the recalls ticked in the "Open Recalls" checklist of the encounter and appointment forms.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

final class RecallCompletionRequest
{
    /** Name of the checkbox field, posted as recall_complete[]. */
    public const FIELD = 'recall_complete';

    /**
     * @param array<mixed> $post the request body
     * @return list<int> the ticked recall ids; anything that is not a positive id is dropped
     */
    public static function recallIds(array $post): array
    {
        $values = $post[self::FIELD] ?? [];
        if (!is_array($values)) {
            return [];
        }

        $ids = [];
        foreach ($values as $value) {
            if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }
}

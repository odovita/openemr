<?php

/**
 * An open recall as the encounter and appointment forms list it.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

final readonly class OpenRecall
{
    /**
     * @param string $type option_id from the recall_type list, or ''
     */
    public function __construct(
        public int $id,
        public string $dueDate,
        public string $type,
        public string $reason,
    ) {
    }
}

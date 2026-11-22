<?php

/**
 * The patient's most recent encounter: when it was and with whom.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

final readonly class LastVisit
{
    /**
     * @param string $date YYYY-MM-DD
     */
    public function __construct(
        public string $date,
        public int $providerId,
        public int $facilityId,
    ) {
    }
}

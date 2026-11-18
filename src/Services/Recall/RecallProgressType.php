<?php

/**
 * The manual steps staff can log against a recall on the Recall Board.
 *
 * The values are stored in medex_outgoing.msg_type.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

enum RecallProgressType: string
{
    case Phone = 'phone';
    case Notes = 'notes';
    case Postcards = 'postcards';
    case Labels = 'labels';
}

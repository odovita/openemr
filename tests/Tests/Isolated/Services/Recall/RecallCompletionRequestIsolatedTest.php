<?php

/**
 * Tests how the ticked recalls of the encounter and appointment forms are read.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Services\Recall;

use OpenEMR\Services\Recall\RecallCompletionRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RecallCompletionRequestIsolatedTest extends TestCase
{
    /**
     * @param array<mixed> $post
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('requests')]
    public function readsThePositiveRecallIds(array $post, array $expected): void
    {
        $this->assertSame($expected, RecallCompletionRequest::recallIds($post));
    }

    /**
     * @return array<string, array{array<mixed>, list<int>}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function requests(): array
    {
        return [
            'nothing ticked' => [['issues' => ['4']], []],
            'two ticked' => [['recall_complete' => ['12', '7']], [12, 7]],
            'duplicates once' => [['recall_complete' => ['12', '12']], [12]],
            'not a list' => [['recall_complete' => '12'], []],
            'junk is dropped' => [['recall_complete' => ['0', '-3', '4x', '', ['5'], '9']], [9]],
        ];
    }
}

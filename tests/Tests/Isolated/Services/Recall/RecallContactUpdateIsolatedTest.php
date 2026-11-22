<?php

/**
 * Tests which contact details from the recall form reach the patient's chart.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Services\Recall;

use OpenEMR\Services\Recall\RecallContactUpdate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RecallContactUpdateIsolatedTest extends TestCase
{
    private const CHART = [
        'phone_home' => '555-0100',
        'phone_cell' => '555-0199',
        'email' => 'anna@example.org',
        'hipaa_allowemail' => 'YES',
        'hipaa_voice' => 'YES',
        'hipaa_allowsms' => 'NO',
        'street' => 'Main St 1',
        'postal_code' => '12345',
        'city' => 'Testville',
        'state' => '',
    ];

    /**
     * @param array<string, string> $form
     * @param array<string, string> $expected
     */
    #[Test]
    #[DataProvider('forms')]
    public function writesOnlyFilledInFieldsThatChanged(array $form, array $expected): void
    {
        $this->assertSame($expected, RecallContactUpdate::changes(self::CHART, $form));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function forms(): array
    {
        return [
            'unchanged form' => [
                ['new_phone_home' => '555-0100', 'new_address' => 'Main St 1', 'new_allowsms' => 'NO'],
                [],
            ],
            'empty fields never clear the chart' => [
                ['new_phone_home' => '', 'new_phone_cell' => '  ', 'new_email' => '', 'new_voice' => ''],
                [],
            ],
            'fields missing from the form are left alone' => [
                [],
                [],
            ],
            'a changed and a new value' => [
                ['new_phone_cell' => '555-0123', 'new_state' => 'CA', 'new_city' => 'Testville'],
                ['phone_cell' => '555-0123', 'state' => 'CA'],
            ],
            'a changed permission' => [
                ['new_allowsms' => 'YES'],
                ['hipaa_allowsms' => 'YES'],
            ],
            'values are trimmed' => [
                ['new_address' => ' Side St 2 '],
                ['street' => 'Side St 2'],
            ],
            'non-string input is ignored' => [
                ['new_email' => ['x'], 'new_city' => 5],
                [],
            ],
        ];
    }

    #[Test]
    public function aPatientWithoutContactDataGetsEveryFilledInField(): void
    {
        $this->assertSame(
            ['email' => 'anna@example.org', 'hipaa_allowemail' => 'YES'],
            RecallContactUpdate::changes([], ['new_email' => 'anna@example.org', 'new_email_allow' => 'YES']),
        );
    }
}

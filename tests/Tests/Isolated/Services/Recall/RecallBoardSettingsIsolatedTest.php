<?php

/**
 * Tests how the practice-wide Recall Board settings are read and written.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Services\Recall;

use OpenEMR\Services\Recall\RecallBoardSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;

class RecallBoardSettingsIsolatedTest extends TestCase
{
    #[Test]
    public function missingGlobalsKeepTheBoardAsItWas(): void
    {
        $settings = RecallBoardSettings::fromGlobals(new ParameterBag([]));

        $this->assertTrue($settings->showMail);
        $this->assertTrue($settings->showPhone);
        $this->assertFalse($settings->requireType);
    }

    /**
     * @param array<string, string> $globals
     */
    #[Test]
    #[DataProvider('storedGlobals')]
    public function readsStoredGlobals(array $globals, bool $mail, bool $phone, bool $requireType): void
    {
        $settings = RecallBoardSettings::fromGlobals(new ParameterBag($globals));

        $this->assertSame($mail, $settings->showMail);
        $this->assertSame($phone, $settings->showPhone);
        $this->assertSame($requireType, $settings->requireType);
    }

    /**
     * @return array<string, array{array<string, string>, bool, bool, bool}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function storedGlobals(): array
    {
        return [
            'all off' => [['rcb_show_mail' => '0', 'rcb_show_phone' => '0', 'rcb_require_type' => '0'], false, false, false],
            'phone only, type required' => [['rcb_show_mail' => '0', 'rcb_show_phone' => '1', 'rcb_require_type' => '1'], false, true, true],
            'only mail stored' => [['rcb_show_mail' => '0'], false, true, false],
        ];
    }

    #[Test]
    public function readsTheSettingsForm(): void
    {
        $settings = RecallBoardSettings::fromForm(['rcb_show_phone' => '1', 'rcb_require_type' => '1', 'other' => 'x']);

        $this->assertFalse($settings->showMail);
        $this->assertTrue($settings->showPhone);
        $this->assertTrue($settings->requireType);
    }

    #[Test]
    public function ignoresValuesOtherThanOne(): void
    {
        $settings = RecallBoardSettings::fromForm(['rcb_show_mail' => 'on', 'rcb_show_phone' => ['1']]);

        $this->assertFalse($settings->showMail);
        $this->assertFalse($settings->showPhone);
    }

    #[Test]
    public function writesEverySettingAsAGlobal(): void
    {
        $this->assertSame(
            ['rcb_show_mail' => '0', 'rcb_show_phone' => '1', 'rcb_require_type' => '1'],
            (new RecallBoardSettings(false, true, true))->toGlobals(),
        );
    }
}

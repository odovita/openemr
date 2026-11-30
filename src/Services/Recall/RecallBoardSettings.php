<?php

/**
 * How a practice works its recalls: which reminder methods the Recall Board offers and whether
 * every recall needs a type. The values are practice-wide globals, editable on the board itself.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Christoph Burnicki <christoph@cherrypielabs.com>
 * @copyright Copyright (c) 2026 Christoph Burnicki <christoph@cherrypielabs.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Services\Recall;

use Symfony\Component\HttpFoundation\ParameterBag;

final readonly class RecallBoardSettings
{
    /** Postcards and address labels. */
    public const MAIL = 'rcb_show_mail';
    /** The office phone column (log a call, schedule an appointment). */
    public const PHONE = 'rcb_show_phone';
    public const REQUIRE_TYPE = 'rcb_require_type';

    public function __construct(
        public bool $showMail = true,
        public bool $showPhone = true,
        public bool $requireType = false,
    ) {
    }

    /**
     * A setting that is not stored yet keeps the board as it was: both reminder methods shown,
     * type optional.
     *
     * @param ParameterBag<string, mixed> $globals
     */
    public static function fromGlobals(ParameterBag $globals): self
    {
        return new self(
            $globals->has(self::MAIL) ? $globals->getBoolean(self::MAIL) : true,
            $globals->has(self::PHONE) ? $globals->getBoolean(self::PHONE) : true,
            $globals->has(self::REQUIRE_TYPE) && $globals->getBoolean(self::REQUIRE_TYPE),
        );
    }

    /**
     * The settings form sends a checkbox per setting; an unchecked box is simply missing.
     *
     * @param array<mixed> $post
     */
    public static function fromForm(array $post): self
    {
        $checked = static fn(string $key): bool => ($post[$key] ?? '') === '1';
        return new self($checked(self::MAIL), $checked(self::PHONE), $checked(self::REQUIRE_TYPE));
    }

    /**
     * @return array<string, string> global name => stored value
     */
    public function toGlobals(): array
    {
        return [
            self::MAIL => $this->showMail ? '1' : '0',
            self::PHONE => $this->showPhone ? '1' : '0',
            self::REQUIRE_TYPE => $this->requireType ? '1' : '0',
        ];
    }
}

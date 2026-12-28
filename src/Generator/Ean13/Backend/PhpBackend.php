<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Generator\Ean13\Backend;

use CrazyGoat\ScanMePHP\Dimension;
use CrazyGoat\ScanMePHP\Generator\BackendInterface;
use CrazyGoat\ScanMePHP\Generator\Ean\Patterns;
use CrazyGoat\ScanMePHP\Options\GeneratorOptionsInterface;
use CrazyGoat\ScanMePHP\QuietZone;
use CrazyGoat\ScanMePHP\Symbol;
use CrazyGoat\ScanMePHP\Symbology;

/**
 * EAN-13 in pure PHP.
 *
 * The symbol is a fixed 95 modules: three guard patterns and twelve
 * seven-module digits. The thirteenth digit is not drawn at all — it is
 * encoded in which parity pattern each of the six left-hand digits uses, which
 * is what lets a scanner read the symbol in either direction.
 */
final class PhpBackend implements BackendInterface
{
    /**
     * Which parity each of the six left-hand digits uses, selected by the
     * first digit. This is how the first digit is carried without a
     * thirteenth printed character.
     */
    private const array FIRST_DIGIT_PARITY = [
        'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG',
        'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL',
    ];

    /** Module offsets of the three guards, which extend below the other bars. */
    private const array GUARDS = [
        [0, Patterns::START_GUARD],
        [45, Patterns::CENTRE_GUARD],
        [92, Patterns::END_GUARD],
    ];

    public const int WIDTH = 95;

    public function getName(): string
    {
        return 'php';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function encode(string $data, ?GeneratorOptionsInterface $options = null): Symbol
    {
        $digits = self::normalise($data);
        $parity = self::FIRST_DIGIT_PARITY[(int) $digits[0]];

        $modules = Patterns::START_GUARD;
        for ($position = 0; $position < 6; $position++) {
            $digit = (int) $digits[$position + 1];
            $modules .= $parity[$position] === 'L'
                ? Patterns::LEFT_ODD[$digit]
                : Patterns::LEFT_EVEN[$digit];
        }
        $modules .= Patterns::CENTRE_GUARD;
        for ($position = 7; $position < 13; $position++) {
            $modules .= Patterns::RIGHT[(int) $digits[$position]];
        }
        $modules .= Patterns::END_GUARD;

        return new Symbol(
            width: self::WIDTH,
            height: 2,
            modules: $modules . Patterns::descenderRow(self::WIDTH, self::GUARDS),
            dimension: Dimension::Linear,
            // ISO/IEC 15420: 11 modules on the left, 7 on the right. The
            // asymmetry is real and a caller must not have to know it.
            quietZone: new QuietZone(left: 11, right: 7),
            rowHeights: [Patterns::BAR_HEIGHT, Patterns::GUARD_DESCENT],
            text: $digits,
            metadata: [
                'symbology' => Symbology::Ean13->value,
                'checkDigit' => (int) $digits[12],
            ],
        );
    }

    /**
     * The full 13 digits, computing the check digit when only 12 were given.
     *
     * @throws \InvalidArgumentException when the input is not encodable
     */
    public static function normalise(string $data): string
    {
        return Patterns::normalise($data, 12, 'EAN-13');
    }

    /** Weighted modulo 10 over the first twelve digits, alternating 1 and 3. */
    public static function checkDigit(string $twelve): int
    {
        return Patterns::checkDigit($twelve);
    }
}

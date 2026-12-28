<?php

declare(strict_types=1);

namespace CrazyGoat\ScanMePHP\Tests;

use CrazyGoat\ScanMePHP\Defaults;
use CrazyGoat\ScanMePHP\Encoding\MaxiCode\Mode;
use CrazyGoat\ScanMePHP\Encoding\MaxiCode\StructuredCarrierMessage;
use CrazyGoat\ScanMePHP\Generator\AustraliaPost\Bars;
use CrazyGoat\ScanMePHP\Generator\Codabar\Patterns as CodabarPatterns;
use CrazyGoat\ScanMePHP\Generator\Code39\Charset as Code39Charset;
use CrazyGoat\ScanMePHP\Generator\Code93\Charset as Code93Charset;
use CrazyGoat\ScanMePHP\Generator\DataBarExpanded\Encodation\GeneralField;
use CrazyGoat\ScanMePHP\Generator\FourState\Alphabet;
use CrazyGoat\ScanMePHP\Scanme;
use CrazyGoat\ScanMePHP\Symbol;
use CrazyGoat\ScanMePHP\TextPlacement;
use CrazyGoat\ScanMePHP\TextRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The data can be secret and messages go to logs, so no message may quote it (#367). */
class ExceptionDataLeakTest extends TestCase
{
    private const string LETTERS = 'xqzvkj';

    private const string DIGITS = '739182';

    public function testNoGeneratorQuotesTheDataInAMessage(): void
    {
        $registry = Defaults::registry();
        $scanme = Scanme::create();
        $inputs = self::inputs();
        $refusals = 0;

        foreach ($registry->generatorNames() as $name) {
            $generator = $registry->getGenerator($name);

            foreach ($inputs as $input) {
                $calls = [
                    'generate' => static fn (): \CrazyGoat\ScanMePHP\Symbol => $generator->generate($input),
                    'facade' => static fn (): \CrazyGoat\ScanMePHP\Symbol => $scanme->generate($input, $name),
                ];

                foreach ($calls as $call => $run) {
                    try {
                        $run();
                    } catch (\Throwable $e) {
                        $refusals++;

                        for ($link = $e; $link instanceof \Throwable; $link = $link->getPrevious()) {
                            $message = strtolower($link->getMessage());
                            $context = sprintf('%s, %s of %s: %s', $name, $call, var_export($input, true), $message);
                            self::assertStringNotContainsString(self::LETTERS, $message, $context);
                            self::assertStringNotContainsString(self::DIGITS, $message, $context);
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(0, $refusals);
    }

    /**
     * One quoted character gives no marker to search for, so these messages are pinned.
     *
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function singleCharacterProvider(): iterable
    {
        yield 'Code 39 character' => [
            static fn (): int => Code39Charset::symbolValue('~'),
            'Not a Code 39 character (accepts ' . Code39Charset::CHARACTERS . ')',
        ];
        yield 'Code 39 Extended byte' => [
            static fn (): string => Code39Charset::toExtended("A\xC5"),
            'Code 39 Extended covers ASCII only; the byte at position 1 has no representation',
        ];
        yield 'Code 93 byte' => [
            static fn (): array => Code93Charset::symbolValues("A\xC5"),
            'Code 93 covers ASCII only; the byte at position 1 has no representation',
        ];
        yield 'Codabar character' => [
            static fn (): string => CodabarPatterns::pattern('~'),
            'Not a Codabar character',
        ];
        yield 'four-state character' => [
            static fn (): int => Alphabet::indexOf('~'),
            'a four-state code carries digits and capital letters only',
        ];
        yield 'Australia Post N table' => [
            static fn (): array => Bars::numeric('~'),
            'the Australia Post N table carries digits only',
        ];
        yield 'Australia Post C table' => [
            static fn (): array => Bars::character('~'),
            'the Australia Post C table does not carry this character',
        ];
        yield 'DataBar Expanded character' => [
            static fn (): GeneralField => GeneralField::encode("AB\x7F"),
            'DataBar Expanded cannot encode the character at position 2',
        ];
        yield 'MaxiCode mode 2 postcode' => [
            static fn (): array => StructuredCarrierMessage::primary(Mode::NumericPostcode, '~', 1, 1),
            'A mode 2 postcode is digits only, got 1 characters',
        ];
        yield 'MaxiCode mode 3 postcode' => [
            static fn (): array => StructuredCarrierMessage::primary(Mode::AlphanumericPostcode, 'A~', 1, 1),
            'A mode 3 postcode holds only code set A characters; the one at position 1 is not one',
        ];
        yield 'text region past the symbol' => [
            static fn (): Symbol => new Symbol(2, 1, '10', textRegions: [new TextRegion('~', TextPlacement::Below, 0, 3)]),
            'A text region spans columns 0 to 2, past the symbol\'s width of 2',
        ];
        yield 'overlapping text regions' => [
            static fn (): Symbol => new Symbol(2, 1, '10', textRegions: [
                new TextRegion('~', TextPlacement::Below, 0, 2),
                new TextRegion('^', TextPlacement::Below, 1, 1),
            ]),
            'Two text regions are both below the bars and overlap, at columns 0 and 1; '
            . 'a renderer draws one line per placement',
        ];
    }

    /** @param \Closure(): mixed $call */
    #[DataProvider('singleCharacterProvider')]
    public function testARefusedCharacterIsNotQuoted(\Closure $call, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\A' . preg_quote($message, '/') . '\z/');

        $call();
    }

    /** @return list<string> */
    private static function inputs(): array
    {
        $letters = self::LETTERS;
        $upper = strtoupper($letters);
        $inputs = [
            $letters,
            $upper,
            $letters . "\xC5\x01",
            $upper . '!',
            $letters . "\n",
            '(' . $letters,
            '(' . $letters . ')1',
            '(01)' . $letters,
            '(10)' . $letters . ')',
            '(10)A' . $letters . str_repeat('A', 30),
            '(10)' . $letters . '(' . $letters,
            str_repeat($letters, 2000),
        ];

        // Every length of digits, to reach the length and the check digit refusals.
        $digits = str_repeat(self::DIGITS, 8);
        for ($length = 6; $length <= 40; $length++) {
            foreach (['', '0', '1'] as $prefix) {
                $inputs[] = $prefix . substr($digits, 0, $length);
            }
        }

        $inputs[] = '(01)' . substr($digits, 0, 14);
        $inputs[] = '(' . self::DIGITS . ')1';
        $inputs[] = self::DIGITS . $letters;
        $inputs[] = str_repeat(self::DIGITS, 2000);

        return $inputs;
    }
}

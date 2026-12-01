<?php

declare(strict_types=1);

namespace Tests\Icu;

use EugeneErg\PrintfFormatParser\Dialect;
use EugeneErg\PrintfFormatParser\Exceptions\InvalidFormatException;
use EugeneErg\PrintfFormatParser\Exceptions\UnsupportedFormatException;
use EugeneErg\PrintfFormatParser\Icu\IcuConverter;
use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The converted message must print what printf prints. Expected outputs are those of
 * java.util.Formatter (Locale.US) and C printf; ICU prints with locale "en".
 *
 * @internal
 */
final class IcuConverterTest extends TestCase
{
    /**
     * @param list<float|int|string> $values
     */
    #[DataProvider('conversions')]
    #[Test]
    public function printfBecomesIcuThatPrintsTheSame(Dialect $dialect, string $format, string $icu, array $values, string $printed): void
    {
        $converter = new IcuConverter($dialect);

        $this->assertSame($icu, $converter->toIcu($format));
        $this->assertSame($printed, MessageFormatter::formatMessage('en', $icu, $values));
    }

    /**
     * @param list<float|int|string> $values
     */
    #[DataProvider('conversions')]
    #[Test]
    public function icuComesBackAsAnEquivalentFormat(Dialect $dialect, string $format, string $icu, array $values, string $printed): void
    {
        $converter = new IcuConverter($dialect);
        $back = $converter->fromIcu($icu);

        if ($values === []) {
            $this->assertSame($printed, $back, 'without arguments it is plain text');

            return;
        }

        $this->assertSame($icu, $converter->toIcu($back), "{$format} -> {$icu} -> {$back}");
    }

    /**
     * @return iterable<string, array{Dialect, string, string, list<float|int|string>, string}>
     */
    public static function conversions(): iterable
    {
        yield 'string' => [Dialect::Java, 'Hi %1$s!', 'Hi {0}!', ['Ann'], 'Hi Ann!'];

        yield 'unindexed in order' => [Dialect::Java, '%s and %s', '{0} and {1}', ['a', 'b'], 'a and b'];

        yield 'mixed' => [Dialect::Java, '%2$s, %s', '{1}, {0}', ['a', 'b'], 'b, a'];

        yield 'integer, no grouping' => [Dialect::Java, '%d', '{0, number, ::precision-integer group-off}', [1234567], '1234567'];

        yield 'negative integer' => [Dialect::Java, '%d', '{0, number, ::precision-integer group-off}', [-42], '-42'];

        yield 'grouped' => [Dialect::Java, '%,d', '{0, number, ::precision-integer}', [1234567], '1,234,567'];

        yield 'sign' => [Dialect::Java, '%+d', '{0, number, ::precision-integer group-off sign-always}', [5], '+5'];

        yield 'zero padded' => [Dialect::Java, '%05d', '{0, number, ::precision-integer integer-width/*00000 group-off}', [42], '00042'];

        yield 'fixed fraction' => [Dialect::Java, '%.2f', '{0, number, ::.00 group-off rounding-mode-half-up}', [3.1], '3.10'];

        yield 'half up like Java' => [Dialect::Java, '%.2f', '{0, number, ::.00 group-off rounding-mode-half-up}', [-0.005], '-0.01'];

        yield 'default six digits' => [Dialect::Java, '%f', '{0, number, ::.000000 group-off rounding-mode-half-up}', [1 / 3], '0.333333'];

        yield 'no fraction' => [Dialect::Java, '%.0f', '{0, number, ::precision-integer group-off rounding-mode-half-up}', [2.5], '3'];

        yield 'padded fraction' => [Dialect::Java, '%08.3f', '{0, number, ::.000 integer-width/*0000 group-off rounding-mode-half-up}', [3.14159], '0003.142'];

        yield 'signed fraction' => [Dialect::Java, '%+.1f', '{0, number, ::.0 group-off sign-always rounding-mode-half-up}', [2.25], '+2.3'];

        yield 'percent and newline' => [Dialect::Java, '100%%%n', "100%\n", [], "100%\n"];

        yield 'apostrophes and braces are quoted' => [Dialect::Java, "Don't {touch} %s", "Don''t '{'touch'}' {0}", ['x'], "Don't {touch} x"];

        yield 'c integer kinds' => [Dialect::C, '%ld %i %u', '{0, number, ::precision-integer group-off} {1, number, ::precision-integer group-off} {2, number, ::precision-integer group-off}', [1, 2, 3], '1 2 3'];

        yield 'c posix grouping' => [Dialect::C, "%'d", '{0, number, ::precision-integer}', [12345], '12,345'];

        yield 'c fraction rounds half even' => [Dialect::C, '%.1f', '{0, number, ::.0 group-off rounding-mode-half-even}', [0.25], '0.2'];

        yield 'objc object' => [Dialect::ObjC, '%@ has %ld', '{0} has {1, number, ::precision-integer group-off}', ['Ann', 3], 'Ann has 3'];
    }

    #[Test]
    public function canonicalFormatsComeBackUnchanged(): void
    {
        $converter = new IcuConverter();

        foreach (['%1$.0f', '%1$s', '%1$d', '%1$,d', '%1$+d', '%1$05d', '%1$.2f', '%1$f', '%1$08.3f', '%1$(,.2f', 'Hi %1$s, 100%%'] as $format) {
            $this->assertSame($format, $converter->fromIcu($converter->toIcu($format)), $format);
        }

        $this->assertSame('%1$@ has %2$ld', (new IcuConverter(Dialect::ObjC))->fromIcu('{0} has {1, number, ::precision-integer group-off}'));
        $this->assertSame("%1\$'d", (new IcuConverter(Dialect::C))->fromIcu('{0, number, ::precision-integer}'));
    }

    #[Test]
    public function aPercentIsEscapedOnlyInAFormat(): void
    {
        $converter = new IcuConverter();

        $this->assertSame('50% off', $converter->fromIcu('50% off'), 'no arguments: shown as is by getString()');
        $this->assertSame('%1$s: 50%% off', $converter->fromIcu('{0}: 50% off'));
    }

    #[Test]
    public function namedVariablesTakeTheGivenPositions(): void
    {
        $this->assertSame(
            '%1$d items in %2$s',
            (new IcuConverter())->fromIcu('{count, number, ::precision-integer group-off} items in {folder}', ['count' => 1, 'folder' => 2]),
        );
    }

    #[DataProvider('provideFormatsWithoutAnExactCounterpartAreRefusedCases')]
    #[Test]
    public function formatsWithoutAnExactCounterpartAreRefused(Dialect $dialect, string $format): void
    {
        $this->expectException(UnsupportedFormatException::class);

        (new IcuConverter($dialect))->toIcu($format);
    }

    /**
     * @return iterable<string, array{Dialect, string}>
     */
    public static function provideFormatsWithoutAnExactCounterpartAreRefusedCases(): iterable
    {
        yield 'space padding' => [Dialect::Java, '%5d'];

        yield 'left aligned string' => [Dialect::Java, '%-10s'];

        yield 'truncated string' => [Dialect::Java, '%.3s'];

        yield 'hexadecimal' => [Dialect::Java, '%x'];

        yield 'scientific' => [Dialect::Java, '%e'];

        yield 'boolean' => [Dialect::Java, '%b'];

        yield 'upper-case string' => [Dialect::Java, '%S'];

        yield 'space sign' => [Dialect::Java, '% d'];

        yield 'padding shorter than the fraction' => [Dialect::Java, '%03.2f'];

        yield 'c character' => [Dialect::C, '%c'];
    }

    #[DataProvider('provideMessagesWithoutAnExactCounterpartAreRefusedCases')]
    #[Test]
    public function messagesWithoutAnExactCounterpartAreRefused(string $message): void
    {
        $this->expectException(UnsupportedFormatException::class);

        (new IcuConverter(Dialect::C))->fromIcu($message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMessagesWithoutAnExactCounterpartAreRefusedCases(): iterable
    {
        yield 'named variable' => ['Hi {name}'];

        yield 'plural' => ['{0, plural, one {# item} other {# items}}'];

        yield 'default number' => ['{0, number}'];

        yield 'number pattern' => ['{0, number, #,##0.00}'];

        yield 'percent' => ['{0, number, ::percent}'];

        yield 'compact' => ['{0, number, ::compact-short}'];

        yield 'significant digits' => ['{0, number, ::@@@}'];

        yield 'up to two digits' => ['{0, number, ::.##}'];

        yield 'sign never' => ['{0, number, ::precision-integer sign-never}'];

        yield 'grouping min2' => ['{0, number, ::precision-integer group-min2}'];

        yield 'accounting outside Java' => ['{0, number, ::precision-integer sign-accounting}'];

        yield 'date' => ['{0, date, short}'];
    }

    #[Test]
    public function aTextIsNotAFormat(): void
    {
        $this->expectException(InvalidFormatException::class);

        (new IcuConverter())->toIcu('50% off');
    }
}

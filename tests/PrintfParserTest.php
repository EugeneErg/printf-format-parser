<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\PrintfFormatParser\Dialect;
use EugeneErg\PrintfFormatParser\Exceptions\InvalidFormatException;
use EugeneErg\PrintfFormatParser\PrintfParser;
use EugeneErg\PrintfFormatParser\Specifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class PrintfParserTest extends TestCase
{
    #[DataProvider('provideAFormatIsRebuiltExactlyCases')]
    #[Test]
    public function aFormatIsRebuiltExactly(Dialect $dialect, string $format): void
    {
        $parser = new PrintfParser($dialect);

        $this->assertSame($format, $parser->build($parser->parse($format)));
        $this->assertTrue($parser->isFormat($format));
    }

    /**
     * @return iterable<string, array{Dialect, string}>
     */
    public static function provideAFormatIsRebuiltExactlyCases(): iterable
    {
        yield 'java everything' => [Dialect::Java, 'Hi %1$s, %,d items%n100%% %(.2f %-10s %08.3f %b %S %x'];

        yield 'java unindexed' => [Dialect::Java, '%s and %s'];

        yield 'java other conversions' => [Dialect::Java, '%a %#x %#o %-5c %.3s %-6b %h %G %+E'];

        yield 'c lengths' => [Dialect::C, '%ld %lld %zu %hhd %hd %jd %td %qd %Lf'];

        yield 'c posix grouping' => [Dialect::C, "%'d %-5s %+.3f %#x %i %u %p"];

        yield 'objc objects' => [Dialect::ObjC, '%@ has %ld %1$@ %lu %C %S'];

        yield 'no conversions' => [Dialect::Java, 'Plain text'];

        yield 'empty' => [Dialect::C, ''];
    }

    #[DataProvider('provideInvalidConversionsAreNotFormatsCases')]
    #[Test]
    public function invalidConversionsAreNotFormats(Dialect $dialect, string $text): void
    {
        $parser = new PrintfParser($dialect);

        $this->assertFalse($parser->isFormat($text));
        $this->expectException(InvalidFormatException::class);

        $parser->parse($text);
    }

    /**
     * @return iterable<string, array{Dialect, string}>
     */
    public static function provideInvalidConversionsAreNotFormatsCases(): iterable
    {
        yield 'java percent before a word' => [Dialect::Java, '50% off'];

        yield 'java trailing percent' => [Dialect::Java, '100%'];

        yield 'java left align without width' => [Dialect::Java, '%-s'];

        yield 'java zero without width' => [Dialect::Java, '%0d'];

        yield 'java precision of an integer' => [Dialect::Java, '%.2d'];

        yield 'java grouping of octal' => [Dialect::Java, '%,o'];

        yield 'java indexed newline' => [Dialect::Java, '%1$n'];

        yield 'java width of a newline' => [Dialect::Java, '%5n'];

        yield 'java has no length modifiers' => [Dialect::Java, '%ld'];

        yield 'java has no %@' => [Dialect::Java, '%@'];

        yield 'c has no %@' => [Dialect::C, '%@'];

        yield 'c percent with flags' => [Dialect::C, '%-%'];

        yield 'zero index' => [Dialect::C, '%0$s'];

        yield 'unknown conversion' => [Dialect::C, '%y'];
    }

    #[Test]
    public function partsAreTextAndSpecifiers(): void
    {
        $this->assertEquals(
            ['Hi ', new Specifier('s', 2), ', ', new Specifier('d', null, "'+", 5, null, 'l'), new Specifier('%')],
            (new PrintfParser(Dialect::C))->parse("Hi %2\$s, %'+5ld%%"),
        );
    }

    #[Test]
    public function theErrorTellsWhere(): void
    {
        $this->expectExceptionMessage('Invalid conversion at offset 2 of "50% off".');

        (new PrintfParser())->parse('50% off');
    }

    #[Test]
    public function aSpecifierKnowsItsParts(): void
    {
        $specifier = new Specifier('f', 1, '+0', 8, 2);

        $this->assertSame('%1$+08.2f', (string) $specifier);
        $this->assertTrue($specifier->hasFlag('0'));
        $this->assertFalse($specifier->hasFlag(','));
        $this->assertTrue($specifier->takesArgument());
        $this->assertFalse((new Specifier('n'))->takesArgument());
        $this->assertFalse((new Specifier('%'))->takesArgument());
    }

    #[Test]
    public function dialectsDifferWhereTheyShould(): void
    {
        $this->assertSame(',', Dialect::Java->groupingFlag());
        $this->assertSame("'", Dialect::C->groupingFlag());
        $this->assertSame('@', Dialect::ObjC->stringConversion());
        $this->assertSame('s', Dialect::C->stringConversion());
        $this->assertSame('ld', Dialect::ObjC->integerConversion());
        $this->assertSame('d', Dialect::Java->integerConversion());
    }
}

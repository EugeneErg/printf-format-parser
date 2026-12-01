<?php

declare(strict_types=1);

namespace EugeneErg\PrintfFormatParser;

use function strlen;

/**
 * Which printf is meant: the conversions, flags and length modifiers differ.
 *
 * - Java: java.util.Formatter, used by Android string resources (%1$s, %n, %,d, %(d)
 * - C: POSIX printf, used by gettext c-format (%ld, %zu, %'d)
 * - ObjC: NSString formats of iOS and macOS, C plus objects (%@)
 */
enum Dialect: string
{
    case Java = 'java';
    case C = 'c';
    case ObjC = 'objc';

    /**
     * Conversion characters, without the length modifier.
     */
    public function conversions(): string
    {
        return match ($this) {
            self::Java => 'sSdfeEgGaAxXocCbBhHn%',
            self::C => 'diufFeEgGaAxXocsp%',
            self::ObjC => 'diufFeEgGaAxXocCsSp@%',
        };
    }

    public function flags(): string
    {
        return match ($this) {
            self::Java => '-#+ 0,(',
            self::C, self::ObjC => "-+ #0'",
        };
    }

    /**
     * @return list<string> longest first, so "ll" is found before "l"
     */
    public function lengthModifiers(): array
    {
        return match ($this) {
            self::Java => [],
            self::C, self::ObjC => ['hh', 'll', 'h', 'l', 'q', 'L', 'z', 'j', 't'],
        };
    }

    /**
     * Whether the specification is legal in the dialect, beyond its syntax. Java is strict
     * (java.util.Formatter throws), so "50% off" is plain text there: "% o" is not a format.
     */
    public function allows(Specifier $specifier): bool
    {
        if ($this !== self::Java) {
            // C leaves odd combinations undefined; only %% must stay bare
            return $specifier->conversion !== '%'
                || ($specifier->index === null && $specifier->flags === '' && $specifier->precision === null);
        }

        [$flags, $precision] = match (strtolower($specifier->conversion)) {
            'd' => ['-+ 0,(', false],
            'f' => ['-#+ 0,(', true],
            'e' => ['-#+ 0(', true],
            'g' => ['-+ 0,(', true],
            'a' => ['-#+ 0', true],
            'o', 'x' => ['-#0', false],
            'c' => ['-', false],
            's', 'b', 'h' => ['-#', true],
            'n' => ['', false],
            default => ['-', false], // %
        };

        $widthNeeded = $specifier->hasFlag('-') || $specifier->hasFlag('0');

        return strspn($specifier->flags, $flags) === strlen($specifier->flags)
            && ($precision || $specifier->precision === null)
            && (!$widthNeeded || $specifier->width !== null)
            && ($specifier->takesArgument() || $specifier->index === null)
            && ($specifier->conversion !== 'n' || $specifier->width === null);
    }

    /**
     * The flag that groups thousands: "," in Java, "'" in POSIX.
     */
    public function groupingFlag(): string
    {
        return $this === self::Java ? ',' : "'";
    }

    /**
     * How a string argument is written: %s, or %@ for an Objective-C object.
     */
    public function stringConversion(): string
    {
        return $this === self::ObjC ? '@' : 's';
    }

    /**
     * How an integer argument is written. NSInteger is 64-bit on iOS, so %ld.
     */
    public function integerConversion(): string
    {
        return $this === self::ObjC ? 'ld' : 'd';
    }
}

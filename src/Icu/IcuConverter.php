<?php

declare(strict_types=1);

namespace EugeneErg\PrintfFormatParser\Icu;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\DecimalSeparator;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\Format;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\Grouping;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\Notation;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\Precision;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\PrecisionFraction;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\RoundingMode;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\Sign;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\Skeleton;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number\UnitWidth;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\PrintfFormatParser\Dialect;
use EugeneErg\PrintfFormatParser\Exceptions\InvalidFormatException;
use EugeneErg\PrintfFormatParser\Exceptions\UnsupportedFormatException;
use EugeneErg\PrintfFormatParser\PrintfParser;
use EugeneErg\PrintfFormatParser\Specifier;

use function in_array;
use function is_string;
use function strlen;

/**
 * printf <-> ICU MessageFormat, only where both print the same.
 *
 * Arguments are numbered: the printf argument N is the ICU variable {N-1}. Numbers use
 * skeletons that reproduce printf exactly — no grouping unless asked, fixed fraction
 * digits ("%.2f" prints 3.10, so ".00", not ".##"), and for Java its HALF_UP rounding.
 * A rounding mode marks a fraction, so "%.0f" does not come back as "%d".
 * Everything without an exact counterpart (space padding, hexadecimal, %e, an ICU plural or
 * a named variable) throws UnsupportedFormatException instead of changing the output.
 */
final readonly class IcuConverter
{
    private PrintfParser $printf;

    public function __construct(
        private Dialect $dialect = Dialect::Java,
        private Parser $icu = new Parser(),
    ) {
        $this->printf = new PrintfParser($dialect);
    }

    /**
     * @throws InvalidFormatException not a format string of the dialect
     * @throws UnsupportedFormatException
     */
    public function toIcu(string $format): string
    {
        $message = '';
        $position = 0;

        foreach ($this->printf->parse($format) as $part) {
            if (is_string($part)) {
                $message .= $this->icu->quote($part);

                continue;
            }

            if (!$part->takesArgument()) {
                $message .= $part->conversion === 'n' ? "\n" : '%';

                continue;
            }

            $argument = (string) (($part->index ?? ++$position) - 1);
            $message .= $this->specifierToIcu($part, $argument);
        }

        return $message;
    }

    /**
     * @param array<string, int<1, max>> $arguments printf positions of named variables, e.g. ['count' => 1];
     *                                              numeric names map to themselves: {0} is %1$
     *
     * @throws UnsupportedFormatException
     */
    public function fromIcu(Types|string $message, array $arguments = []): string
    {
        $types = is_string($message) ? $this->icu->parse($message) : $message;
        $isFormat = array_filter($types->types, static fn (ICUTypeInterface $type): bool => !$type instanceof Pattern && !$type instanceof Text) !== [];
        $format = '';

        foreach ($types->types as $type) {
            $format .= match (true) {
                $type instanceof Pattern, $type instanceof Text => $isFormat ? str_replace('%', '%%', $type->value) : $type->value,
                $type instanceof Variable => (string) new Specifier($this->dialect->stringConversion(), $this->argument($type->value, $arguments)),
                $type instanceof Number => (string) $this->numberToSpecifier($type, $this->argument($type->value, $arguments)),
                default => throw new UnsupportedFormatException('No printf counterpart of ' . $type::class . ': ' . new Types([$type])),
            };
        }

        return $format;
    }

    private function specifierToIcu(Specifier $specifier, string $argument): string
    {
        $conversion = $specifier->conversion;
        $padded = $specifier->hasFlag('0');

        if ($specifier->width !== null && !$padded) {
            throw $this->unsupported($specifier, 'padding with spaces');
        }

        if (in_array($conversion, ['s', '@'], true)) {
            if ($specifier->flags !== '' || $specifier->precision !== null || $specifier->width !== null) {
                throw $this->unsupported($specifier, 'a formatted string');
            }

            return '{' . $argument . '}';
        }

        $integer = in_array($conversion, ['d', 'i', 'u'], true);

        if (!$integer && !in_array($conversion, ['f', 'F'], true)) {
            throw $this->unsupported($specifier, 'no ICU number format prints it the same');
        }

        if (strspn($specifier->flags, '+0(' . $this->dialect->groupingFlag()) !== strlen($specifier->flags)) {
            throw $this->unsupported($specifier, 'its flags');
        }

        $precision = $integer ? 0 : $specifier->precision ?? 6;
        $tokens = [$precision === 0 ? 'precision-integer' : '.' . str_repeat('0', $precision)];

        if ($padded) {
            $digits = (int) $specifier->width - ($precision > 0 ? $precision + 1 : 0);

            if ($digits < 1) {
                throw $this->unsupported($specifier, 'the width is shorter than the fraction');
            }

            $tokens[] = 'integer-width/*' . str_repeat('0', $digits);
        }

        if (!$specifier->hasFlag($this->dialect->groupingFlag())) {
            $tokens[] = 'group-off';
        }

        if ($specifier->hasFlag('+')) {
            $tokens[] = 'sign-always';
        } elseif ($specifier->hasFlag('(')) {
            $tokens[] = 'sign-accounting';
        }

        if (!$integer) {
            // marks a fraction even when none is shown ("%.0f"): %d of a double is an error in Java
            // and undefined in C; Java rounds HALF_UP, ICU's default HALF_EVEN is closest to C
            $tokens[] = $this->dialect === Dialect::Java ? 'rounding-mode-half-up' : 'rounding-mode-half-even';
        }

        return '{' . $argument . ', number, ::' . implode(' ', $tokens) . '}';
    }

    /**
     * @param int<1, max> $argument
     */
    private function numberToSpecifier(Number $number, int $argument): Specifier
    {
        $skeleton = $number->options;

        if (
            !$skeleton instanceof Skeleton
            || ($skeleton->format !== Format::Decimal && $skeleton->format !== Format::Integer)
            || $skeleton->notation !== Notation::Standard
            || $skeleton->unitWidth !== UnitWidth::Short
            || $skeleton->scale !== 1.0
            || $skeleton->decimalSeparator !== DecimalSeparator::Auto
            || $skeleton->numberingSystem !== null
            || !in_array($skeleton->roundingMode, [null, RoundingMode::HalfUp, RoundingMode::HalfEven], true)
            || ($skeleton->integerWidth !== null && $skeleton->integerWidth->truncateAt !== null)
        ) {
            throw new UnsupportedFormatException('No printf counterpart of ' . new Types([$number]));
        }

        $precision = match (true) {
            $skeleton->precision === Precision::Integer => 0,
            $skeleton->precision instanceof PrecisionFraction
                && $skeleton->precision->maxFraction !== null
                && $skeleton->precision->minFraction === $skeleton->precision->maxFraction
                && !$skeleton->precision->trailingZeroHideIfWhole
                && $skeleton->precision->minSignificantDigits === null
                && $skeleton->precision->maxSignificantDigits === null => $skeleton->precision->maxFraction,
            default => throw new UnsupportedFormatException('No printf counterpart of the precision of ' . new Types([$number])),
        };

        $flags = match ($skeleton->sign) {
            Sign::Auto => '',
            Sign::Always => '+',
            Sign::Accounting => $this->dialect === Dialect::Java ? '(' : throw new UnsupportedFormatException('No printf counterpart of ' . new Types([$number])),
            default => throw new UnsupportedFormatException('No printf counterpart of the sign of ' . new Types([$number])),
        };

        $flags .= match ($skeleton->grouping) {
            Grouping::Off => '',
            Grouping::Auto => $this->dialect->groupingFlag(),
            default => throw new UnsupportedFormatException('No printf counterpart of the grouping of ' . new Types([$number])),
        };

        $width = null;

        if ($skeleton->integerWidth !== null && $skeleton->integerWidth->zeroFillTo > 1) {
            $flags .= '0';
            $width = $skeleton->integerWidth->zeroFillTo + ($precision > 0 ? $precision + 1 : 0);
        }

        if ($precision === 0 && $skeleton->roundingMode === null) {
            $conversion = $this->dialect->integerConversion();

            return new Specifier(substr($conversion, -1), $argument, $flags, $width, null, substr($conversion, 0, -1));
        }

        return new Specifier('f', $argument, $flags, $width, $precision === 6 ? null : $precision);
    }

    /**
     * @param array<string, int<1, max>> $arguments
     *
     * @return int<1, max>
     */
    private function argument(string $name, array $arguments): int
    {
        if (isset($arguments[$name])) {
            return $arguments[$name];
        }

        if (preg_match('/^\\d+$/', $name) === 1) {
            return max(1, (int) $name + 1);
        }

        throw new UnsupportedFormatException("The ICU variable {{$name}} has no printf position; pass it in \$arguments.");
    }

    private function unsupported(Specifier $specifier, string $why): UnsupportedFormatException
    {
        return new UnsupportedFormatException("{$specifier} has no exact ICU counterpart: {$why}.");
    }
}

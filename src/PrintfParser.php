<?php

declare(strict_types=1);

namespace EugeneErg\PrintfFormatParser;

use EugeneErg\PrintfFormatParser\Exceptions\InvalidFormatException;

use function strlen;

/**
 * Splits a format string into text and conversion specifications, and joins them back:
 * build(parse($format)) === $format for every valid format.
 */
final readonly class PrintfParser
{
    public function __construct(private Dialect $dialect = Dialect::Java)
    {
    }

    /**
     * @return list<Specifier|string> text parts are never empty
     *
     * @throws InvalidFormatException
     */
    public function parse(string $format): array
    {
        $parts = [];
        $offset = 0;
        $length = strlen($format);

        while ($offset < $length) {
            $percent = strpos($format, '%', $offset);

            if ($percent === false) {
                $parts[] = substr($format, $offset);

                break;
            }

            if ($percent > $offset) {
                $parts[] = substr($format, $offset, $percent - $offset);
            }

            if (preg_match($this->pattern(), $format, $match, 0, $percent) !== 1) {
                throw InvalidFormatException::at($format, $percent);
            }

            $specifier = new Specifier(
                conversion: $match['conversion'],
                index: $match['index'] === '' ? null : max(1, (int) $match['index']),
                flags: $match['flags'],
                width: $match['width'] === '' ? null : (int) $match['width'],
                precision: $match['precision'] === '' ? null : (int) $match['precision'],
                length: $match['length'],
            );

            if (!$this->dialect->allows($specifier)) {
                throw InvalidFormatException::at($format, $percent);
            }

            $parts[] = $specifier;
            $offset = $percent + strlen($match[0]);
        }

        return $parts;
    }

    /**
     * Whether the text is a format string of the dialect; "50% off" is not one in Java.
     */
    public function isFormat(string $text): bool
    {
        try {
            $this->parse($text);
        } catch (InvalidFormatException) {
            return false;
        }

        return true;
    }

    /**
     * @param iterable<Specifier|string> $parts
     */
    public function build(iterable $parts): string
    {
        $format = '';

        foreach ($parts as $part) {
            $format .= (string) $part;
        }

        return $format;
    }

    private function pattern(): string
    {
        $lengths = implode('|', array_map(static fn (string $length): string => preg_quote($length, '/'), $this->dialect->lengthModifiers()));

        return '/\\G%(?:(?<index>[1-9]\\d*)\\$)?(?<flags>[' . preg_quote($this->dialect->flags(), '/') . ']*)'
            . '(?<width>[1-9]\\d*)?(?:\\.(?<precision>\\d+))?'
            . '(?<length>' . $lengths . ')' . ($lengths === '' ? '' : '?')
            . '(?<conversion>[' . preg_quote($this->dialect->conversions(), '/') . '])/';
    }
}

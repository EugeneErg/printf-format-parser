<?php

declare(strict_types=1);

namespace EugeneErg\PrintfFormatParser;

use Stringable;

/**
 * One conversion specification, kept exactly as written: %[index$][flags][width][.precision][length]conversion.
 */
final readonly class Specifier implements Stringable
{
    /**
     * @param string $conversion one character: s, d, f, @, % …
     * @param int<1, max>|null $index the explicit argument number of "%2$s", 1-based
     * @param string $flags the flag characters in the order written
     * @param string $length the length modifier: l, ll, z …
     */
    public function __construct(
        public string $conversion,
        public int|null $index = null,
        public string $flags = '',
        public int|null $width = null,
        public int|null $precision = null,
        public string $length = '',
    ) {
    }

    public function __toString(): string
    {
        return '%'
            . ($this->index === null ? '' : $this->index . '$')
            . $this->flags
            . ($this->width ?? '')
            . ($this->precision === null ? '' : '.' . $this->precision)
            . $this->length
            . $this->conversion;
    }

    public function hasFlag(string $flag): bool
    {
        return str_contains($this->flags, $flag);
    }

    /**
     * Whether it takes an argument: "%%" and Java's "%n" do not.
     */
    public function takesArgument(): bool
    {
        return $this->conversion !== '%' && $this->conversion !== 'n';
    }
}

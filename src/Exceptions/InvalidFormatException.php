<?php

declare(strict_types=1);

namespace EugeneErg\PrintfFormatParser\Exceptions;

use InvalidArgumentException;

/**
 * Not a format string of the dialect: a "%" that starts no valid conversion.
 */
final class InvalidFormatException extends InvalidArgumentException implements PrintfExceptionInterface
{
    public static function at(string $format, int $offset): self
    {
        return new self("Invalid conversion at offset {$offset} of \"{$format}\".");
    }
}

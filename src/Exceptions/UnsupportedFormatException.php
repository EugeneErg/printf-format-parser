<?php

declare(strict_types=1);

namespace EugeneErg\PrintfFormatParser\Exceptions;

use RuntimeException;

/**
 * A valid format that has no exact counterpart on the other side: padding with spaces,
 * hexadecimal, an ICU plural, a named ICU variable….
 */
final class UnsupportedFormatException extends RuntimeException implements PrintfExceptionInterface
{
}

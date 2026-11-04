<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Exceptions;

/**
 * Raised when the package configuration is incomplete.
 */
final class InvalidConfiguration extends OrlenPaczkaException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('ORLEN Paczka "%s" is not configured. Set %s in the environment.', $key, $env));
    }
}

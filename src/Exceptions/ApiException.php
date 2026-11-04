<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Exceptions;

use Throwable;

/**
 * Raised when ORLEN Paczka reports an error or cannot be reached.
 *
 * errorCode() returns the <Err> code of the API, for example "205"
 * (unknown parcel), "401" (invalid PartnerID or PartnerKey) or "999"
 * (temporary error, try again later).
 */
final class ApiException extends OrlenPaczkaException
{
    public function __construct(
        string $message,
        private readonly ?string $operation = null,
        private readonly ?string $errorCode = null,
        private readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, is_numeric($errorCode) ? (int) $errorCode : 0, $previous);
    }

    public static function error(string $operation, string $code, ?string $description): self
    {
        return new self(sprintf('ORLEN Paczka %s failed (%s): %s', $operation, $code, $description ?? 'unknown error'), $operation, $code);
    }

    public static function fault(string $operation, string $message, ?int $httpStatus): self
    {
        return new self(sprintf('ORLEN Paczka %s failed: %s', $operation, $message), $operation, null, $httpStatus);
    }

    public static function transport(string $operation, Throwable $previous): self
    {
        return new self('Could not connect to ORLEN Paczka: ' . $previous->getMessage(), $operation, previous: $previous);
    }

    public function operation(): ?string
    {
        return $this->operation;
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    public function isTemporary(): bool
    {
        return $this->errorCode === '999';
    }
}

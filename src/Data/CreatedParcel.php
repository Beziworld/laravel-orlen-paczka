<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Data;

/**
 * Result of registering one parcel.
 *
 * Codes 000 (saved) and 006, 007, 008 (saved, the destination point was
 * changed) mean success; $destinationCode then holds the final point.
 */
final readonly class CreatedParcel
{
    public const array SUCCESS_CODES = ['000', '006', '007', '008'];

    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $errorCode,
        public ?string $errorDescription,
        public ?string $packCode,
        public ?string $destinationCode,
        public ?int $price,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return new self(
            errorCode: str_pad($string('Err') ?? '', 3, '0', STR_PAD_LEFT),
            errorDescription: $string('ErrDes'),
            packCode: $string('PackCode_RUCH'),
            destinationCode: $string('DestinationCode'),
            price: is_numeric($data['PackPrice'] ?? null) ? (int) $data['PackPrice'] : null,
            raw: $data,
        );
    }

    public function isSuccessful(): bool
    {
        return in_array($this->errorCode, self::SUCCESS_CODES, true) && $this->packCode !== null;
    }

    public function destinationChanged(): bool
    {
        return in_array($this->errorCode, ['006', '007', '008'], true);
    }

    public function trackingUrl(): ?string
    {
        return $this->packCode !== null ? 'https://www.orlenpaczka.pl/sledz-paczke/?numer=' . $this->packCode : null;
    }
}

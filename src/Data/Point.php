<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Data;

/**
 * ORLEN Paczka pickup point or locker. Pass $code as Parcel::$destinationCode.
 *
 * Point types include APM (lockers), PKN (ORLEN stations), PSD and partner
 * points. The list changes daily; refresh it once a day after 06:00.
 */
final readonly class Point
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $code,
        public ?string $type,
        public ?string $name,
        public ?string $street,
        public ?string $postCode,
        public ?string $city,
        public ?string $province,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $openingHours,
        public bool $available,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $street = trim(($string('StreetName') ?? '') . ' ' . ($string('BuildingNumber') ?? ''));

        return new self(
            code: $string('DestinationCode') ?? '',
            type: $string('PointType'),
            name: $string('Location'),
            street: $street !== '' ? $street : null,
            postCode: $string('Zipcode') ?? $string('ZipCode'),
            city: $string('City'),
            province: $string('Province'),
            latitude: is_numeric($data['Latitude'] ?? null) ? (float) $data['Latitude'] : null,
            longitude: is_numeric($data['Longitude'] ?? null) ? (float) $data['Longitude'] : null,
            openingHours: $string('OpeningHours'),
            available: in_array(strtoupper($string('Available') ?? 'T'), ['T', 'TRUE', '1'], true),
            raw: $data,
        );
    }

    public function isLocker(): bool
    {
        return strtoupper((string) $this->type) === 'APM';
    }
}

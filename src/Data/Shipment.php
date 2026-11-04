<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Data;

/**
 * Parcels registered in one call together with their combined label document.
 */
final readonly class Shipment
{
    /**
     * @param list<CreatedParcel> $parcels
     */
    public function __construct(
        public array $parcels,
        public ?string $label,
    ) {}

    /**
     * @return list<CreatedParcel>
     */
    public function failed(): array
    {
        return array_values(array_filter($this->parcels, static fn(CreatedParcel $parcel): bool => ! $parcel->isSuccessful()));
    }

    public function isSuccessful(): bool
    {
        return $this->parcels !== [] && $this->failed() === [];
    }
}

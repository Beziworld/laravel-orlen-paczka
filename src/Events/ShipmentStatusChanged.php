<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Events;

use Beziworld\OrlenPaczka\Data\TrackingEvent;

/**
 * Dispatched by "orlen-paczka:track" when the status code (Trans) of a parcel changes.
 *
 * The first sighting of a parcel is dispatched as well, with a null previous status.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
    ) {}

    public function status(): string
    {
        return $this->event->code;
    }

    public function isDelivered(): bool
    {
        return $this->event->isCollected();
    }
}

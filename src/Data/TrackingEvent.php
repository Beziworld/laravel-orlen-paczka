<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Data;

use Carbon\CarbonImmutable;

/**
 * Parcel status (Trans) with its description and time.
 *
 * Selected codes: 200 notified, 201 cancelled, 210 posted at a point,
 * 680 in transport to the point, 690 waiting at the point, 1000 and 1100
 * collected by the receiver, 708 not collected, 709 return, 999 lost.
 * ORLEN Paczka sends Polish local time with a misleading "Z" suffix, which
 * is ignored.
 */
final readonly class TrackingEvent
{
    public const array COLLECTED = ['1000', '1100', '1200'];

    public function __construct(
        public string $code,
        public ?string $description,
        public ?CarbonImmutable $occurredAt,
        public ?string $destinationCode,
        public ?string $attribute = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $date = $string('Data');

        return new self(
            code: $string('Trans') ?? '',
            description: $string('Trans_Des'),
            occurredAt: $date !== null ? CarbonImmutable::parse(rtrim($date, 'Zz'), 'Europe/Warsaw') : null,
            destinationCode: $string('Destination'),
            attribute: $string('Attribute'),
        );
    }

    public function isCollected(): bool
    {
        return in_array($this->code, self::COLLECTED, true);
    }

    public function isWaitingAtPoint(): bool
    {
        return $this->code === '690';
    }

    public function isCancelled(): bool
    {
        return $this->code === '201';
    }
}

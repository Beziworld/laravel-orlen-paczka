<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Facades;

use Beziworld\OrlenPaczka\OrlenPaczkaClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\OrlenPaczka\Data\Shipment createParcel(\Beziworld\OrlenPaczka\Data\Parcel $parcel, ?string $format = null, ?string $autoDestinationChange = null)
 * @method static \Beziworld\OrlenPaczka\Data\Shipment createParcels(list<\Beziworld\OrlenPaczka\Data\Parcel> $parcels, ?string $format = null, ?string $autoDestinationChange = null)
 * @method static string labels(list<string> $packCodes, ?string $format = null)
 * @method static ?\Beziworld\OrlenPaczka\Data\TrackingEvent status(string $packCode, ?string $phoneNumber = null)
 * @method static list<\Beziworld\OrlenPaczka\Data\TrackingEvent> history(string $packCode)
 * @method static void cancel(string $packCode)
 * @method static list<\Beziworld\OrlenPaczka\Data\Point> points()
 * @method static list<array<array-key, mixed>> availablePickups(\Beziworld\OrlenPaczka\Data\Contact $address, \DateTimeInterface|string $readyDate)
 * @method static string callPickup(list<string> $packCodes, \Beziworld\OrlenPaczka\Data\Contact $address, \DateTimeInterface|string $readyDate, \DateTimeInterface|string $pickupDate, ?string $externalNumber = null)
 * @method static string protocol(list<string|int> $packCodes)
 * @method static array<array-key, mixed> call(string $operation, array<string, mixed> $parameters = [], bool $authenticate = true)
 * @method static \Beziworld\OrlenPaczka\OrlenPaczkaConfig config()
 *
 * @see OrlenPaczkaClient
 */
final class OrlenPaczka extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return OrlenPaczkaClient::class;
    }
}

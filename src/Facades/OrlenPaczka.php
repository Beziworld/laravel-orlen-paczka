<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Facades;

use Beziworld\OrlenPaczka\OrlenPaczkaClient;
use Beziworld\OrlenPaczka\Testing\OrlenPaczkaFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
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
    /**
     * Replaces ORLEN Paczka HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see OrlenPaczkaFake::fake().
     */
    public static function fake(array $responses = []): OrlenPaczkaFake
    {
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(string): bool)|null $callback Receives the raw SOAP request body.
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertLabelRequested(?string $packCode = null): void
    {
        self::testDouble()->assertLabelRequested($packCode);
    }

    public static function assertPickupOrdered(): void
    {
        self::testDouble()->assertPickupOrdered();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return OrlenPaczkaClient::class;
    }

    private static function testDouble(): OrlenPaczkaFake
    {
        return new OrlenPaczkaFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}

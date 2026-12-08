<?php

declare(strict_types=1);

use Beziworld\OrlenPaczka\Events\ShipmentStatusChanged;
use Beziworld\OrlenPaczka\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

function packStatus(?string $code): string
{
    return TestCase::soap('GiveMePackStatus', $code === null
        ? '<GiveMePackStatusResult/>'
        : TestCase::dataSet('GiveMePackStatusResult', [['PackCode' => 'P1', 'Trans' => $code, 'Trans_Des' => 'Status ' . $code, 'Data' => '2026-11-04T10:15:00Z']]));
}

final class UndeliveredOrlenParcels
{
    public function __invoke(): iterable
    {
        return ['P1', '', 'P1', 'P2'];
    }
}

beforeEach(function (): void {
    config()->set('orlen-paczka.retry.sleep', 1);
    config()->set('cache.default', 'array');
    Event::fake([ShipmentStatusChanged::class]);
});

it('dispatches the first sighting and then only changes', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(packStatus('690'))
        ->push(packStatus('690'))
        ->push(packStatus('1000'))]);

    $this->artisan('orlen-paczka:track', ['numbers' => ['P1']])->expectsOutputToContain('1 status change(s)')->assertSuccessful();
    $this->artisan('orlen-paczka:track', ['numbers' => ['P1']])->expectsOutputToContain('0 status change(s)')->assertSuccessful();
    $this->artisan('orlen-paczka:track', ['numbers' => ['P1'], '-v' => true])->expectsOutputToContain('P1: 690 → 1000')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'P1'
        && $event->previousStatus === null && $event->status() === '690' && ! $event->isDelivered());
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === '690'
        && $event->isDelivered() && $event->event->description === 'Status 1000');
});

it('skips parcels without a status', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(packStatus(null))]);

    $this->artisan('orlen-paczka:track', ['numbers' => ['P1']])->assertSuccessful();

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('tracks the numbers of the configured resolver', function (): void {
    config()->set('orlen-paczka.tracking.resolver', UndeliveredOrlenParcels::class);
    Http::fake([TestCase::ENDPOINT => Http::response(packStatus('680'))]);

    $this->artisan('orlen-paczka:track')->expectsOutputToContain('Checked 2 parcel(s), 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
});

it('reports errors per number and keeps going', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('GiveMePackStatus', TestCase::dataSet('GiveMePackStatusResult', [['Err' => '205', 'ErrDes' => 'Nieznany PackCode']])))
        ->push(packStatus('1000'))]);

    $this->artisan('orlen-paczka:track', ['numbers' => ['BAD', 'P2']])
        ->expectsOutputToContain('BAD: ORLEN Paczka GiveMePackStatus failed (205)')
        ->expectsOutputToContain('1 status change(s)')
        ->assertFailed();

    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'P2');
});

it('requires numbers or a resolver', function (): void {
    $this->artisan('orlen-paczka:track')->expectsOutputToContain('orlen-paczka.tracking.resolver')->assertFailed();

    config()->set('orlen-paczka.tracking.resolver', stdClass::class);

    $this->artisan('orlen-paczka:track')->expectsOutputToContain('must be an invokable class')->assertFailed();
});

it('keeps the status for the next run when a listener fails', function (): void {
    Event::fake(['none']);
    Event::listen(ShipmentStatusChanged::class, fn() => throw new RuntimeException('listener failed'));
    Http::fake([TestCase::ENDPOINT => Http::response(packStatus('1000'))]);

    $this->artisan('orlen-paczka:track', ['numbers' => ['P1']])->expectsOutputToContain('P1: listener failed')->assertFailed();

    expect(cache()->get('orlen-paczka:tracking:P1'))->toBeNull();
});

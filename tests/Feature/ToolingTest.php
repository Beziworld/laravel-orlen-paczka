<?php

declare(strict_types=1);

use Beziworld\OrlenPaczka\Data\Contact;
use Beziworld\OrlenPaczka\Data\Parcel;
use Beziworld\OrlenPaczka\Exceptions\ApiException;
use Beziworld\OrlenPaczka\Facades\OrlenPaczka;
use Beziworld\OrlenPaczka\OrlenPaczkaClient;
use Beziworld\OrlenPaczka\OrlenPaczkaConfig;
use Beziworld\OrlenPaczka\Support\HttpLogger;
use Beziworld\OrlenPaczka\Support\RetryPolicy;
use Beziworld\OrlenPaczka\Testing\OrlenPaczkaFake;
use Beziworld\OrlenPaczka\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('orlen-paczka.retry.sleep', 1);
});

function toolingReceiver(): Contact
{
    return new Contact('anna@example.com', '600700800', '30-001', 'Kraków', firstName: 'Anna', lastName: 'Kowalska');
}

it('retries transient failures of read-only operations', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push('Bad gateway', 502)
        ->push(TestCase::soap('GiveMePackStatus', TestCase::dataSet('GiveMePackStatusResult', [['Trans' => '690', 'Data' => '2026-11-04T10:15:00Z']])))]);

    expect(OrlenPaczka::status('2100123123123')?->isWaitingAtPoint())->toBeTrue();

    Http::assertSentCount(2);
});

it('does not retry SOAP faults', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response('<?xml version="1.0"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><soap:Fault><faultcode>soap:Server</faultcode><faultstring>Błąd serwera</faultstring></soap:Fault></soap:Body></soap:Envelope>', 500)]);

    expect(fn() => OrlenPaczka::history('1'))->toThrow(ApiException::class, 'Błąd serwera');

    Http::assertSentCount(1);
});

it('never retries registering, cancelling, pickups or protocols', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response('Service unavailable', 503)]);

    expect(fn() => OrlenPaczka::createParcel(new Parcel('WS-1', toolingReceiver())))->toThrow(ApiException::class)
        ->and(fn() => OrlenPaczka::cancel('1'))->toThrow(ApiException::class)
        ->and(fn() => OrlenPaczka::callPickup(['1'], toolingReceiver(), '2026-11-05 08:00', '2026-11-05 12:00'))->toThrow(ApiException::class)
        ->and(fn() => OrlenPaczka::protocol(['1']))->toThrow(ApiException::class);

    Http::assertSentCount(4);
});

it('gives up after the configured attempts', function (): void {
    config()->set('orlen-paczka.retry.attempts', 2);
    Http::fake([TestCase::ENDPOINT => Http::response('Bad gateway', 502)]);

    expect(fn() => OrlenPaczka::points())->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('orlen-paczka.retry.attempts', 1);
    Http::fake([TestCase::ENDPOINT => Http::response('Bad gateway', 502)]);

    expect(fn() => OrlenPaczka::labels(['1']))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    });

    expect(fn() => OrlenPaczka::status('1'))->toThrow(ApiException::class, 'timed out')
        ->and($attempts)->toBe(3);
});

it('classifies transient failures', function (): void {
    $response = fn(string $body, int $status): RequestException => new RequestException(new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response($status, [], $body)));

    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('', 503)))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('<soap:Fault>x</soap:Fault>', 500)))->toBeFalse()
        ->and(RetryPolicy::isTransient($response('', 404)))->toBeFalse()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('orlen-paczka.log.channel', 'orlen-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'ORLEN Paczka API request'
        && $context['method'] === 'POST'
        && $context['url'] === TestCase::ENDPOINT
        && $context['status'] === 200
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'abcdefghij'));
    Log::shouldReceive('channel')->with('orlen-test')->andReturn($logger);
    OrlenPaczka::fake();

    app()->forgetInstance(OrlenPaczkaClient::class);
    OrlenPaczka::clearResolvedInstances();

    expect(OrlenPaczka::status('1')?->isCollected())->toBeTrue();
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://api.test/x.asmx?PartnerKey=abc&op=1'))->toBe('https://api.test/x.asmx?PartnerKey=***&op=1');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'orlen_paczka', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['o_r_l_e_n_paczka'])->toMatchArray(['environment' => 'sandbox', 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and($about['o_r_l_e_n_paczka']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('abcdefghij');
});

it('pings the API', function (): void {
    OrlenPaczka::fake();

    $this->artisan('orlen-paczka:ping')->expectsOutputToContain('1 courier pickup day(s) available')->assertSuccessful();

    OrlenPaczka::assertSent(fn(Request $request): bool => OrlenPaczkaFake::operation($request) === 'GetAvailablePickups');
});

it('reports a failed ping', function (): void {
    OrlenPaczka::fake(['GetAvailablePickups' => '<GetAvailablePickupsResult><Err>401</Err><ErrDes>Błędne dane autoryzacyjne</ErrDes></GetAvailablePickupsResult>']);

    $this->artisan('orlen-paczka:ping')->expectsOutputToContain('Błędne dane autoryzacyjne')->assertFailed();

    config()->set('orlen-paczka.sender', []);
    app()->forgetInstance(OrlenPaczkaConfig::class);
    app()->forgetInstance(OrlenPaczkaClient::class);

    $this->artisan('orlen-paczka:ping')->expectsOutputToContain('ORLEN_PACZKA_SENDER_*')->assertFailed();
});

it('fakes the whole shipping flow', function (): void {
    OrlenPaczka::fake();

    $shipment = OrlenPaczka::createParcel(new Parcel('WS-100001-27-26', toolingReceiver(), senderReference: 'ORDER-7'));
    $code = $shipment->parcels[0]->packCode ?? '';

    expect($code)->toBe(OrlenPaczkaFake::PACK_CODE)
        ->and($shipment->label)->toStartWith('%PDF')
        ->and(OrlenPaczka::labels([$code]))->toStartWith('%PDF')
        ->and(OrlenPaczka::status($code)?->isCollected())->toBeTrue()
        ->and(OrlenPaczka::history($code))->toHaveCount(2)
        ->and(OrlenPaczka::points()[0]->code)->toBe('WS-100001-27-26')
        ->and(OrlenPaczka::availablePickups(toolingReceiver(), '2026-11-05 08:00'))->toHaveCount(1)
        ->and(OrlenPaczka::callPickup([$code], toolingReceiver(), '2026-11-05 08:00', '2026-11-05 12:00'))->toBe('ZO/123/2026')
        ->and(OrlenPaczka::protocol([$code]))->toStartWith('%PDF');

    OrlenPaczka::cancel($code);

    OrlenPaczka::assertShipmentCreated(fn(string $body): bool => str_contains($body, 'ORDER-7'));
    OrlenPaczka::assertLabelRequested($code);
    OrlenPaczka::assertPickupOrdered();
    OrlenPaczka::assertSentCount(9);
    expect(OrlenPaczka::recorded())->toHaveCount(9);
});

it('fakes production hosts and unknown operations', function (): void {
    config()->set('orlen-paczka.sandbox', false);
    app()->forgetInstance(OrlenPaczkaConfig::class);
    app()->forgetInstance(OrlenPaczkaClient::class);
    OrlenPaczka::clearResolvedInstances();
    OrlenPaczka::fake();

    expect(OrlenPaczka::status('1')?->code)->toBe('1000')
        ->and(fn() => OrlenPaczka::call('Ping'))->toThrow(ApiException::class, 'No fake response for Ping');

    OrlenPaczka::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://api.orlenpaczka.pl/'));
});

it('accepts response overrides', function (): void {
    OrlenPaczka::fake([
        'GiveMePackStatus' => TestCase::dataSet('GiveMePackStatusResult', [['Trans' => '690', 'Data' => '2026-11-04T10:15:00Z']]),
        'Ping' => fn(Request $request) => Http::response(TestCase::soap('Ping', '<PingResult>pong</PingResult>')),
    ]);

    expect(OrlenPaczka::status('1')?->isWaitingAtPoint())->toBeTrue()
        ->and(OrlenPaczka::call('Ping')['PingResult'])->toBe('pong');
});

it('fails assertions when nothing matches', function (): void {
    OrlenPaczka::fake();
    OrlenPaczka::assertNothingSent();
    OrlenPaczka::assertNotSent();

    OrlenPaczka::labels(['OTHER']);

    expect(fn() => OrlenPaczka::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => OrlenPaczka::assertLabelRequested(OrlenPaczkaFake::PACK_CODE))->toThrow(AssertionFailedError::class)
        ->and(fn() => OrlenPaczka::assertPickupOrdered())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    OrlenPaczka::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    OrlenPaczka::assertNothingSent();
});

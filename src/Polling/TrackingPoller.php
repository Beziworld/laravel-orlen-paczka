<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Polling;

use Beziworld\OrlenPaczka\Events\ShipmentStatusChanged;
use Beziworld\OrlenPaczka\OrlenPaczkaClient;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;

/**
 * Polls the ORLEN Paczka parcel status and dispatches ShipmentStatusChanged when the status of a parcel changes.
 *
 * The status code (Trans) of the latest event is remembered in the cache for each
 * parcel. It is stored only after the event was dispatched, so a listener
 * that throws gets the same change again on the next run.
 */
final class TrackingPoller
{
    public function __construct(
        private readonly OrlenPaczkaClient $client,
        private readonly Dispatcher $events,
        private readonly Config $config,
        private readonly CacheFactory $cache,
        private readonly Container $container,
    ) {}

    /**
     * Checks one parcel and returns the dispatched event, or null when the status did not change or the parcel has no status yet.
     */
    public function poll(string $trackingNumber): ?ShipmentStatusChanged
    {
        $latest = $this->client->status($trackingNumber);

        if ($latest === null || $latest->code === '') {
            return null;
        }

        $key = 'orlen-paczka:tracking:' . $trackingNumber;
        $previous = $this->store()->get($key);
        $previous = is_string($previous) ? $previous : null;

        if ($previous === $latest->code) {
            return null;
        }

        $event = new ShipmentStatusChanged($trackingNumber, $latest, $previous);
        $this->events->dispatch($event);
        $this->store()->put($key, $latest->code, $this->ttl());

        return $event;
    }

    /**
     * Parcel codes returned by the configured resolver, or null when no resolver is configured.
     *
     * @return list<string>|null
     */
    public function resolveNumbers(): ?array
    {
        $class = $this->config->get('orlen-paczka.tracking.resolver');

        if (! is_string($class) || $class === '') {
            return null;
        }

        $resolver = $this->container->make($class);

        if (! is_callable($resolver)) {
            throw new InvalidArgumentException(sprintf('The tracking resolver %s must be an invokable class.', $class));
        }

        $numbers = [];

        foreach ($resolver() as $number) {
            if (is_scalar($number) && trim((string) $number) !== '') {
                $numbers[] = trim((string) $number);
            }
        }

        return array_values(array_unique($numbers));
    }

    private function store(): Cache
    {
        $store = $this->config->get('orlen-paczka.tracking.cache_store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }

    private function ttl(): int
    {
        $ttl = $this->config->get('orlen-paczka.tracking.ttl');

        return is_numeric($ttl) && (int) $ttl > 0 ? (int) $ttl : 60 * 60 * 24 * 30;
    }
}

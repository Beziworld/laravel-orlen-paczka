<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the ORLEN Paczka client.
 */
final class OrlenPaczkaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/orlen-paczka.php', 'orlen-paczka');

        $this->app->singleton(OrlenPaczkaConfig::class, static function (Application $app): OrlenPaczkaConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('orlen-paczka', []);

            return OrlenPaczkaConfig::fromArray($config);
        });

        $this->app->singleton(OrlenPaczkaClient::class, static fn(Application $app): OrlenPaczkaClient => new OrlenPaczkaClient(
            $app->make(HttpFactory::class),
            $app->make(OrlenPaczkaConfig::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/orlen-paczka.php' => $this->app->configPath('orlen-paczka.php')], 'orlen-paczka-config');
        }
    }
}

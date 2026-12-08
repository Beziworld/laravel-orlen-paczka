<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka;

use Beziworld\OrlenPaczka\Console\PingCommand;
use Beziworld\OrlenPaczka\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the ORLEN Paczka client, the console commands and the "about" section.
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

        $this->app->singleton(OrlenPaczkaClient::class, static function (Application $app): OrlenPaczkaClient {
            $config = $app->make(OrlenPaczkaConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new OrlenPaczkaClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/orlen-paczka.php' => $this->app->configPath('orlen-paczka.php')], 'orlen-paczka-config');
            $this->commands([PingCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds an "ORLEN Paczka" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('ORLEN Paczka', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => is_scalar($value = $config->get($key)) && trim((string) $value) !== '';

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-orlen-paczka')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-orlen-paczka')
                    : 'unknown',
                'Environment' => filter_var($config->get('orlen-paczka.sandbox', false), FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'Credentials' => $configured('orlen-paczka.partner_id') && $configured('orlen-paczka.partner_key')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Tracking resolver' => is_string($resolver = $config->get('orlen-paczka.tracking.resolver')) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('orlen-paczka.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Console;

use Beziworld\OrlenPaczka\Exceptions\InvalidConfiguration;
use Beziworld\OrlenPaczka\Exceptions\OrlenPaczkaException;
use Beziworld\OrlenPaczka\OrlenPaczkaClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Verifies the partner credentials with a read-only lookup of the courier pickup days available at the sender address.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'orlen-paczka:ping';

    /** @var string */
    protected $description = 'Check the ORLEN Paczka credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(OrlenPaczkaClient::class);
            $sender = $client->config()->sender ?? throw InvalidConfiguration::missing('sender', 'ORLEN_PACZKA_SENDER_*');
            $days = $client->availablePickups($sender, CarbonImmutable::now('Europe/Warsaw')->addWeekday()->setTime(9, 0));
        } catch (OrlenPaczkaException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to ORLEN Paczka (%s): %d courier pickup day(s) available.',
            $client->config()->sandbox ? 'sandbox' : 'production',
            count($days),
        ));

        return self::SUCCESS;
    }
}

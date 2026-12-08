<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka;

use Beziworld\OrlenPaczka\Data\Contact;
use Beziworld\OrlenPaczka\Exceptions\InvalidConfiguration;
use Beziworld\OrlenPaczka\Support\RetryPolicy;

/**
 * Validated, immutable view of the "orlen-paczka" configuration file.
 */
final readonly class OrlenPaczkaConfig
{
    public const string NAMESPACE = 'https://91.242.220.103/WebServicePwR';

    public function __construct(
        public string $partnerId,
        #[\SensitiveParameter]
        public string $partnerKey,
        public bool $sandbox = false,
        public int $timeout = 60,
        public string $labelFormat = 'PDF10',
        public ?Contact $sender = null,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && trim((string) $source[$key]) !== '' ? trim((string) $source[$key]) : null;
        $sender = is_array($config['sender'] ?? null) ? $config['sender'] : [];
        $senderEmail = $string($sender, 'email');

        return new self(
            partnerId: $string($config, 'partner_id') ?? throw InvalidConfiguration::missing('partner_id', 'ORLEN_PACZKA_PARTNER_ID'),
            partnerKey: $string($config, 'partner_key') ?? throw InvalidConfiguration::missing('partner_key', 'ORLEN_PACZKA_PARTNER_KEY'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 60,
            labelFormat: $string($config, 'label_format') ?? 'PDF10',
            sender: $senderEmail !== null
                ? new Contact(
                    email: $senderEmail,
                    phone: $string($sender, 'phone') ?? '',
                    postCode: $string($sender, 'post_code') ?? '',
                    city: $string($sender, 'city'),
                    street: $string($sender, 'street'),
                    buildingNumber: $string($sender, 'building_number'),
                    flatNumber: $string($sender, 'flat_number'),
                    firstName: $string($sender, 'first_name'),
                    lastName: $string($sender, 'last_name'),
                    companyName: $string($sender, 'company_name'),
                )
                : null,
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: is_string($channel = data_get($config, 'log.channel')) && trim($channel) !== '' ? trim($channel) : null,
        );
    }

    public function endpoint(): string
    {
        return $this->sandbox
            ? 'https://api-test.orlenpaczka.pl/WebServicePwR/WebServicePwR.asmx'
            : 'https://api.orlenpaczka.pl/WebServicePwRProd/WebServicePwR.asmx';
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }
}

<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Data;

/**
 * Parcel delivered to an ORLEN Paczka point or locker.
 *
 * $destinationCode is the point code (for example "XX-142450-00-00") from
 * OrlenPaczkaClient::points(). Box sizes: S (8x38x60 cm), M (19x38x60 cm)
 * and L (41x38x60 cm), up to 20 kg; the size is required for lockers.
 * Cash on delivery and insurance are no longer offered by ORLEN Paczka.
 */
final readonly class Parcel
{
    public const int PRINT_FULL = 1;

    public const int PRINT_ANONYMOUS = 2;

    public const int PRINT_NAMES_ONLY = 3;

    public function __construct(
        public string $destinationCode,
        public Contact $receiver,
        public string $boxSize = 'M',
        public ?Contact $sender = null,
        public ?string $alternativeDestinationCode = null,
        public ?string $senderReference = null,
        public ?string $description = null,
        public int $printType = self::PRINT_FULL,
        public bool $printReturnAddress = false,
        public ?Contact $returnContact = null,
        public ?string $returnDestinationCode = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(Contact $defaultSender): array
    {
        $fields = [
            'DestinationCode' => $this->destinationCode,
            'AlternativeDestinationCode' => $this->alternativeDestinationCode,
            'BoxSize' => strtoupper($this->boxSize),
        ]
            + $this->receiver->toArray()
            + ($this->sender ?? $defaultSender)->toArray('Sender')
            + ['SenderOrders' => $this->senderReference]
            + ($this->returnContact?->toArray('Return') ?? [])
            + [
                'ReturnDestinationCode' => $this->returnDestinationCode,
                'TransferDescription' => $this->description,
                'PrintAdress' => $this->printReturnAddress ? '2' : '1',
                'PrintType' => (string) $this->printType,
            ];

        return array_filter($fields, static fn(?string $value): bool => $value !== null && $value !== '');
    }
}

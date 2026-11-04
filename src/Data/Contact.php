<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Data;

/**
 * Receiver, sender or return contact of a parcel.
 *
 * E-mail, phone (9 digits or +48 followed by 9 digits) and post code are
 * required by the API; the sender also needs street and building number.
 */
final readonly class Contact
{
    public function __construct(
        public string $email,
        public string $phone,
        public string $postCode,
        public ?string $city = null,
        public ?string $street = null,
        public ?string $buildingNumber = null,
        public ?string $flatNumber = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $companyName = null,
    ) {}

    /**
     * Fields with the given prefix ("" for the receiver, "Sender" or "Return").
     *
     * @return array<string, string>
     */
    public function toArray(string $prefix = ''): array
    {
        $fields = [
            'EMail' => $this->email,
            'FirstName' => $this->firstName,
            'LastName' => $this->lastName,
            'CompanyName' => $this->companyName,
            'StreetName' => $this->street,
            'BuildingNumber' => $this->buildingNumber,
            'FlatNumber' => $this->flatNumber,
            'City' => $this->city,
            'PostCode' => $this->postCode,
            'PhoneNumber' => self::phone($this->phone),
        ];

        $result = [];

        foreach ($fields as $name => $value) {
            if ($value !== null && $value !== '') {
                $result[$prefix . $name] = $value;
            }
        }

        return $result;
    }

    private static function phone(string $phone): string
    {
        $digits = preg_replace('/[^\d+]/', '', $phone) ?? $phone;

        return str_starts_with($digits, '0048') ? '+48' . substr($digits, 4) : $digits;
    }
}

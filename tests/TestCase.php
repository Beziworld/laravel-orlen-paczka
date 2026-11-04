<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Tests;

use Beziworld\OrlenPaczka\OrlenPaczkaServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string ENDPOINT = 'https://api-test.orlenpaczka.pl/WebServicePwR/WebServicePwR.asmx';

    public const string NS = 'https://91.242.220.103/WebServicePwR';

    protected function getPackageProviders($app): array
    {
        return [OrlenPaczkaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('orlen-paczka.partner_id', '1234567890');
        $app['config']->set('orlen-paczka.partner_key', 'abcdefghij');
        $app['config']->set('orlen-paczka.sandbox', true);
        $app['config']->set('orlen-paczka.sender', [
            'email' => 'sklep@acme.pl',
            'company_name' => 'ACME',
            'street' => 'Prosta',
            'building_number' => '1',
            'city' => 'Warszawa',
            'post_code' => '00-001',
            'phone' => '500 600 700',
        ]);
    }

    /**
     * Wraps a response element in a SOAP envelope.
     */
    public static function soap(string $operation, string $content): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><'
            . $operation . 'Response xmlns="' . self::NS . '">' . $content . '</' . $operation . 'Response></soap:Body></soap:Envelope>';
    }

    /**
     * Builds a .NET DataSet result element with the given rows.
     *
     * @param list<array<string, string>> $rows
     */
    public static function dataSet(string $result, array $rows, string $table = 'Table'): string
    {
        $xml = '';

        foreach ($rows as $index => $row) {
            $xml .= '<' . $table . ' diffgr:id="' . $table . ($index + 1) . '">';

            foreach ($row as $name => $value) {
                $xml .= '<' . $name . '>' . htmlspecialchars($value) . '</' . $name . '>';
            }

            $xml .= '</' . $table . '>';
        }

        return '<' . $result . '><xs:schema id="NewDataSet" xmlns="" xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:element name="NewDataSet"/></xs:schema>'
            . '<diffgr:diffgram xmlns:msdata="urn:schemas-microsoft-com:xml-msdata" xmlns:diffgr="urn:schemas-microsoft-com:xml-diffgram-v1"><NewDataSet xmlns="">'
            . $xml . '</NewDataSet></diffgr:diffgram></' . $result . '>';
    }
}

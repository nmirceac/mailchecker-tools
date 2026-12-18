<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Tests\TestCase;

class CompaniesTest extends TestCase
{
    public function test_a_company_companies_and_a_vat_number(): void
    {
        Http::fake([
            self::API.'/companies/ro/RO1590082*' => Http::response(['data' => ['cui' => '1590082', 'valid' => true, 'reason' => null, 'found' => true, 'company' => ['name' => 'OMV PETROM SA'], 'financials' => [], 'stale' => false, 'fetched_at' => null]]),
            self::API.'/companies/ro/batch' => Http::response(['data' => [['cui' => '1590082', 'found' => true], ['cui' => '14399840', 'found' => false]]]),
            self::API.'/vat-numbers/DE123456789*' => Http::response(['data' => ['vat_number' => 'DE123456789', 'valid' => true, 'name' => null]]),
            self::API.'/vat-numbers/FR12345678901*' => Http::response(['error' => ['message' => 'VIES could not answer (MS_UNAVAILABLE). Try again later.', 'status' => 503, 'reason' => 'MS_UNAVAILABLE']], 503),
        ]);

        $this->assertSame('OMV PETROM SA', Mailcheck::company('RO1590082', financials: true)['company']['name'] ?? null);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/companies/ro/RO1590082') && str_contains($r->url(), 'financials=1'));
        $this->assertSame([true, false], array_column(Mailcheck::companies(['1590082', '14399840']), 'found'));
        $this->assertTrue(Mailcheck::vatNumber('DE 123456789')['valid']);

        try {
            Mailcheck::vatNumber('FR12345678901');
            $this->fail('expected a 503');
        } catch (MailcheckApiException $e) {
            $this->assertSame([503, 'MS_UNAVAILABLE'], [$e->getCode(), $e->reason]);
        }
    }

    public function test_the_fake(): void
    {
        $fake = Mailcheck::fake()->withCompanies(['RO1590082' => ['name' => 'EXEMPLU SA']])->withVatNumbers(['DE123456789' => true]);

        $this->assertSame('EXEMPLU SA', Mailcheck::company('RO1590082')['company']['name'] ?? null);
        $this->assertFalse(Mailcheck::company('14399840')['found']);
        $this->assertTrue(Mailcheck::vatNumber('DE123456789')['valid']);
        $this->assertSame('not_registered', Mailcheck::vatNumber('FR1')['reason']);
        $fake->assertVerified('company', times: 2);
        $fake->assertVerified('vat', 'DE123456789');
    }
}

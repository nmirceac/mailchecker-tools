<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Testing\FakeMailcheckClient;
use MailcheckerTools\Tests\TestCase;

/** The verification calls: what is sent, uploads, the holidays cache and the working-day arithmetic, the fake. */
class VerificationTest extends TestCase
{
    public function test_id_numbers_and_bank_accounts_are_posted(): void
    {
        Http::fake([
            self::API.'/id-numbers' => Http::response(['data' => ['number' => '8001015009087', 'valid' => true, 'type' => 'za_id']]),
            self::API.'/bank-accounts' => Http::response(['data' => ['type' => 'iban', 'valid' => true, 'data' => ['bank' => ['code' => 'BTRL', 'name' => 'Banca Transilvania', 'bic' => 'BTRLRO22']]]]),
        ]);
        $client = app(MailcheckClient::class);

        $this->assertTrue($client->idNumber('8001015009087', country: 'ZA')['valid']);
        $this->assertSame('Banca Transilvania', $client->iban('RO70BTRL0001234567890123')['data']['bank']['name']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/id-numbers') && $r['number'] === '8001015009087' && $r['country'] === 'ZA' && ! isset($r['type']));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/bank-accounts') && $r['iban'] === 'RO70BTRL0001234567890123');
    }

    public function test_a_photo_is_uploaded_and_a_refusal_is_an_exception(): void
    {
        Http::fake([
            self::API.'/driving-licences' => Http::response(['data' => ['type' => 'za_card', 'valid' => true, 'source' => 'image']]),
            self::API.'/mrz' => Http::response(['error' => ['message' => 'No machine-readable zone was found.', 'status' => 422, 'reason' => 'mrz_not_found']], 422),
        ]);
        $photo = tempnam(sys_get_temp_dir(), 'licence');
        file_put_contents($photo, 'jpeg bytes');
        $client = app(MailcheckClient::class);

        $this->assertSame('image', $client->drivingLicence(image: $photo, card: true)['source']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/driving-licences')
            && collect($r->data())->contains(fn ($part) => ($part['name'] ?? null) === 'image' && ($part['contents'] ?? null) === 'jpeg bytes')
            && collect($r->data())->contains(fn ($part) => ($part['name'] ?? null) === 'card' && ($part['contents'] ?? null) === '1'));

        try {
            $client->mrz(image: $photo);
            $this->fail('expected a refusal');
        } catch (MailcheckApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('mrz_not_found', $e->reason);
        }
        unlink($photo);

        $this->expectException(MailcheckApiException::class);
        $client->drivingLicence(image: '/no/such/file.jpg');
    }

    public function test_holidays_are_asked_once_and_working_days_worked_out_here(): void
    {
        Http::fake([self::API.'/holidays/ZA/2026' => Http::response(['data' => ['country' => 'ZA', 'year' => 2026, 'holidays' => [
            ['date' => '2026-12-16', 'name' => 'Day of Reconciliation', 'local_name' => 'Day of Reconciliation', 'observed' => false, 'declared' => false],
            ['date' => '2026-12-25', 'name' => 'Christmas Day', 'local_name' => 'Christmas Day', 'observed' => false, 'declared' => false],
        ]]]), self::API.'/holidays/ZA/2027' => Http::response(['data' => ['country' => 'ZA', 'year' => 2027, 'holidays' => [
            ['date' => '2027-01-01', 'name' => 'New Year\'s Day', 'local_name' => 'New Year\'s Day', 'observed' => false, 'declared' => false],
        ]]])]);
        $client = app(MailcheckClient::class);

        $this->assertFalse($client->isWorkingDay('za', '2026-12-25'));
        $this->assertTrue($client->isWorkingDay('ZA', '2026-12-24'));
        $this->assertSame('2026-12-28', $client->addWorkingDays('ZA', '2026-12-18', 5));
        $this->assertSame('2026-12-15', $client->addWorkingDays('ZA', '2026-12-18', -2));
        $this->assertSame('2027-01-04', $client->nextWorkingDay('ZA', new \DateTimeImmutable('2026-12-31')));
        $this->assertSame(10, $client->workingDaysBetween('ZA', '2026-12-18', '2027-01-04'));
        Http::assertSentCount(2);   // one call per country and year, then the cache
    }

    public function test_the_fake_works_out_what_it_can(): void
    {
        $fake = Mailcheck::fake();
        $this->assertInstanceOf(FakeMailcheckClient::class, $fake);

        $this->assertSame('male', Mailcheck::idNumber('1630615123457', country: 'RO')['data']['sex']);
        $this->assertSame('checksum', Mailcheck::iban('RO70BTRL0001234567890124')['reason']);
        $this->assertSame('FNB', Mailcheck::bankAccount(['branch_code' => '250655', 'account' => '62000000000'])['data']['bank']);
        $this->assertSame('SAMPLE', Mailcheck::drivingLicence(base64_encode('bytes'))['data']['surname']);
        $this->assertTrue(Mailcheck::mrz("P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<\nL898902C36UTO7408122F1204159ZE184226B<<<<<10")['valid']);
        $this->assertTrue(Mailcheck::saIdDocument('8001015009087')['valid']);

        $fake->withHolidays('RO', 2026, ['2026-12-01', '2026-12-25']);
        $this->assertFalse(Mailcheck::isWorkingDay('RO', '2026-12-01'));
        $this->assertSame('2026-12-02', Mailcheck::nextWorkingDay('RO', '2026-11-30'));
        // A bridge day is a day off like a holiday.
        $fake->withHolidays('RO', 2027, ['2027-06-01', ['date' => '2027-05-31', 'name' => 'Zi liberă', 'kind' => 'bridge']]);
        $this->assertSame('2027-06-02', Mailcheck::nextWorkingDay('RO', '2027-05-28'));
        $this->assertSame(['public', 'bridge'], array_column(Mailcheck::holidays('RO', 2027), 'kind'));

        $fake->assertVerified('id_number');
        $fake->assertVerified('bank_account', times: 2);
        $fake->assertVerified('id_number', '1630615123457');
        $fake->assertVerified('mrz', fn (?string $mrz) => str_starts_with((string) $mrz, 'P<UTO'));
        $fake->assertVerified('mrz');

        $fake->withDocuments(['licence' => new MailcheckApiException('No licence barcode was found.', 422)]);
        $this->expectException(MailcheckApiException::class);
        Mailcheck::drivingLicence(image: '/tmp/x.jpg');
    }
}

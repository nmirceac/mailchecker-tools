<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Testing\FakeMailcheckClient;
use MailcheckerTools\Tests\TestCase;

class PhoneTest extends TestCase
{
    /** The platform's answer for 079 477 0100: a Vodacom range, ported to MTN. */
    private const PORTED = [
        'number' => '079 477 0100', 'valid' => true, 'reason' => null,
        'e164' => '+27794770100', 'international' => '+27 79 477 0100', 'national' => '079 477 0100',
        'dial' => '0794770100', 'extension' => null,
        'country' => ['iso' => 'ZA', 'iso3' => 'ZAF', 'name' => 'South Africa', 'calling_code' => '27'],
        'type' => 'mobile', 'location' => 'South Africa', 'time_zones' => ['Africa/Johannesburg'],
        'network' => ['original' => 'Vodacom', 'current' => 'MTN', 'serviced_by' => 'MTN/MTNSP', 'ported' => true, 'checked_at' => '2026-12-03T10:32:53Z'],
    ];

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function apiPhone(array $data = [], array $meta = []): array
    {
        return [
            'data' => [...self::PORTED, ...$data],
            'meta' => ['default_country' => 'ZA', 'network_lookup' => 'fetched', ...$meta],
        ];
    }

    public function test_a_check_posts_the_number_and_country_and_returns_data_and_meta(): void
    {
        Http::fake([self::API.'/phone' => Http::response($this->apiPhone())]);

        $answer = app(MailcheckClient::class)->phone(' 079 477 0100 ', ' za');

        $this->assertSame(['data' => self::PORTED, 'default_country' => 'ZA', 'network_lookup' => 'fetched'], $answer);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::API.'/phone'
            && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r->data() === ['number' => '079 477 0100', 'country' => 'ZA']);
    }

    public function test_the_country_is_left_out_when_not_given(): void
    {
        Http::fake([self::API.'/phone' => Http::response($this->apiPhone())]);

        Mailcheck::phone('079 477 0100');
        Mailcheck::phone('079 477 0100', ' ');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->data() === ['number' => '079 477 0100']);
        Http::assertNotSent(fn (Request $r) => array_key_exists('country', $r->data()));
    }

    public function test_an_invalid_number_is_an_answer_not_an_error(): void
    {
        $invalid = [
            'number' => '082 123', 'valid' => false, 'reason' => 'too_short',
            'e164' => null, 'international' => null, 'national' => null, 'dial' => null, 'extension' => null,
            'country' => ['iso' => 'ZA', 'iso3' => 'ZAF', 'name' => 'South Africa', 'calling_code' => '27'],
            'type' => null, 'location' => null, 'time_zones' => [],
            'network' => ['original' => null, 'current' => null, 'serviced_by' => null, 'ported' => null, 'checked_at' => null],
        ];
        Http::fake([self::API.'/phone' => Http::response($this->apiPhone($invalid, ['network_lookup' => 'skipped']))]);

        $answer = Mailcheck::phone('082 123');

        $this->assertFalse($answer['data']['valid']);
        $this->assertSame('too_short', $answer['data']['reason']);
        $this->assertNull($answer['data']['e164']);
        $this->assertSame('skipped', $answer['network_lookup']);
    }

    public function test_errors_become_exceptions(): void
    {
        Http::fake([
            self::API.'/phone' => Http::response(['error' => [
                'message' => 'The country must be the ISO code of a country, such as ZA.', 'status' => 422,
                'errors' => ['country' => ['The country must be the ISO code of a country, such as ZA.']],
            ]], 422),
        ]);

        try {
            Mailcheck::phone('082 123 4567', 'XX');
            $this->fail('Expected an exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(['country' => ['The country must be the ISO code of a country, such as ZA.']], $e->errors);
            $this->assertFalse($e->isRetryable());
        }
        Http::assertSentCount(1);   // a 4xx is final
    }

    public function test_the_fake_reads_numbers_like_the_platform(): void
    {
        $this->travelTo('2026-12-03 10:32:53');
        $fake = Mailcheck::fake();
        $fake->assertNoPhoneChecks();

        $this->assertSame(['data' => self::PORTED, 'default_country' => 'ZA', 'network_lookup' => 'fetched'], Mailcheck::phone('079 477 0100'));

        $vodacom = Mailcheck::phone('+27 (0) 82 123 4567');
        $this->assertSame('+27821234567', $vodacom['data']['e164']);
        $this->assertSame(['original' => 'Vodacom', 'current' => 'Vodacom', 'serviced_by' => 'VODACOM/VODASP', 'ported' => false, 'checked_at' => '2026-12-03T10:32:53Z'], $vodacom['data']['network']);
        $this->assertSame('MTN', Mailcheck::phone('0027831234567')['data']['network']['original']);

        $down = Mailcheck::phone('084 123 4599');
        $this->assertSame('unavailable', $down['network_lookup']);
        $this->assertSame(['original' => 'Cell C', 'current' => null, 'serviced_by' => null, 'ported' => null, 'checked_at' => null], $down['data']['network']);

        $landline = Mailcheck::phone('021 123 4567')['data'];
        $this->assertSame(['fixed_line', null, 'Telkom'], [$landline['type'], $landline['network']['original'], $landline['network']['current']]);

        $uk = Mailcheck::phone('+44 7700 900123');
        $this->assertSame(['GB', '+44 7700 900123', '00447700900123', 'mobile'], [$uk['data']['country']['iso'], $uk['data']['international'], $uk['data']['dial'], $uk['data']['type']]);
        $this->assertSame(['original' => 'Vodafone', 'current' => null, 'serviced_by' => null, 'ported' => null, 'checked_at' => null], $uk['data']['network']);
        $this->assertSame('skipped', $uk['network_lookup']);

        $romanian = Mailcheck::phone('0721 234 567', 'ro');
        $this->assertSame(['+40 721 234 567', '0721234567', 'RO', 'skipped'], [$romanian['data']['international'], $romanian['data']['dial'], $romanian['default_country'], $romanian['network_lookup']]);

        $short = Mailcheck::phone('082 123 456');
        $this->assertSame([false, 'too_short', 'ZA', null, 'skipped'], [$short['data']['valid'], $short['data']['reason'], $short['data']['country']['iso'], $short['data']['e164'], $short['network_lookup']]);
        $this->assertSame('too_long', Mailcheck::phone('082 123 45678')['data']['reason']);
        $this->assertSame(['not_a_number', null], [Mailcheck::phone('n/a')['data']['reason'], Mailcheck::phone('n/a')['data']['country']]);
        $this->assertSame(['invalid_country_code', null], [Mailcheck::phone('+33 6 12 34 56 78')['data']['reason'], Mailcheck::phone('+33 6 12 34 56 78')['data']['country']]);
        $this->assertThrows(fn () => Mailcheck::phone(' '), MailcheckApiException::class);
        $this->assertThrows(fn () => Mailcheck::phone('082 123 4567', 'ZAF'), MailcheckApiException::class);

        $fake->assertPhoneChecked('079 477 0100');
        $fake->assertPhoneChecked(fn (string $number, ?string $country) => $country === 'RO');
        $fake->assertPhoneChecked(null, 15);
        Http::assertNothingSent();
    }

    public function test_the_fake_takes_canned_answers(): void
    {
        $fake = Mailcheck::fake()->withPhones([
            '082 123 4567' => ['network' => ['current' => 'Cell C', 'ported' => true], 'network_lookup' => 'stale'],
            '+1 416 555 0199' => ['valid' => true, 'reason' => null, 'country' => ['iso' => 'CA', 'iso3' => 'CAN', 'name' => 'Canada', 'calling_code' => '1']],
            '083 000 0000' => new MailcheckApiException('Too many requests.', 429),
        ]);

        $ported = Mailcheck::phone('082 123 4567');
        $this->assertSame(['Vodacom', 'Cell C', true, 'stale'], [$ported['data']['network']['original'], $ported['data']['network']['current'], $ported['data']['network']['ported'], $ported['network_lookup']]);
        $this->assertSame('CA', Mailcheck::phone('+1 416 555 0199')['data']['country']['iso']);
        $this->assertThrows(fn () => Mailcheck::phone('083 000 0000'), MailcheckApiException::class);

        $this->assertSame(
            FakeMailcheckClient::phoneAnswer('+44 7700 900123', overrides: ['type' => 'voip']),
            [...FakeMailcheckClient::phoneAnswer('+44 7700 900123'), 'type' => 'voip'],
        );
        $fake->assertPhoneChecked('083 000 0000');
        $fake->assertPhoneChecked(null, 3);
    }

    public function test_the_phone_command(): void
    {
        Mailcheck::fake()->withPhones(['083 000 0000' => new MailcheckApiException('The number field is required.', 422)]);

        $this->artisan('mailchecker:phone', ['number' => '079 477 0100'])
            ->expectsOutputToContain('+27794770100')
            ->expectsOutputToContain('MTN/MTNSP')
            ->expectsOutputToContain('network looked up now')
            ->assertSuccessful();
        $this->artisan('mailchecker:phone', ['number' => '07700 900123', '--country' => 'GB'])
            ->expectsOutputToContain('United Kingdom')
            ->expectsOutputToContain('no network lookup')
            ->assertSuccessful();
        $this->artisan('mailchecker:phone', ['number' => '083 000 0000'])->expectsOutputToContain('required')->assertFailed();
    }
}

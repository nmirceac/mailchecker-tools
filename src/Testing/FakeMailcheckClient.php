<?php

namespace MailcheckerTools\Testing;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Str;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Mailcheck::fake(): answers every call locally and records it. Results are given per address
 * ('*' for the rest; default "valid"): valid, invalid, or unknown (final).
 */
class FakeMailcheckClient extends MailcheckClient
{
    /** @var array<string, array<string, mixed>> checks by id */
    public array $checks = [];

    /** @var list<int> sizes of the batch calls */
    public array $batches = [];

    /** @var array{url: string|null, secret: string, events: list<string>} */
    public array $webhookSettings = ['url' => null, 'secret' => 'whsec_fake', 'events' => ['check.completed', 'webhook.test']];

    /** @var array<string, array<string, mixed>|Throwable> GeoIP answers by address ('*' for the rest) */
    public array $geoipAnswers = [];

    /** @var list<string> addresses looked up, in order */
    public array $geoipLookups = [];

    /** @var array<string, array<string, mixed>|Throwable> phone answers by number as given ('*' for the rest) */
    public array $phoneAnswers = [];

    /** @var list<array{number: string, country: string|null}> phone numbers checked, in order */
    public array $phoneChecks = [];

    /**
     * The countries the fake reads numbers of (others: invalid_country_code): the national number's digit
     * groups, the first digits of mobile numbers, and who mobile ranges were given to.
     */
    private const PHONE_COUNTRIES = [
        'ZA' => ['iso3' => 'ZAF', 'name' => 'South Africa', 'calling_code' => '27', 'groups' => [2, 3, 4], 'mobile' => '678', 'time_zone' => 'Africa/Johannesburg', 'network' => null],
        'GB' => ['iso3' => 'GBR', 'name' => 'United Kingdom', 'calling_code' => '44', 'groups' => [4, 6], 'mobile' => '7', 'time_zone' => 'Europe/London', 'network' => 'Vodafone'],
        'RO' => ['iso3' => 'ROU', 'name' => 'Romania', 'calling_code' => '40', 'groups' => [3, 3, 3], 'mobile' => '7', 'time_zone' => 'Europe/Bucharest', 'network' => 'Orange'],
    ];

    /** South African mobile ranges (after the 0) by network, and how the porting database names each (as the platform's fake porting driver). */
    private const ZA_RANGES = [
        '72' => 'Vodacom', '76' => 'Vodacom', '79' => 'Vodacom', '82' => 'Vodacom', '73' => 'MTN', '78' => 'MTN', '83' => 'MTN',
        '62' => 'Cell C', '74' => 'Cell C', '84' => 'Cell C', '67' => 'Telkom', '68' => 'Telkom', '81' => 'Telkom',
    ];

    private const ZA_SERVICED_BY = ['Vodacom' => 'VODACOM/VODASP', 'MTN' => 'MTN/MTNSP', 'Cell C' => 'CELLC/CELLCSP', 'Telkom' => 'TELKOM/TELKOMSP'];

    /** @var array<string, float|Throwable> exchange rates by "FROM/TO" ('*' for the rest) */
    public array $exchangeRates = [];

    /** @var list<string> exchange rates asked for, as "FROM/TO", in order */
    public array $exchangeRateRequests = [];

    /** How many of each currency one EUR buys by default (the platform's FOREX_DRIVER=fake rates). */
    public const EUR_RATES = [
        'AUD' => 2.0, 'CAD' => 1.6, 'CHF' => 0.9375, 'EUR' => 1.0, 'GBP' => 0.8,
        'JPY' => 200.0, 'RON' => 5.0, 'SEK' => 12.5, 'USD' => 1.25, 'ZAR' => 20.0,
    ];

    /**
     * @param  array<string, string|array<string, mixed>>  $results  email (or "*") => valid|invalid|unknown, or an
     *                                                               array with result and flags, e.g. ['result' => 'valid', 'disposable' => true]
     */
    public function __construct(public array $results = [])
    {
        parent::__construct('mailchecker.fake', 'fake-token');
    }

    public function check(string $email, bool $async = false, ?string $reference = null, bool $force = false, ?int $maxAgeHours = null): array
    {
        $email = Str::lower(trim($email));
        foreach ($this->checks as $existing) {
            if ($reference !== null && $existing['reference'] === $reference) {
                return $existing + ['created' => false];
            }
        }

        $check = $this->make($email, $reference, $async ? 'async' : 'sync', $async);
        $this->checks[$check['id']] = $check;

        return $check + ['created' => true];
    }

    public function checkBatch(array $items, bool $force = false): array
    {
        $this->batches[] = count($items);
        $batchId = (string) Str::ulid();

        return array_map(function ($item, int $index) use ($batchId) {
            $email = Str::lower(trim(is_array($item) ? (string) $item['email'] : (string) $item));
            $check = $this->make($email, is_array($item) ? ($item['reference'] ?? null) : null, 'batch', true) + ['batch_id' => $batchId];
            $this->checks[$check['id']] = $check;

            return ['index' => $index, 'created' => true, 'check' => $check, 'errors' => null, 'batch_id' => $batchId];
        }, $items, array_keys($items));
    }

    public function getCheck(string $id): array
    {
        return $this->checks[$id] ?? throw new MailcheckApiException('Not found.', 404);
    }

    public function checks(array $filters = []): array
    {
        return ['data' => array_values($this->checks), 'next_cursor' => null];
    }

    public function webhook(): array
    {
        return $this->webhookSettings;
    }

    public function updateWebhook(?string $url, bool $rotateSecret = false): array
    {
        $this->webhookSettings['url'] = $url;
        if ($rotateSecret) {
            $this->webhookSettings['secret'] = 'whsec_'.Str::random(40);
        }

        return $this->webhookSettings;
    }

    public function testWebhook(): array
    {
        return ['ok' => true, 'status' => 200, 'error' => null];
    }

    /**
     * Canned GeoIP answers by address ('*' for the rest): fields merged over a default answer
     * (Cape Town, ZA), or an exception to throw.
     *
     *     Mailcheck::fake()->withGeoip(['10.0.0.1' => ['success' => false], '*' => ['country_code' => 'RO']]);
     *
     * @param  array<string, array<string, mixed>|Throwable>  $answers
     */
    public function withGeoip(array $answers): static
    {
        foreach ($answers as $ip => $answer) {
            $this->geoipAnswers[strtolower(trim((string) $ip))] = $answer;
        }

        return $this;
    }

    public function geoip(string $ip): array
    {
        $ip = strtolower(trim($ip));
        $this->geoipLookups[] = $ip;

        $answer = $this->geoipAnswers[$ip] ?? $this->geoipAnswers['*'] ?? [];
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return ['data' => self::geoipAnswer($ip, $answer), 'cached' => false, 'stale' => false, 'fetched_at' => now()->utc()->toIso8601ZuluString()];
    }

    /**
     * A GeoIP answer in the platform's shape (a located address unless overridden).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function geoipAnswer(string $ip, array $overrides = []): array
    {
        return array_merge([
            'ip' => $ip, 'isp' => 'Fake Telecom', 'org' => 'Fake Telecom', 'hostname' => '',
            'latitude' => -33.9249, 'longitude' => 18.4241, 'postal_code' => '', 'city' => 'Cape Town',
            'country_code' => 'ZA', 'country_name' => 'South Africa', 'continent_code' => 'AF', 'continent_name' => 'Africa',
            'region' => 'Western Cape', 'district' => '', 'timezone_name' => 'Africa/Johannesburg', 'connection_type' => 'Corporate',
            'asn_number' => 64500, 'asn_org' => 'Fake Telecom', 'asn' => 'AS64500 - Fake Telecom',
            'currency_code' => 'ZAR', 'currency_name' => 'South African Rand', 'language_code' => 'en', 'language_name' => 'English',
            'success' => true, 'premium' => false,
        ], $overrides);
    }

    /** Assert an address was looked up ($times times), or that a lookup matches the callback. */
    public function assertGeoipLookedUp(string|Closure|null $ip = null, int $times = 1): void
    {
        $matches = array_filter($this->geoipLookups, fn (string $looked) => match (true) {
            $ip === null => true,
            $ip instanceof Closure => (bool) $ip($looked),
            default => $looked === strtolower(trim($ip)),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of GeoIP lookups'.(is_string($ip) ? " for {$ip}" : '').'.');
    }

    public function assertNoGeoipLookups(): void
    {
        Assert::assertSame([], $this->geoipLookups, 'IP addresses were looked up unexpectedly.');
    }

    /**
     * Canned phone answers by number, as given ('*' for the rest): fields merged over the fake's own answer
     * for that number (country and network key by key; default_country and network_lookup set those), or an
     * exception to throw.
     *
     *     Mailcheck::fake()->withPhones(['082 123 4567' => ['network' => ['current' => 'Cell C', 'ported' => true]]]);
     *
     * @param  array<string, array<string, mixed>|Throwable>  $answers
     */
    public function withPhones(array $answers): static
    {
        foreach ($answers as $number => $answer) {
            $this->phoneAnswers[trim((string) $number)] = $answer;
        }

        return $this;
    }

    /**
     * Without a canned answer, numbers are read like the platform does, for South Africa (the default
     * country), the United Kingdom and Romania only; South African numbers follow the platform's fake
     * porting driver:
     *
     *   082 123 4567, +27 82 123 4567, 0027…    valid South African mobile (0[6-8]…), not ported, network by
     *                                           range (082 Vodacom, 083 MTN, 084 Cell C, 081 Telkom, …)
     *   …00                                     ported to MTN (079 477 0100: Vodacom → MTN)
     *   …99                                     the porting database couldn't be reached (network_lookup unavailable)
     *   021 …                                   a South African fixed line (no range holder)
     *   +44 7700 900123, +40 721 234 567        a UK or Romanian number (network_lookup skipped)
     *   fewer / more than 9 digits after the 0  too_short / too_long (10 for the UK)
     *   no digits                               not_a_number
     *   another country code or $country        invalid_country_code
     *   an empty number, or a $country that isn't two letters: a 422 MailcheckApiException
     */
    public function phone(string $number, ?string $country = null): array
    {
        $number = trim($number);
        $country = blank($country) ? null : strtoupper(trim((string) $country));
        $this->phoneChecks[] = ['number' => $number, 'country' => $country];

        $answer = $this->phoneAnswers[$number] ?? $this->phoneAnswers['*'] ?? [];
        if ($answer instanceof Throwable) {
            throw $answer;
        }
        if ($number === '') {
            throw new MailcheckApiException('The number field is required.', 422, ['number' => ['The number field is required.']]);
        }
        if ($country !== null && preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new MailcheckApiException('The country must be the ISO code of a country, such as ZA.', 422, ['country' => ['The country must be the ISO code of a country, such as ZA.']]);
        }

        $meta = array_intersect_key($answer, ['default_country' => true, 'network_lookup' => true]);
        $data = self::phoneAnswer($number, $country, array_diff_key($answer, $meta));
        $southAfrican = $data['valid'] === true && is_array($data['country']) && $data['country']['iso'] === 'ZA';
        $lookup = match (true) {
            ! $southAfrican => 'skipped',
            is_array($data['network']) && ($data['network']['checked_at'] ?? null) === null => 'unavailable',
            default => 'fetched',
        };

        return [
            'data' => $data,
            'default_country' => (string) ($meta['default_country'] ?? $country ?? 'ZA'),
            'network_lookup' => (string) ($meta['network_lookup'] ?? $lookup),
        ];
    }

    /**
     * A phone answer in the platform's shape (see phone() for how numbers are read), with overrides merged
     * over it (country and network key by key).
     *
     * @param  string|null  $country  the country of a number without a country code (default ZA)
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function phoneAnswer(string $number, ?string $country = null, array $overrides = []): array
    {
        $number = trim($number);
        $default = strtoupper($country ?? 'ZA');
        $digits = (string) preg_replace('/\D/', '', $number);
        $international = str_starts_with($number, '+') || str_starts_with($digits, '00');
        if ($international && ! str_starts_with($number, '+')) {
            $digits = substr($digits, 2);
        }

        $iso = $international ? null : $default;
        if ($international) {
            foreach (self::PHONE_COUNTRIES as $code => $known) {
                if (str_starts_with($digits, $known['calling_code'])) {
                    $iso = $code;
                }
            }
        }
        $info = $iso === null ? null : (self::PHONE_COUNTRIES[$iso] ?? null);

        // The national number, without the trunk 0 (082…, +27 (0) 82…).
        $national = $info === null ? '' : ($international ? substr($digits, strlen($info['calling_code'])) : $digits);
        $national = str_starts_with($national, '0') ? substr($national, 1) : $national;
        $reason = match (true) {
            $digits === '' => 'not_a_number',
            $info === null => 'invalid_country_code',
            strlen($national) < array_sum($info['groups']) => 'too_short',
            strlen($national) > array_sum($info['groups']) => 'too_long',
            default => null,
        };

        $answer = [
            'number' => $number, 'valid' => $reason === null, 'reason' => $reason,
            'e164' => null, 'international' => null, 'national' => null, 'dial' => null, 'extension' => null,
            'country' => $info === null || $digits === '' ? null : ['iso' => $iso, 'iso3' => $info['iso3'], 'name' => $info['name'], 'calling_code' => $info['calling_code']],
            'type' => null, 'location' => null, 'time_zones' => [],
            'network' => ['original' => null, 'current' => null, 'serviced_by' => null, 'ported' => null, 'checked_at' => null],
        ];

        if ($reason === null) {
            $grouped = [];
            $rest = $national;
            foreach ($info['groups'] as $length) {
                $grouped[] = substr($rest, 0, $length);
                $rest = substr($rest, $length);
            }
            $grouped = implode(' ', $grouped);
            $mobile = str_contains($info['mobile'], $national[0]);
            $original = ! $mobile ? null : ($iso === 'ZA' ? (self::ZA_RANGES[substr($national, 0, 2)] ?? null) : $info['network']);

            $answer = array_merge($answer, [
                'e164' => "+{$info['calling_code']}{$national}",
                'international' => "+{$info['calling_code']} {$grouped}",
                'national' => "0{$grouped}",
                'dial' => $iso === $default ? "0{$national}" : "00{$info['calling_code']}{$national}",
                'type' => $mobile ? 'mobile' : 'fixed_line',
                'location' => $info['name'],
                'time_zones' => [$info['time_zone']],
                'network' => $iso === 'ZA' ? self::southAfricanNetwork($national, $original) : ['original' => $original] + $answer['network'],
            ]);
        }

        foreach ($overrides as $key => $value) {
            $answer[$key] = is_array($value) && is_array($answer[$key] ?? null) && ! array_is_list($value) ? array_merge($answer[$key], $value) : $value;
        }

        return $answer;
    }

    /** Assert a number was checked ($times times), as given, or that a check matches the callback (number, country). */
    public function assertPhoneChecked(string|Closure|null $number = null, int $times = 1): void
    {
        $matches = array_filter($this->phoneChecks, fn (array $checked) => match (true) {
            $number === null => true,
            $number instanceof Closure => (bool) $number($checked['number'], $checked['country']),
            default => $checked['number'] === trim($number),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of phone checks'.(is_string($number) ? " for {$number}" : '').'.');
    }

    public function assertNoPhoneChecks(): void
    {
        Assert::assertSame([], $this->phoneChecks, 'Phone numbers were checked unexpectedly.');
    }

    /**
     * What the platform's fake porting driver says of a South African number: …00 ported to MTN, …99 no
     * answer, others still with the network their range was given to (Telkom when not known).
     *
     * @return array{original: string|null, current: string|null, serviced_by: string|null, ported: bool|null, checked_at: string|null}
     */
    private static function southAfricanNetwork(string $national, ?string $original): array
    {
        $current = match (substr($national, -2)) {
            '00' => 'MTN',
            '99' => null,
            default => $original ?? 'Telkom',
        };

        return [
            'original' => $original,
            'current' => $current,
            'serviced_by' => $current === null ? null : (self::ZA_SERVICED_BY[$current] ?? null),
            'ported' => $current === null ? null : str_ends_with($national, '00'),
            'checked_at' => $current === null ? null : now()->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * Canned exchange rates by "FROM/TO" (the other direction is worked out), '*' for the rest,
     * or an exception to throw. Without one, the rates follow EUR_RATES (USD/ZAR 16).
     *
     *     Mailcheck::fake()->withExchangeRates(['USD/ZAR' => 18.2, 'EUR/RON' => new MailcheckApiException('…', 503)]);
     *
     * @param  array<string, float|int|Throwable>  $rates
     */
    public function withExchangeRates(array $rates): static
    {
        foreach ($rates as $pair => $rate) {
            $this->exchangeRates[strtoupper(str_replace(' ', '', (string) $pair))] = $rate instanceof Throwable ? $rate : (float) $rate;
        }

        return $this;
    }

    public function exchangeRate(string $from, string $to, DateTimeInterface|string|null $date = null): array
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        $date = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : (blank($date) ? now()->utc()->toDateString() : trim($date));
        $this->exchangeRateRequests[] = "{$from}/{$to}";

        $inverse = $this->exchangeRates["{$to}/{$from}"] ?? null;
        $rate = match (true) {
            $from === $to => 1.0,
            isset($this->exchangeRates["{$from}/{$to}"]) => $this->exchangeRates["{$from}/{$to}"],
            is_float($inverse) => 1 / $inverse,
            isset($this->exchangeRates['*']) => $this->exchangeRates['*'],
            isset(self::EUR_RATES[$from], self::EUR_RATES[$to]) => self::EUR_RATES[$to] / self::EUR_RATES[$from],
            default => new MailcheckApiException("Unsupported currency {$from}/{$to}.", 422, ['from' => ['Unsupported currency.']]),
        };
        if ($rate instanceof Throwable) {
            throw $rate;
        }

        return [
            'from' => $from, 'to' => $to, 'date' => $date, 'rate' => $rate,
            'cached' => false, 'stale' => false, 'fetched_at' => $from === $to ? null : now()->utc()->toIso8601ZuluString(),
        ];
    }

    /** Assert a rate was asked for ($times times), e.g. 'USD/ZAR', or that a request matches the callback. */
    public function assertExchangeRateRequested(string|Closure|null $pair = null, int $times = 1): void
    {
        $matches = array_filter($this->exchangeRateRequests, fn (string $asked) => match (true) {
            $pair === null => true,
            $pair instanceof Closure => (bool) $pair($asked),
            default => $asked === strtoupper(str_replace(' ', '', $pair)),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of exchange rate requests'.(is_string($pair) ? " for {$pair}" : '').'.');
    }

    public function assertNoExchangeRateRequests(): void
    {
        Assert::assertSame([], $this->exchangeRateRequests, 'Exchange rates were asked for unexpectedly.');
    }

    /** Assert an address was checked ($times times), or that a check matches the callback. */
    public function assertChecked(string|Closure|null $email = null, int $times = 1): void
    {
        $matches = array_filter($this->checks, fn (array $c) => match (true) {
            $email === null => true,
            $email instanceof Closure => (bool) $email($c),
            default => $c['email'] === Str::lower(trim($email)),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of checks'.(is_string($email) ? " for {$email}" : '').'.');
    }

    public function assertNothingChecked(): void
    {
        Assert::assertSame([], $this->checks, 'Addresses were checked unexpectedly.');
    }

    public function assertBatchChecked(?int $size = null): void
    {
        Assert::assertNotEmpty($this->batches, 'No batch was checked.');
        if ($size !== null) {
            Assert::assertContains($size, $this->batches, "No batch of {$size} address(es) was checked.");
        }
    }

    /** @return array<string, mixed> */
    private function make(string $email, ?string $reference, string $mode, bool $queued): array
    {
        $spec = $this->results[$email] ?? $this->results['*'] ?? 'valid';
        $spec = is_array($spec) ? $spec : ['result' => $spec];
        $catchAll = $spec['catch_all'] ?? null;
        // As on the platform: a catch-all domain makes an accepted address unknown (reason accept_all).
        $result = (string) ($spec['result'] ?? ($catchAll === true ? 'unknown' : 'valid'));
        $reason = $catchAll === true && $result === 'unknown' ? 'accept_all' : (['valid' => 'accepted', 'invalid' => 'rejected'][$result] ?? 'greylisted');
        $now = now()->utc()->toIso8601ZuluString();

        return [
            'id' => (string) Str::ulid(),
            'email' => $email,
            'reference' => $reference ?? (string) Str::uuid(),
            'batch_id' => null,
            'mode' => $mode,
            'state' => $queued ? 'queued' : 'completed',
            'result' => $queued ? null : $result,
            'reason' => $queued ? null : $reason,
            'final' => ! $queued,
            'cached' => false,
            'mx_host' => $queued ? null : 'mx.fake.test',
            'smtp_code' => $queued ? null : ['valid' => 250, 'invalid' => 550][$result] ?? 450,
            'smtp_response' => null,
            'checked_at' => $queued ? null : $now,
            'requested_at' => $now,
            'completed_at' => $queued ? null : $now,
            'catch_all' => $queued ? null : ($catchAll ?? ($result === 'unknown' ? null : false)),
            'role' => (bool) ($spec['role'] ?? false),
            'free' => (bool) ($spec['free'] ?? false),
            'disposable' => (bool) ($spec['disposable'] ?? false),
            'did_you_mean' => isset($spec['did_you_mean']) ? (string) $spec['did_you_mean'] : null,
        ];
    }
}

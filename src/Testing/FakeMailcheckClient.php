<?php

namespace MailcheckerTools\Testing;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Storage\IconStore;
use MailcheckerTools\Storage\LinkStore;
use MailcheckerTools\Verification\Iban;
use MailcheckerTools\Verification\IdNumberTypes;
use MailcheckerTools\Verification\Mrz;
use MailcheckerTools\Verification\SouthAfricanAccount;
use MailcheckerTools\Verification\Types\SouthAfricanId;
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

    /** @var array{url: string|null, secret: string, events: list<string>, link_stats: string} */
    public array $webhookSettings = ['url' => null, 'secret' => 'whsec_fake', 'events' => ['check.completed', 'links.clicks', 'webshot.completed', 'webshot.changed', 'domain.reported', 'webhook.test'], 'link_stats' => 'off'];

    /** @var array<string, array<string, mixed>|Throwable> webshot answers by URL ('html' for HTML sent, 'email' for an email, '*' for the rest; a curl by its URL) */
    public array $webshotAnswers = [];

    /** @var list<array{url: string|null, html: string|null, curl: string|null, email: string|null, options: array<string, mixed>}> webshots asked for, in order */
    public array $webshotsTaken = [];

    /** @var array<string, array<string, mixed>> watched pages by id, as watchPage() answered them */
    public array $watchStore = [];

    /** @var list<array{url: string, options: array<string, mixed>}> pages watched with watchPage(), in order */
    public array $pagesWatched = [];

    /** @var array<string, array<string, mixed>> webshots by id */
    public array $webshotStore = [];

    /** @var list<array{kind: string, body: array<string, mixed>}> avatars, badges and QR codes drawn, in order */
    public array $imagesDrawn = [];

    /** @var array<string, array<string, mixed>> domain reports by id */
    public array $domainReportStore = [];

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

    /** @var array<string, array<string, mixed>|Throwable> icon answers by slug ('*' for the rest): fields to override, or thrown */
    public array $iconAnswers = [];

    /** @var list<array{icon: string, options: array<string, mixed>}> icons drawn, in order */
    public array $iconRenders = [];

    /** @var array<string, array{svg: string, options: array<string, mixed>}> the application's own icons, by slug */
    public array $ownIcons = [];

    /** Icons the fake knows (slug => name, kind, collection, logo); the platform's library has about 7,500. */
    private const ICON_LIBRARY = [
        'facebook' => ['Facebook', 'glyph', 'social', true], 'instagram' => ['Instagram', 'glyph', 'social', true],
        'linkedin' => ['LinkedIn', 'glyph', 'social', true], 'x' => ['X', 'glyph', 'social', true],
        'youtube' => ['YouTube', 'glyph', 'social', true], 'wa' => ['WhatsApp', 'glyph', 'social', true],
        'mail' => ['Mail', 'glyph', 'social', false], 'website' => ['Website', 'glyph', 'social', false],
        'mdiAccount' => ['Account', 'glyph', 'mdi', false], 'mdiEmailOutline' => ['Email outline', 'glyph', 'mdi', false],
        'headersep' => ['Header separator', 'artwork', 'custom', false],
    ];

    /** @var array<string, array<string, mixed>|Throwable> link answers by destination URL ('*' for the rest): fields to override, or thrown */
    public array $linkAnswers = [];

    /** @var list<array{url: string, reference: string|null, expires_at: string|null, unique: bool}> links asked for, in order */
    public array $shortened = [];

    /** @var array<string, array<string, mixed>> the application's links, by code, in the order they were made */
    public array $links = [];

    /** @var array<string, true> the codes of the links made with `unique` (never returned for another request) */
    private array $uniqueLinks = [];

    /** Where the fake's short URLs live (the platform's: https://rw2.ro). */
    public const SHORT_URL = 'https://short.example.test';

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

    public function updateWebhook(?string $url, bool $rotateSecret = false, ?string $linkStats = null): array
    {
        if ($linkStats !== null && ! in_array($linkStats, ['off', 'daily', 'hourly'], true)) {
            throw new MailcheckApiException('The selected link stats is invalid.', 422, ['link_stats' => ['The selected link stats is invalid.']]);
        }
        $this->webhookSettings['url'] = $url;
        $this->webhookSettings['link_stats'] = $linkStats ?? $this->webhookSettings['link_stats'];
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

    public function exchangeRate(string $from, string $to, DateTimeInterface|string|null $date = null, ?string $source = null): array
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        $date = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : (blank($date) ? now()->utc()->toDateString() : trim($date));
        $this->exchangeRateRequests[] = "{$from}/{$to}";

        return [
            'from' => $from, 'to' => $to, 'date' => $date, 'rate' => $this->fakeRate($from, $to),
            'cached' => false, 'stale' => false, 'fetched_at' => $from === $to ? null : now()->utc()->toIso8601ZuluString(),
            'source' => $this->fakeSource($from, $to, $source),
        ];
    }

    /** The same canned rates as exchangeRate(), as a month's average over 21 days. */
    public function monthlyRate(string $from, string $to, DateTimeInterface|string $month, ?string $source = null): array
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        $month = $month instanceof DateTimeInterface ? $month->format('Y-m') : substr(trim($month), 0, 7);
        $this->exchangeRateRequests[] = "{$from}/{$to}";

        return [
            'from' => $from, 'to' => $to, 'month' => $month, 'rate' => $this->fakeRate($from, $to),
            'source' => $this->fakeSource($from, $to, $source), 'days' => $from === $to ? 0 : 21,
            'complete' => $month < now()->utc()->format('Y-m'),
        ];
    }

    private function fakeRate(string $from, string $to): float
    {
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

        return $rate;
    }

    private function fakeSource(string $from, string $to, ?string $source): ?string
    {
        return $from === $to ? null : (strtolower(trim((string) $source)) === 'bnr' ? 'bnr' : 'ecb');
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

    /**
     * Canned icon answers by slug ('*' for the rest): fields of the answer to override, or a Throwable to throw.
     *
     * @param  array<string, array<string, mixed>|Throwable>  $answers
     */
    public function withIcons(array $answers): static
    {
        foreach ($answers as $slug => $answer) {
            $this->iconAnswers[trim((string) $slug)] = $answer;
        }

        return $this;
    }

    /**
     * A URL on https://icons.example.test made from the icon and its parameters (the same ones, the same URL),
     * for the icons the fake knows (ICON_LIBRARY), uploaded ones and those given to withIcons(); other slugs: 422.
     * With the app's icons table on (mailchecker.icons.store), an icon asked for before comes from the table, as
     * with the real client; every call counts for assertIconRendered() either way.
     */
    public function icon(string $icon, array $options = []): array
    {
        $icon = trim($icon);
        $this->iconRenders[] = ['icon' => $icon, 'options' => $options];
        $store = app(IconStore::class);

        return $store->enabled() ? $store->remember($icon, $options, fn () => $this->fakeIcon($icon, $options)) : $this->fakeIcon($icon, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}
     */
    private function fakeIcon(string $icon, array $options): array
    {
        $answer = $this->iconAnswers[$icon] ?? $this->iconAnswers['*'] ?? [];
        if ($answer instanceof Throwable) {
            throw $answer;
        }
        if (! isset(self::ICON_LIBRARY[$icon]) && ! isset($this->ownIcons[$icon]) && ! array_key_exists($icon, $this->iconAnswers)) {
            $message = 'There is no icon with this slug (see GET /api/v2/icons).';
            throw new MailcheckApiException($message, 422, ['icon' => [$message]]);
        }

        $id = fn (string $slug, array $given) => md5((string) json_encode(self::sortedKeys(['icon' => $slug] + $given)));
        $hash = $id($icon, $options);
        $format = (string) ($options['format'] ?? 'png');
        $size = (int) ($options['size'] ?? 64);
        $before = array_filter(array_slice($this->iconRenders, 0, -1), fn (array $r) => $id($r['icon'], $r['options']) === $hash);

        return array_merge([
            'url' => 'https://icons.example.test/icons/'.substr($hash, 0, 2).'/'.$icon.'-'.$hash.'.'.($format === 'jpeg' ? 'jpg' : $format),
            'format' => $format,
            'width' => $size,
            'height' => $size,
            'bytes' => 1024,
            'hash' => $hash,
            'cached' => $before !== [],
        ], $answer);
    }

    public function icons(array $filters = []): array
    {
        $icons = [];
        foreach ($this->ownIcons as $slug => $own) {
            $icons[] = ['slug' => $slug, 'name' => (string) ($own['options']['name'] ?? $slug), 'kind' => (string) ($own['options']['kind'] ?? 'glyph'), 'collection' => 'uploaded', 'brand' => false, 'slots' => 1, 'default_colors' => ['#000000'], 'aspect' => 1.0, 'tags' => $own['options']['tags'] ?? null, 'own' => true];
        }
        foreach (self::ICON_LIBRARY as $slug => [$name, $kind, $collection, $brand]) {
            $icons[] = ['slug' => $slug, 'name' => $name, 'kind' => $kind, 'collection' => $collection, 'brand' => $brand, 'slots' => 1, 'default_colors' => ['#000000'], 'aspect' => $kind === 'glyph' ? 1.0 : 16.1, 'tags' => null, 'own' => false];
        }

        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $icons = array_values(array_filter($icons, fn (array $i) => ($search === '' || str_contains(strtolower($i['slug'].' '.$i['name']), $search))
            && (! isset($filters['kind']) || $i['kind'] === $filters['kind'])
            && (! isset($filters['collection']) || $i['collection'] === $filters['collection'])
            && (! isset($filters['brand']) || $i['brand'] === (bool) $filters['brand'])
            && (empty($filters['own']) || $i['own'])));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, (int) ($filters['per_page'] ?? 100));

        return ['data' => array_slice($icons, ($page - 1) * $perPage, $perPage), 'total' => count($icons), 'page' => $page, 'per_page' => $perPage];
    }

    public function uploadIcon(string $slug, string $svg, array $options = []): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $slug) !== 1) {
            throw new MailcheckApiException('The slug field format is invalid.', 422, ['slug' => ['The slug field format is invalid.']]);
        }
        if (! str_contains($svg, '<svg')) {
            throw new MailcheckApiException('This is not an SVG document.', 422, ['svg' => ['This is not an SVG document.']]);
        }
        $created = ! isset($this->ownIcons[$slug]);
        $this->ownIcons[$slug] = ['svg' => $svg, 'options' => $options];
        app(IconStore::class)->forget($slug);
        $data = array_values(array_filter($this->icons(['own' => true])['data'], fn (array $icon) => $icon['slug'] === $slug))[0] ?? [];

        return ['data' => $data, 'created' => $created, 'warnings' => str_contains($svg, '<script') ? ['script'] : []];
    }

    public function deleteIcon(string $slug): void
    {
        if (! isset($this->ownIcons[$slug])) {
            throw new MailcheckApiException('The application has no icon with this slug.', 404);
        }
        unset($this->ownIcons[$slug]);
        app(IconStore::class)->forget($slug);
    }

    /** Assert an icon was drawn ($times times), by slug, or that a request matches the callback (slug, options). */
    public function assertIconRendered(string|Closure|null $icon = null, int $times = 1): void
    {
        $matches = array_filter($this->iconRenders, fn (array $r) => match (true) {
            $icon === null => true,
            $icon instanceof Closure => (bool) $icon($r['icon'], $r['options']),
            default => $r['icon'] === trim($icon),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of icon renders'.(is_string($icon) ? " for {$icon}" : '').'.');
    }

    public function assertNoIconRenders(): void
    {
        Assert::assertSame([], $this->iconRenders, 'Icons were drawn unexpectedly.');
    }

    public function assertIconUploaded(string $slug): void
    {
        Assert::assertArrayHasKey($slug, $this->ownIcons, "The icon {$slug} was not uploaded.");
    }

    /**
     * Canned link answers by destination URL ('*' for the rest): fields of the link to override (also `stats`,
     * merged into what link() answers), or a Throwable to throw.
     *
     *     Mailcheck::fake()->withLinks(['https://example.com/offer' => ['short_url' => 'https://rw2.ro/Bc7dFgH', 'clicks' => 4]]);
     *
     * @param  array<string, array<string, mixed>|Throwable>  $answers
     */
    public function withLinks(array $answers): static
    {
        foreach ($answers as $url => $answer) {
            $this->linkAnswers[trim((string) $url)] = $answer;
        }

        return $this;
    }

    /**
     * A link on SHORT_URL, as the platform makes them: the same URL and reference give the same link
     * (`existing` true from the second time, and the later end date kept), `unique` a new one each time. The
     * code is worked out from the URL and the reference, so it is the same in every test run. A URL that isn't
     * http(s), has a user or password, is over 2,048 characters or points at the service (SHORT_URL, rw2.ro,
     * the WeAnswer workers), a reference over 100 characters and an end date that isn't in the future: 422,
     * with the platform's messages.
     */
    public function shorten(string $url, ?string $reference = null, DateTimeInterface|string|null $expiresAt = null, bool $unique = false): array
    {
        $item = self::linkBody($url, $reference, $expiresAt, $unique);
        $this->shortened[] = $request = self::linkRequest($item);

        $answer = $this->linkAnswers[$item['url']] ?? $this->linkAnswers['*'] ?? [];
        if ($answer instanceof Throwable) {
            throw $answer;
        }
        if (($errors = self::linkErrors($item)) !== []) {
            throw new MailcheckApiException(array_values($errors)[0][0], 422, $errors);
        }

        // With the app's links table on (mailchecker.links.store): answered from it when it can be, as with the real client.
        $store = app(LinkStore::class);
        if (($stored = $store->find($item)) !== null) {
            return $stored;
        }
        $link = $this->makeLink($request, $answer);
        $store->remember($link, $item);

        return $link;
    }

    public function shortenMany(array $items): array
    {
        $items = self::linkBodies($items);

        // As on the platform: nothing is made unless every item is valid.
        $errors = [];
        foreach ($items as $index => $item) {
            $this->shortened[] = self::linkRequest($item);
            foreach (self::linkErrors($item) as $field => $messages) {
                $errors["items.{$index}.{$field}"] = $messages;
            }
        }
        foreach ($items as $item) {
            if (($answer = $this->linkAnswers[$item['url']] ?? $this->linkAnswers['*'] ?? []) instanceof Throwable) {
                throw $answer;
            }
        }
        if ($errors !== []) {
            throw new MailcheckApiException(array_values($errors)[0][0], 422, $errors);
        }

        return $this->throughLinkStore($items, fn (array $asked) => array_map(
            fn (array $item) => $this->makeLink(self::linkRequest($item), (array) ($this->linkAnswers[$item['url']] ?? $this->linkAnswers['*'] ?? [])),
            $asked,
        ));
    }

    public function links(array $filters = []): array
    {
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $links = array_values(array_filter(
            array_map(fn (string|int $code) => $this->linkResource((string) $code), array_reverse(array_keys($this->links))),
            fn (array $link) => ($search === '' || str_contains(strtolower((string) $link['url']), $search))
                && (blank($filters['reference'] ?? null) || $link['reference'] === (string) $filters['reference'])
                && (blank($filters['state'] ?? null) || $link['state'] === $filters['state']),
        ));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, (int) ($filters['per_page'] ?? 100));

        $shown = array_slice($links, ($page - 1) * $perPage, $perPage);
        array_map(fn (array $link) => app(LinkStore::class)->remember($link), $shown);

        return ['data' => $shown, 'total' => count($links), 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * The link with `stats` for the period: no clicks, and a row per day (the oldest first), unless
     * withLinks() gave the link `stats` of its own.
     */
    public function link(string $code, int $days = 30): array
    {
        $code = trim($code);
        if (! isset($this->links[$code])) {
            throw new MailcheckApiException('The application has no link with this code.', 404);
        }
        if ($days < 1 || $days > 365) {
            throw new MailcheckApiException('The days field must be between 1 and 365.', 422, ['days' => ['The days field must be between 1 and 365.']]);
        }

        $today = now()->utc()->startOfDay();
        $rows = [];
        for ($ago = $days - 1; $ago >= 0; $ago--) {
            $rows[] = ['day' => $today->copy()->subDays($ago)->toDateString(), 'clicks' => 0, 'human_clicks' => 0, 'qr_clicks' => 0];
        }
        app(LinkStore::class)->remember($this->linkResource($code));

        return $this->linkResource($code) + ['stats' => array_merge([
            'period_days' => $days, 'clicks' => 0, 'human_clicks' => 0, 'qr_clicks' => 0, 'unique_visitors' => 0, 'days' => $rows,
            'countries' => [], 'referrers' => [], 'devices' => [], 'systems' => [], 'browsers' => [], 'bots' => [], 'sources' => [],
        ], (array) ($this->links[$code]['stats'] ?? []))];
    }

    public function updateLink(string $code, array $changes): array
    {
        $code = trim($code);
        if (! isset($this->links[$code])) {
            throw new MailcheckApiException('The application has no link with this code.', 404);
        }

        // As on the platform: a URL as for a new link, an end date in the future (or null), disabled true or false.
        $errors = array_key_exists('url', $changes) ? array_intersect_key(self::linkErrors(['url' => trim((string) $changes['url'])]), ['url' => true]) : [];
        $expires = self::linkDate($changes['expires_at'] ?? null);
        if ($expires !== null && ! (self::linkTime($expires)?->isFuture() ?? false)) {
            $errors['expires_at'] = ['The expires at field must be a date in the future.'];
        }
        $disabled = $changes['disabled'] ?? null;
        if (array_key_exists('disabled', $changes) && ! is_bool($disabled)) {
            $errors['disabled'] = ['The disabled field must be true or false.'];
        }
        if ($errors !== []) {
            throw new MailcheckApiException(array_values($errors)[0][0], 422, $errors);
        }

        if (array_key_exists('url', $changes)) {
            $this->links[$code]['url'] = trim((string) $changes['url']);
        }
        if (array_key_exists('expires_at', $changes)) {
            $this->links[$code]['expires_at'] = $expires === null ? null : self::linkTime($expires)?->toIso8601ZuluString();
        }
        if (array_key_exists('disabled', $changes)) {
            $this->links[$code]['state'] = $disabled ? 'disabled' : 'active';
        }
        app(LinkStore::class)->remember($this->linkResource($code));

        return $this->linkResource($code);
    }

    public function deleteLink(string $code): void
    {
        $code = trim($code);
        if (! isset($this->links[$code])) {
            throw new MailcheckApiException('The application has no link with this code.', 404);
        }
        unset($this->links[$code], $this->uniqueLinks[$code]);
        app(LinkStore::class)->forget($code);
    }

    /** Assert a URL was shortened ($times times), or that a request matches the callback (url, reference, the request). */
    public function assertShortened(string|Closure|null $url = null, int $times = 1): void
    {
        $matches = array_filter($this->shortened, fn (array $asked) => match (true) {
            $url === null => true,
            $url instanceof Closure => (bool) $url($asked['url'], $asked['reference'], $asked),
            default => $asked['url'] === trim($url),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of links asked for'.(is_string($url) ? " for {$url}" : '').'.');
    }

    public function assertNothingShortened(): void
    {
        Assert::assertSame([], $this->shortened, 'URLs were shortened unexpectedly.');
    }

    /**
     * @param  array<string, mixed>  $item  what linkBody() made
     * @return array{url: string, reference: string|null, expires_at: string|null, unique: bool}
     */
    private static function linkRequest(array $item): array
    {
        return [
            'url' => (string) $item['url'],
            'reference' => isset($item['reference']) ? (string) $item['reference'] : null,
            'expires_at' => isset($item['expires_at']) ? (string) $item['expires_at'] : null,
            'unique' => (bool) ($item['unique'] ?? false),
        ];
    }

    /**
     * What the platform refuses in a link, by field.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, list<string>>
     */
    private static function linkErrors(array $item): array
    {
        $url = (string) ($item['url'] ?? '');
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $errors = [];

        $problem = match (true) {
            $url === '' => 'The url field is required.',
            strlen($url) > 2048 => 'The url field must not be greater than 2048 characters.',
            preg_match('~^https?://~i', $url) !== 1 => 'The URL must start with http:// or https://.',
            ! is_array($parts) || $host === '' => 'The url field must be a valid URL.',
            isset($parts['user']) || isset($parts['pass']) => 'The URL must not hold a user name or password.',
            in_array($host, [parse_url(self::SHORT_URL, PHP_URL_HOST), 'rw2.ro', ...self::DEFAULT_HOSTS], true) => 'The URL points at this service.',
            default => null,
        };
        if ($problem !== null) {
            $errors['url'] = [$problem];
        }
        if (strlen((string) ($item['reference'] ?? '')) > 100) {
            $errors['reference'] = ['The reference field must not be greater than 100 characters.'];
        }
        if (isset($item['expires_at']) && ! (self::linkTime((string) $item['expires_at'])?->isFuture() ?? false)) {
            $errors['expires_at'] = ['The expires at field must be a date in the future.'];
        }

        return $errors;
    }

    private static function linkTime(string $date): ?Carbon
    {
        try {
            return Carbon::parse($date)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array{url: string, reference: string|null, expires_at: string|null, unique: bool}  $request
     * @param  array<string, mixed>  $answer  fields given to withLinks()
     * @return array<string, mixed> the link, plus "existing" => bool
     */
    private function makeLink(array $request, array $answer): array
    {
        $expires = $request['expires_at'] === null ? null : self::linkTime($request['expires_at']);

        foreach ($request['unique'] ? [] : $this->links as $code => $link) {
            if ($link['url'] === $request['url'] && $link['reference'] === $request['reference'] && ! isset($this->uniqueLinks[$code])) {
                $current = $link['expires_at'] === null ? null : self::linkTime((string) $link['expires_at']);
                if ($current !== null && ($expires === null || $expires->gt($current))) {
                    $this->links[$code]['expires_at'] = $expires?->toIso8601ZuluString();
                }

                return $this->linkResource((string) $code) + ['existing' => true];
            }
        }

        // 7 letters and digits from the URL and the reference; the next ones when the code is taken (unique links).
        $code = isset($answer['code']) ? (string) $answer['code'] : null;
        for ($n = 0; $code === null; $n++) {
            $candidate = substr(strtr(base64_encode(sha1("{$request['url']}\n{$request['reference']}\n{$n}", true)), '+/', 'xy'), 0, 7);
            $code = isset($this->links[$candidate]) ? null : $candidate;
        }

        $this->links[$code] = array_merge([
            'code' => $code,
            'short_url' => self::SHORT_URL.'/'.$code,
            'url' => $request['url'],
            'reference' => $request['reference'],
            'state' => 'active',
            'expires_at' => $expires?->toIso8601ZuluString(),
            'created_at' => now()->utc()->toIso8601ZuluString(),
            'clicks' => 0,
            'human_clicks' => 0,
            'qr_clicks' => 0,
            'last_clicked_at' => null,
            'qr' => ['svg' => self::SHORT_URL."/qr/{$code}.svg", 'png' => self::SHORT_URL."/qr/{$code}-300.png"],
        ], $answer);
        if ($request['unique']) {
            $this->uniqueLinks[$code] = true;
        }

        return $this->linkResource($code) + ['existing' => false];
    }

    /**
     * A link as the API shows it: without the fake's `stats`, and expired once its end date has passed.
     *
     * @return array<string, mixed>
     */
    private function linkResource(string $code): array
    {
        $link = array_diff_key($this->links[$code], ['stats' => true]);
        if ($link['state'] === 'active' && $link['expires_at'] !== null && (self::linkTime((string) $link['expires_at'])?->isPast() ?? false)) {
            $link['state'] = 'expired';
        }

        return $link;
    }

    // ------------------------------------------------------------------------------------------------------------
    // Verification: ID numbers, bank accounts and MRZ text are worked out with the same local rules as the package's
    // validation rules; licences, ID books and photos answer what with*() set; holidays what withHolidays() set
    // (weekends only otherwise).
    // ------------------------------------------------------------------------------------------------------------

    /** @var list<array{kind: string, input: string|null}> */
    public array $verifications = [];

    /** @var array<string, array<string, mixed>|Throwable> kind (licence, mrz, za_id_document) => answer for a photo, a barcode */
    protected array $documentAnswers = [];

    /** @var array<string, list<array{date: string, name: string, local_name: string, kind?: string, observed: bool, declared: bool}>> "ZA:2026" => holidays */
    protected array $holidayAnswers = [];

    /**
     * What drivingLicence(), mrz() (for a photo) and saIdDocument() (for a photo) answer: a full answer, or a
     * MailcheckApiException (e.g. new MailcheckApiException('…', 422) for a photo without a barcode).
     *
     * @param  array<string, array<string, mixed>|Throwable>  $answers  licence, mrz, za_id_document
     */
    public function withDocuments(array $answers): static
    {
        $this->documentAnswers = $answers + $this->documentAnswers;

        return $this;
    }

    /** @param  list<string|array{date: string, name?: string, kind?: string}>  $dates  kind: public (the default) or bridge */
    public function withHolidays(string $country, int $year, array $dates): static
    {
        $this->holidayAnswers[strtoupper($country).':'.$year] = array_map(fn ($d) => [
            'date' => is_array($d) ? $d['date'] : $d, 'name' => is_array($d) ? ($d['name'] ?? 'Holiday') : 'Holiday',
            'local_name' => is_array($d) ? ($d['name'] ?? 'Holiday') : 'Holiday', 'kind' => is_array($d) ? ($d['kind'] ?? 'public') : 'public',
            'observed' => false, 'declared' => is_array($d) && ($d['kind'] ?? 'public') === 'bridge',
        ], $dates);

        return $this;
    }

    public function idNumber(string $number, ?string $type = null, ?string $country = null): array
    {
        $this->verifications[] = ['kind' => 'id_number', 'input' => $number];
        $kind = $type !== null ? IdNumberTypes::find($type) : IdNumberTypes::personalFor($country ?? 'ZA');
        if ($kind === null) {
            throw new MailcheckApiException('Unknown type.', 422, [$type !== null ? 'type' : 'country' => ['Unknown type.']]);
        }
        $result = $kind->check($number);

        return ['number' => $result->number, 'valid' => $result->valid, 'reason' => $result->reason, 'type' => $kind->type(), 'type_label' => $kind->label(),
            'country' => $kind->country(), 'formatted' => $result->formatted, 'data' => $result->data];
    }

    public function bankAccount(array $account): array
    {
        $this->verifications[] = ['kind' => 'bank_account', 'input' => $account['iban'] ?? (($account['branch_code'] ?? '').' '.($account['account'] ?? ''))];
        if (isset($account['iban'])) {
            $check = Iban::check($account['iban']);

            return ['type' => 'iban', 'country' => $check['country'], 'valid' => $check['valid'], 'reason' => $check['reason'],
                'data' => $check['valid'] ? $check['data'] + ['bank' => null] : $check['data']];
        }
        if (! isset($account['branch_code'], $account['account'])) {
            throw new MailcheckApiException('Send an IBAN, or a South African branch_code and account.', 422, ['iban' => ['Send an IBAN, or a South African branch_code and account.']]);
        }
        $check = SouthAfricanAccount::check($account['branch_code'], $account['account']);

        return ['type' => 'za_account', 'country' => 'ZA', 'valid' => $check['valid'], 'reason' => $check['reason'], 'data' => $check['data']];
    }

    public function drivingLicence(?string $barcode = null, ?string $image = null, bool $card = false): array
    {
        $this->verifications[] = ['kind' => 'licence', 'input' => $image ?? $barcode];
        $answer = $this->documentAnswers['licence'] ?? self::licenceAnswer();
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return $answer + ['source' => $image !== null ? 'image' : 'barcode'] + ($card ? ['card_png' => base64_encode('fake-card')] : []);
    }

    public function mrz(?string $mrz = null, ?string $image = null, bool $card = false): array
    {
        $this->verifications[] = ['kind' => 'mrz', 'input' => $image ?? $mrz];
        if ($image !== null || isset($this->documentAnswers['mrz'])) {
            $answer = $this->documentAnswers['mrz'] ?? new MailcheckApiException('No machine-readable zone was found.', 422, reason: 'mrz_not_found');
            if ($answer instanceof Throwable) {
                throw $answer;
            }

            return $answer;
        }
        $lines = Mrz::find((string) $mrz) ?? [];
        $parsed = $lines !== [] ? Mrz::parse($lines) : ['format' => 'unknown', 'valid' => false, 'reason' => 'format', 'checks' => [], 'data' => []];
        $type = (string) ($parsed['data']['document_type'] ?? '');

        return ['format' => $parsed['format'], 'document' => match ($type[0] ?? '') {
            'P' => 'passport', 'I', 'A', 'C' => 'id_card', 'V' => 'visa', default => null
        },
            'valid' => $parsed['valid'], 'reason' => $parsed['reason'], 'checks' => $parsed['checks'], 'source' => 'text', 'mrz' => $lines,
            'data' => $parsed['data'], 'reference' => 'VR-FAKE'] + ($card ? ['card_png' => base64_encode('fake-card')] : []);
    }

    public function saIdDocument(?string $barcode = null, ?string $image = null): array
    {
        $this->verifications[] = ['kind' => 'za_id_document', 'input' => $image ?? $barcode];
        if ($image !== null || isset($this->documentAnswers['za_id_document'])) {
            $answer = $this->documentAnswers['za_id_document'] ?? new MailcheckApiException('No ID number barcode was found.', 422, reason: 'barcode_not_found');
            if ($answer instanceof Throwable) {
                throw $answer;
            }

            return $answer;
        }
        $id = (new SouthAfricanId)->check((string) $barcode);

        return ['document' => 'id_book', 'valid' => $id->valid, 'reason' => $id->reason, 'source' => 'barcode', 'barcode_format' => null,
            'id_number' => ['number' => $id->number, 'formatted' => $id->formatted, 'data' => $id->data], 'reference' => 'VR-FAKE'];
    }

    public function holidays(string $country, int $year): array
    {
        $this->verifications[] = ['kind' => 'calendar', 'input' => strtoupper($country)." {$year}"];

        return $this->holidayAnswers[strtoupper($country).':'.$year] ?? [];
    }

    /**
     * Assert a verification of this kind (id_number, bank_account, licence, mrz, za_id_document, calendar) was made
     * ($times times), with this input (the number, IBAN, MRZ text, file path…) or one the callback accepts.
     */
    public function assertVerified(string $kind, string|Closure|null $input = null, int $times = 1): void
    {
        $matches = array_filter($this->verifications, fn (array $v) => $v['kind'] === $kind && match (true) {
            $input === null => true,
            $input instanceof Closure => (bool) $input($v['input']),
            default => $v['input'] === $input,
        });

        Assert::assertCount($times, $matches, "Unexpected number of {$kind} verifications.");
    }

    public function assertNothingVerified(): void
    {
        Assert::assertSame([], array_filter($this->verifications, fn (array $v) => $v['kind'] !== 'calendar'), 'Something was verified unexpectedly.');
    }

    /**
     * What webshot(), webshotOfHtml(), webshotOfCurl() and webshotOfEmail() answer, by URL ('html' for HTML sent,
     * 'email' for an email, '*' for the rest; a curl by its URL): fields over the
     * default (a completed JPEG of the window), e.g. ['status' => 'failed', 'error' => ['code' => 'timeout',
     * 'message' => 'The page did not answer in time.']], or a Throwable to throw.
     *
     * @param  array<string, array<string, mixed>|Throwable>  $answers
     */
    public function withWebshots(array $answers): static
    {
        $this->webshotAnswers = $answers + $this->webshotAnswers;

        return $this;
    }

    public function webshot(string $url, array $options = [], int $timeout = 60): array
    {
        $url = trim($url);
        if (! preg_match('~^https?://[^/\s]+~i', $url)) {
            throw new MailcheckApiException('The URL must start with http:// or https://.', 422, ['url' => ['The URL must start with http:// or https://.']]);
        }
        $this->webshotsTaken[] = ['url' => $url, 'html' => null, 'curl' => null, 'email' => null, 'options' => $options];

        return $this->fakeWebshot($url, 'url', $options);
    }

    public function webshotOfHtml(string $html, array $options = [], int $timeout = 60): array
    {
        $this->webshotsTaken[] = ['url' => null, 'html' => $html, 'curl' => null, 'email' => null, 'options' => $options];

        return $this->fakeWebshot(null, 'html', $options);
    }

    /** The curl's URL is the first http:// or https:// address in it; nothing is sent anywhere. */
    public function webshotOfCurl(string $curl, array $options = [], int $timeout = 60): array
    {
        if (! preg_match('~https?://[^\s\'"]+~i', $curl, $m)) {
            throw new MailcheckApiException('The curl command has no URL.', 422, ['curl' => ['The curl command has no URL.']]);
        }
        $this->webshotsTaken[] = ['url' => $m[0], 'html' => null, 'curl' => $curl, 'email' => null, 'options' => $options];

        return $this->fakeWebshot($m[0], 'curl', $options);
    }

    public function webshotOfEmail(string $eml, array $options = [], int $timeout = 60): array
    {
        $this->webshotsTaken[] = ['url' => null, 'html' => null, 'curl' => null, 'email' => $eml, 'options' => $options];

        return $this->fakeWebshot(null, 'email', $options + ['width' => 800, 'full_page' => true]);
    }

    public function watchPage(string $url, array $options = []): array
    {
        $url = trim($url);
        if (! preg_match('~^https?://[^/\s]+~i', $url)) {
            throw new MailcheckApiException('The URL must start with http:// or https://.', 422, ['url' => ['The URL must start with http:// or https://.']]);
        }
        $this->pagesWatched[] = ['url' => $url, 'options' => $options];
        $id = strtoupper((string) Str::ulid());
        $now = Carbon::now('UTC')->toIso8601ZuluString();
        $webshotOptions = array_diff_key(array_filter($options, fn ($v) => $v !== null), array_flip(['name', 'interval_minutes', 'threshold']));

        return $this->watchStore[$id] = [
            'id' => $id, 'name' => $options['name'] ?? null, 'url' => $url,
            'options' => $webshotOptions + ['format' => 'jpeg', 'width' => 1280, 'height' => 800],
            'interval_minutes' => (int) ($options['interval_minutes'] ?? 1440), 'threshold' => (float) ($options['threshold'] ?? 1.0),
            'active' => true, 'paused_reason' => null, 'failures' => 0, 'changes' => 0, 'last_difference' => null, 'baseline' => null,
            'next_run_at' => $now, 'last_run_at' => null, 'last_changed_at' => null, 'created_at' => $now,
        ];
    }

    public function webshotWatches(): array
    {
        return array_values(array_reverse($this->watchStore));
    }

    public function getWebshotWatch(string $id): array
    {
        return ($this->watchStore[strtoupper(trim($id))] ?? throw new MailcheckApiException('The application has no watch with this id.', 404)) + ['history' => []];
    }

    public function updateWebshotWatch(string $id, array $changes): array
    {
        $id = strtoupper(trim($id));
        $watch = $this->watchStore[$id] ?? throw new MailcheckApiException('The application has no watch with this id.', 404);
        foreach (['name', 'url', 'interval_minutes', 'threshold', 'active'] as $field) {
            array_key_exists($field, $changes) && $watch[$field] = $changes[$field];
        }
        $watch['options'] = array_diff_key($changes, array_flip(['name', 'url', 'interval_minutes', 'threshold', 'active'])) + $watch['options'];
        $watch['paused_reason'] = null;

        return $this->watchStore[$id] = $watch;
    }

    public function deleteWebshotWatch(string $id): void
    {
        $id = strtoupper(trim($id));
        if (! isset($this->watchStore[$id])) {
            throw new MailcheckApiException('The application has no watch with this id.', 404);
        }
        unset($this->watchStore[$id]);
    }

    /** Assert a page was watched ($times times), or that a call matches the callback (url, options). */
    public function assertPageWatched(string|Closure|null $url = null, int $times = 1): void
    {
        $matches = array_filter($this->pagesWatched, fn (array $asked) => match (true) {
            $url === null => true,
            $url instanceof Closure => (bool) $url($asked['url'], $asked['options']),
            default => $asked['url'] === trim($url),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of watched pages'.(is_string($url) ? " of {$url}" : '').'.');
    }

    public function assertNoPagesWatched(): void
    {
        Assert::assertSame([], $this->pagesWatched, 'A page was watched unexpectedly.');
    }

    /** @var array<string, array<string, mixed>> scripted companies by CUI (withCompanies) */
    public array $companyAnswers = [];

    /** @var array<string, array<string, mixed>> scripted VAT numbers (withVatNumbers) */
    public array $vatAnswers = [];

    /** @param  array<string, array<string, mixed>>  $companies  CUI => the company's fields (name, …) */
    public function withCompanies(array $companies): static
    {
        foreach ($companies as $cui => $company) {
            $this->companyAnswers[(string) preg_replace('/^RO/i', '', (string) $cui)] = $company;
        }

        return $this;
    }

    /** @param  array<string, bool|array<string, mixed>>  $numbers  VAT number => valid, or the answer's fields */
    public function withVatNumbers(array $numbers): static
    {
        foreach ($numbers as $number => $answer) {
            $this->vatAnswers[strtoupper((string) $number)] = is_array($answer) ? $answer : ['valid' => $answer];
        }

        return $this;
    }

    public function company(string $cui, bool $financials = false, ?string $date = null): array
    {
        $this->verifications[] = ['kind' => 'company', 'input' => $cui];
        $number = (string) preg_replace('/^RO/i', '', (string) preg_replace('/[\s.]/', '', $cui));
        $company = $this->companyAnswers[$number] ?? null;

        return ['cui' => $number, 'valid' => ctype_digit($number) && strlen($number) <= 10, 'reason' => ctype_digit($number) ? ($company === null ? 'not_found' : null) : 'format',
            'found' => ctype_digit($number) ? $company !== null : null, 'company' => $company !== null ? ['cui' => $number] + $company : null,
            'financials' => $financials && $company !== null ? [] : null, 'stale' => false, 'fetched_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')];
    }

    public function companies(array $cuis, ?string $date = null): array
    {
        return array_map(fn (string $cui) => $this->company($cui, false, $date), $cuis);
    }

    public function vatNumber(string $vatNumber, ?string $requester = null): array
    {
        $this->verifications[] = ['kind' => 'vat', 'input' => $vatNumber];
        $vat = strtoupper((string) preg_replace('/[\s.\-]/', '', $vatNumber));
        $answer = $this->vatAnswers[$vat] ?? ['valid' => false];
        $valid = (bool) ($answer['valid'] ?? false);

        return ['vat_number' => $vat, 'country' => substr($vat, 0, 2), 'number' => substr($vat, 2), 'valid' => $valid, 'reason' => $valid ? null : 'not_registered',
            'name' => $answer['name'] ?? null, 'address' => $answer['address'] ?? null, 'consultation_number' => $requester !== null && $valid ? 'WAPIFAKE0000001' : null,
            'checked_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'stale' => false];
    }

    public function avatar(string $name, array $options = []): array
    {
        return $this->fakeImage('avatar', ['name' => $name] + $options);
    }

    public function badge(string $label, ?string $value = null, array $options = []): array
    {
        return $this->fakeImage('badge', array_filter(['label' => $label, 'value' => $value], fn ($v) => $v !== null) + $options);
    }

    public function qrCode(string|array $content, array $options = []): array
    {
        $body = (is_string($content) ? ['type' => 'url', 'url' => trim($content)] : $content) + $options;
        $image = $this->fakeImage('qr', $body);
        if (! empty($body['short_link'])) {
            $image['short_url'] = 'https://rw2.example.test/'.substr($image['hash'], 0, 7);
        }

        return $image;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function fakeImage(string $kind, array $body): array
    {
        $this->imagesDrawn[] = ['kind' => $kind, 'body' => $body];
        $hash = md5((string) json_encode(self::sortedKeys(['kind' => $kind] + $body)));
        $format = (string) ($body['format'] ?? 'png');
        $size = (int) ($body['size'] ?? ($kind === 'qr' ? 256 : 64));
        $height = $kind === 'badge' ? (int) ($body['height'] ?? 28) * (int) ($body['scale'] ?? 1) : $size;
        $before = array_filter(array_slice($this->imagesDrawn, 0, -1), fn (array $i) => md5((string) json_encode(self::sortedKeys(['kind' => $i['kind']] + $i['body']))) === $hash);
        $image = [
            'url' => 'https://icons.example.test/icons/'.substr($hash, 0, 2).'/'.$kind.'-'.$hash.'.'.($format === 'jpeg' ? 'jpg' : $format),
            'format' => $format,
            'width' => $kind === 'badge' ? $height * 3 : $size,
            'height' => $height,
            'bytes' => 1024,
            'hash' => $hash,
            'cached' => $before !== [],
        ];
        if ($kind === 'avatar') {
            $words = preg_split('/[\s._-]+/u', trim(explode('@', (string) ($body['name'] ?? ''))[0]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $image['initials'] = mb_strtoupper((string) ($body['initials'] ?? (count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr((string) end($words), 0, 1) : mb_substr($words[0] ?? '?', 0, 1))));
        }

        return $image;
    }

    public function domainReport(string $domain, bool $webshot = false, bool $async = false, int $timeout = 60): array
    {
        $domain = strtolower(trim((string) preg_replace('~^https?://([^/]+).*$~i', '$1', trim($domain))));
        if (! preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/', $domain)) {
            throw new MailcheckApiException('The domain needs a full name (like example.com).', 422, ['domain' => ['The domain needs a full name (like example.com).']]);
        }
        $id = strtolower((string) Str::ulid());
        $report = [
            'id' => $id, 'domain' => $domain, 'status' => $async ? 'pending' : 'completed',
            'findings' => $async ? [] : [['key' => 'mail.spf_ok', 'level' => 'ok', 'message' => 'SPF is set (-all).']],
            'dns' => $async ? null : ['addresses' => [['ip' => '93.184.216.34', 'version' => 4, 'country_code' => 'US', 'country' => 'United States', 'city' => null, 'isp' => null, 'asn' => null]], 'nameservers' => [], 'caa' => []],
            'mail' => null, 'web' => null, 'safety' => $async ? null : ['listed' => false, 'reason' => null, 'message' => null, 'google_asked' => false],
            'registration' => null, 'webshot' => null, 'error' => null, 'checked_at' => null,
            'created_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'completed_at' => $async ? null : now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];

        return $this->domainReportStore[$id] = $report;
    }

    public function getDomainReport(string $id): array
    {
        return $this->domainReportStore[strtolower(trim($id))] ?? throw new MailcheckApiException('The application has no domain report with this id.', 404);
    }

    public function domainReports(array $filters = []): array
    {
        $reports = array_values(array_filter(array_reverse(array_values($this->domainReportStore)), fn (array $r) => (blank($filters['domain'] ?? null) || $r['domain'] === strtolower((string) $filters['domain']))
            && (blank($filters['status'] ?? null) || $r['status'] === $filters['status'])));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, (int) ($filters['per_page'] ?? 20));

        return ['data' => array_slice($reports, ($page - 1) * $perPage, $perPage), 'total' => count($reports), 'page' => $page, 'per_page' => $perPage];
    }

    /** At least one avatar, badge or QR code ($kind: avatar, badge, qr) was drawn, matching $test when given. */
    public function assertImageDrawn(string $kind, ?callable $test = null): void
    {
        $matches = array_filter($this->imagesDrawn, fn (array $i) => $i['kind'] === $kind && ($test === null || $test($i['body'])));
        Assert::assertNotEmpty($matches, "No {$kind} was drawn".($test !== null ? ' that matches.' : '.'));
    }

    public function assertDomainReported(string $domain): void
    {
        Assert::assertContains(strtolower($domain), array_column($this->domainReportStore, 'domain'), "No report of {$domain} was asked for.");
    }

    public function getWebshot(string $id): array
    {
        return $this->webshotStore[strtoupper(trim($id))] ?? throw new MailcheckApiException('The application has no webshot with this id.', 404);
    }

    public function webshots(array $filters = []): array
    {
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $webshots = array_values(array_filter(array_reverse(array_values($this->webshotStore)), fn (array $w) => ($search === '' || str_contains(strtolower((string) $w['url']), $search))
            && (blank($filters['status'] ?? null) || $w['status'] === $filters['status'])));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, (int) ($filters['per_page'] ?? 100));

        return ['data' => array_slice($webshots, ($page - 1) * $perPage, $perPage), 'total' => count($webshots), 'page' => $page, 'per_page' => $perPage];
    }

    public function deleteWebshot(string $id): void
    {
        $id = strtoupper(trim($id));
        if (! isset($this->webshotStore[$id])) {
            throw new MailcheckApiException('The application has no webshot with this id.', 404);
        }
        unset($this->webshotStore[$id]);
    }

    /** Assert a page was taken ($times times), or that a request matches the callback (url, options, the request). */
    public function assertWebshotTaken(string|Closure|null $url = null, int $times = 1): void
    {
        $matches = array_filter($this->webshotsTaken, fn (array $asked) => match (true) {
            $url === null => true,
            $url instanceof Closure => (bool) $url($asked['url'], $asked['options'], $asked),
            default => $asked['url'] === trim($url),
        });

        Assert::assertCount($times, $matches, 'Unexpected number of webshots'.(is_string($url) ? " of {$url}" : '').'.');
    }

    public function assertNoWebshotsTaken(): void
    {
        Assert::assertSame([], $this->webshotsTaken, 'A webshot was taken unexpectedly.');
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function fakeWebshot(?string $url, string $source, array $options): array
    {
        $answer = $this->webshotAnswers[$url ?? ($source === 'email' ? 'email' : 'html')] ?? $this->webshotAnswers['*'] ?? [];
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        $id = strtoupper((string) Str::ulid());
        $format = (string) ($options['format'] ?? 'jpeg');
        $pdf = $format === 'pdf';
        $width = (int) ($options['width'] ?? 1280);
        $height = (int) ($options['height'] ?? 800);
        $scale = $pdf ? 1 : (int) ($options['scale'] ?? 1);
        $extension = $format === 'jpeg' ? 'jpg' : $format;
        $base = 'https://webshots.example/webshots/'.strtolower($id);
        $thumbnail = ! $pdf && isset($options['thumbnail_width']) ? (int) $options['thumbnail_width'] : null;
        $now = Carbon::now('UTC');

        $webshot = array_replace([
            'id' => $id, 'status' => 'completed', 'source' => $source, 'url' => $url, 'sent' => null, 'final_url' => $url, 'page_status' => $url !== null ? 200 : null,
            'title' => 'Fake page', 'partial' => false, 'format' => $format, 'image_url' => "{$base}.{$extension}",
            'width' => $pdf ? null : $width * $scale, 'height' => $pdf ? null : $height * $scale, 'bytes' => 1000, 'pages' => $pdf ? 1 : null,
            'thumbnail_url' => $thumbnail !== null ? "{$base}-thumb.{$extension}" : null, 'thumbnail_width' => $thumbnail,
            'thumbnail_height' => $thumbnail !== null ? (int) round($height * $thumbnail / $width) : null,
            'views' => $pdf ? [] : array_map(fn (array $view, int $i) => [
                'window_width' => (int) $view['width'], 'window_height' => (int) ($view['height'] ?? $height), 'color_scheme' => (string) ($view['color_scheme'] ?? 'light'),
                'image_url' => "{$base}-v".($i + 1).".{$extension}", 'width' => (int) $view['width'] * $scale, 'height' => (int) ($view['height'] ?? $height) * $scale, 'bytes' => 1000,
            ], array_values((array) ($options['views'] ?? [])), array_keys(array_values((array) ($options['views'] ?? [])))),
            'options' => $options + ['format' => $format, 'width' => $width, 'height' => $height],
            'watch' => null, 'difference' => null, 'diff_url' => null, 'error' => null,
            'created_at' => $now->toIso8601ZuluString(), 'taken_at' => $now->toIso8601ZuluString(), 'expires_at' => $now->copy()->addDays(90)->toIso8601ZuluString(),
        ], $answer);
        if ($webshot['status'] !== 'completed') {
            $webshot = array_replace($webshot, ['image_url' => null, 'thumbnail_url' => null, 'views' => [], 'taken_at' => null, 'expires_at' => null]);
        }
        $this->webshotStore[$id] = $webshot;

        return $webshot + ['reused' => false];
    }

    /**
     * A made-up licence card, as drivingLicence() answers by default.
     *
     * @return array<string, mixed>
     */
    public static function licenceAnswer(): array
    {
        return [
            'type' => 'za_card', 'valid' => true, 'reason' => null, 'checks' => [], 'trustworthy' => true, 'expired' => false,
            'data' => ['kind' => 'card', 'version' => 2, 'licence_number' => '0000000002FG', 'licence_country' => 'ZA', 'surname' => 'SAMPLE',
                'initials' => 'CDE', 'id_number' => '8012310000085', 'id_type' => '02', 'id_country' => 'ZA', 'birth_date' => '1980-12-31',
                'gender' => '02', 'sex' => 'female', 'valid_from' => '2023-01-15', 'valid_to' => '2028-01-14', 'issue_number' => '01',
                'vehicle_codes' => [['code' => 'B', 'vehicle_restriction' => '0', 'first_issue' => '2002-03-04']],
                'driver_restrictions' => '00', 'prdp_categories' => [], 'prdp_expiry' => null],
            'id_number' => ['valid' => true, 'reason' => null, 'data' => ['date_of_birth' => '1980-12-31', 'sex' => 'female', 'citizenship' => 'citizen']],
            'reference' => 'VR-FAKE', 'portrait' => null,
        ];
    }
}

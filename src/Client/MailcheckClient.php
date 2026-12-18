<?php

namespace MailcheckerTools\Client;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use MailcheckerTools\Storage\IconStore;
use MailcheckerTools\Storage\LinkStore;
use MailcheckerTools\Verification\WorkingDays;
use Throwable;

/**
 * Typed client for the Mail Checker API v2.
 *
 * Check arrays follow the API's check resource:
 *   id (ulid), email, reference, batch_id, mode (sync|async|batch), state (queued|waiting|completed),
 *   result (valid|invalid|unknown|null), reason, final, cached, mx_host, smtp_code, smtp_response,
 *   checked_at, requested_at, completed_at,
 *   catch_all (the domain accepts every address: the result is then unknown, reason accept_all; null when not known),
 *   role (info@, support@, …), free (a personal mailbox from a public provider or consumer ISP),
 *   disposable (a throwaway provider), did_you_mean (the address with a mistyped domain corrected, or null)
 *
 * GeoIP answers (geoip()) carry geoiplookup.io's fields as the platform returns them:
 *   ip, isp, org, hostname, latitude, longitude, postal_code, city, country_code, country_name,
 *   continent_code, continent_name, region, district, timezone_name, connection_type, asn_number,
 *   asn_org, asn, currency_code, currency_name, language_code, language_name, success, premium
 *
 * Phone checks (phone()) carry the platform's answer:
 *   number (as given), valid, reason (not_a_number, invalid_country_code, too_short, too_long, invalid_length,
 *   invalid; null when valid), e164, international, national, dial (the digits to dial from the default
 *   country), extension, country {iso, iso3, name, calling_code} (or null),
 *   type (mobile, fixed_line, fixed_line_or_mobile, toll_free, premium_rate, shared_cost, voip, personal_number,
 *   pager, uan, voicemail, unknown), location, time_zones (a list),
 *   network {original (who the number range was given to), current, serviced_by, ported, checked_at; the last
 *   four only for South African numbers, from the number portability database, and null when not known}.
 *   When not valid, only number, valid, reason and country (the country it was read as, or null) are set.
 *
 * Exchange rates (exchangeRate()): from, to, date (the UTC day of the rate), rate (how many `to`
 * one `from` buys), cached, stale, fetched_at.
 *
 * Short links (shorten(), shortenMany(), links(), link(), updateLink()) carry the platform's link:
 *   code (7 characters, case-sensitive), short_url (https://rw2.ro/<code>), url (where it goes), reference,
 *   state (active|expired|disabled), expires_at, created_at, clicks, human_clicks (without programs: link
 *   previews of chat apps, mail scanners, crawlers, prefetch), qr_clicks (the people among them who came through
 *   the QR code), last_clicked_at,
 *   qr {svg, png} (the URLs of a QR code of the link, served while it is active: an SVG, and a PNG 300 px wide,
 *   600 or 1200 by replacing the number in the URL; opening the URL in the code is counted as a QR scan)
 *
 * Webshots (webshot(), webshotOfHtml(), getWebshot(), webshots()): id, status (completed, failed, pending),
 *   source (url|html), url, final_url (after redirects), page_status, title, partial (taken before the page finished
 *   loading), format (jpeg, png, pdf), image_url (public, kept 90 days), width, height, bytes, pages (a PDF's),
 *   thumbnail_url, thumbnail_width, thumbnail_height, options, error {code, message} (when failed), created_at,
 *   taken_at, expires_at
 */
class MailcheckClient
{
    /** Addresses per batch call (the platform's limit). */
    public const BATCH_MAX = 100;

    /** Links per shortenMany() call (the platform's limit). */
    public const LINKS_BATCH_MAX = 100;

    /** Seconds a URL that couldn't be reached (or answered 502/503/504) is tried last. */
    public const DOWN_SECONDS = 60;

    /** The WeAnswer Mail Checker workers: used when MAILCHECKER_HOSTS is not set (or empty). */
    public const DEFAULT_HOSTS = ['ck1.weanswer.it', 'ck2.weanswer.it'];

    /** Where the API lives on every host. */
    public const API_PATH = '/api/v2';

    /** @var list<string> the API URLs, one per Mail Checker worker (https://<host>/api/v2) */
    protected array $baseUrls;

    /**
     * @param  string|list<string>|null  $hosts  the Mail Checker workers: one host, several separated by commas,
     *                                           or a list (see apiUrls()); a call that can't reach one, or gets a
     *                                           server error from it, goes to the next
     * @param  bool  $spread  with several hosts, start each call at a random one (false: always in the order given)
     */
    public function __construct(
        string|array|null $hosts,
        protected ?string $token,
        protected int $timeout = 10,
        protected int $retries = 2,
        protected int $geoipTimeout = 10,
        protected int $geoipCacheMinutes = 0,
        protected int $forexTimeout = 10,
        protected int $forexCacheMinutes = 0,
        protected bool $spread = true,
        protected int $connectTimeout = 1,
        protected int $iconCacheMinutes = 0,
    ) {
        $this->baseUrls = self::apiUrls($hosts);
    }

    /**
     * The API URL of each host: "ck1.weanswer.it" → https://ck1.weanswer.it/api/v2. A port is kept
     * ("ck1.weanswer.it:8443"), and so is a scheme other than https ("http://127.0.0.1:8001" for a local
     * Mail Checker); any path is ignored. Blank and repeated entries are dropped.
     *
     * @param  string|array<array-key, mixed>|null  $hosts
     * @return list<string>
     */
    public static function apiUrls(string|array|null $hosts): array
    {
        $urls = [];
        foreach (is_array($hosts) ? $hosts : explode(',', (string) $hosts) as $entry) {
            $entry = trim(is_string($entry) ? $entry : '');
            $parts = $entry === '' ? false : parse_url(str_contains($entry, '://') ? $entry : 'https://'.$entry);
            if (! is_array($parts) || ($parts['host'] ?? '') === '') {
                continue;
            }

            $port = isset($parts['port']) ? ':'.$parts['port'] : '';
            $urls[] = strtolower($parts['scheme'] ?? 'https').'://'.strtolower($parts['host']).$port.self::API_PATH;
        }

        return array_values(array_unique($urls));
    }

    /** @return list<string> the API URL of each configured host, in the order given */
    public function urls(): array
    {
        return $this->baseUrls;
    }

    /** The same client, talking to one host only (e.g. to test each Mail Checker worker). */
    public function forHost(string $host): static
    {
        $client = clone $this;
        $client->baseUrls = self::apiUrls($host);

        return $client;
    }

    /**
     * Check one address. Sync (default): the result comes back now (usually in a few seconds, at most
     * the client's timeout); when it is
     * "unknown" with final = false, a check.completed webhook follows. Async: returns at once
     * with state "queued"; the result arrives by webhook.
     *
     * Every call carries a reference (one is generated if you pass none): sending the same
     * reference again returns the original check (created = false) instead of checking again.
     *
     * @return array<string, mixed> check, plus "created" => bool
     */
    public function check(string $email, bool $async = false, ?string $reference = null, bool $force = false, ?int $maxAgeHours = null): array
    {
        $response = $this->request('post', 'checks', array_filter([
            'email' => $email,
            'async' => $async,
            'reference' => $reference ?? (string) Str::uuid(),
            'force' => $force ?: null,
            'max_age_hours' => $maxAgeHours,
        ], fn ($v) => $v !== null));

        return (array) $response->json('data') + ['created' => (bool) $response->json('created', true)];
    }

    /**
     * Check many addresses asynchronously: one check.completed webhook per address. Calls are
     * split into chunks of 100; results keep the input order (index = position in $items).
     *
     * @param  array<int, string|array{email: string, reference?: string|null}>  $items
     * @return list<array{index: int, created: bool|null, check: array<string, mixed>|null, errors: array<string, list<string>>|null, batch_id: string|null}>
     */
    public function checkBatch(array $items, bool $force = false): array
    {
        $items = array_values(array_map(fn ($item) => [
            'email' => is_array($item) ? (string) $item['email'] : (string) $item,
            'reference' => (is_array($item) ? ($item['reference'] ?? null) : null) ?? (string) Str::uuid(),
        ], $items));

        $results = [];
        foreach (array_chunk($items, self::BATCH_MAX) as $chunkNo => $chunk) {
            $response = $this->request('post', 'checks/batch', array_filter(['items' => $chunk, 'force' => $force ?: null], fn ($v) => $v !== null));
            $batchId = $response->json('batch_id');
            foreach ((array) $response->json('data') as $row) {
                $results[] = [
                    'index' => $chunkNo * self::BATCH_MAX + (int) $row['index'],
                    'created' => $row['created'] ?? null,
                    'check' => $row['check'] ?? null,
                    'errors' => $row['errors'] ?? null,
                    'batch_id' => is_string($batchId) ? $batchId : null,
                ];
            }
        }

        return $results;
    }

    /** @return array<string, mixed> */
    public function getCheck(string $id): array
    {
        return (array) $this->request('get', 'checks/'.rawurlencode($id))->json('data');
    }

    /**
     * @param  array{state?: string, result?: string, reference?: string, batch_id?: string, email?: string, from?: string, to?: string, per_page?: int, cursor?: string}  $filters
     * @return array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function checks(array $filters = []): array
    {
        return $this->paginated('checks', $filters);
    }

    /**
     * The webhook settings; `link_stats` is how often links.clicks events are sent (off, daily or hourly).
     *
     * @return array{url: string|null, secret: string, events: list<string>, link_stats: string}
     */
    public function webhook(): array
    {
        return $this->webhookSettings((array) $this->request('get', 'webhook')->json('data'));
    }

    /**
     * @param  string|null  $linkStats  click statistics of the short links as links.clicks events: "off", "daily"
     *                                  or "hourly"; null leaves the setting as it is
     * @return array{url: string|null, secret: string, events: list<string>, link_stats: string}
     */
    public function updateWebhook(?string $url, bool $rotateSecret = false, ?string $linkStats = null): array
    {
        $body = ['url' => $url, 'rotate_secret' => $rotateSecret] + ($linkStats === null ? [] : ['link_stats' => $linkStats]);

        return $this->webhookSettings((array) $this->request('put', 'webhook', $body)->json('data'));
    }

    /** @return array{ok: bool, status: int|null, error: string|null} */
    public function testWebhook(): array
    {
        $data = (array) $this->request('post', 'webhook/test')->json('data');

        return [
            'ok' => (bool) ($data['ok'] ?? false),
            'status' => isset($data['status']) ? (int) $data['status'] : null,
            'error' => isset($data['error']) ? (string) $data['error'] : null,
        ];
    }

    /**
     * Look up the location of an IPv4 or IPv6 address (token ability geoip:lookup). `data` is
     * geoiplookup.io's answer; `data.success` is false when there is no location (always for
     * private and reserved addresses). The platform caches answers for 30 days; `stale` is true
     * when geoiplookup.io was down and an older answer was served. Answers with a location are
     * also kept in your default cache for mailchecker.geoip.cache_minutes.
     *
     * @return array{data: array<string, mixed>, cached: bool, stale: bool, fetched_at: string|null}
     *
     * @throws MailcheckApiException 422 for an invalid address, 503 while geoiplookup.io is unavailable
     */
    public function geoip(string $ip): array
    {
        $ip = strtolower(trim($ip));
        $key = 'mailchecker-tools:geoip:'.$ip;
        if ($this->geoipCacheMinutes > 0 && is_array($cached = Cache::get($key))) {
            /** @var array{data: array<string, mixed>, cached: bool, stale: bool, fetched_at: string|null} $cached */
            return $cached;
        }

        // An address only has [0-9a-f:.]; anything else is encoded and refused by the platform (422).
        $path = 'geoip/'.(preg_match('/^[0-9a-f:.]+$/', $ip) === 1 ? $ip : rawurlencode($ip));
        $response = $this->request('get', $path, timeout: $this->geoipTimeout);
        $fetchedAt = $response->json('meta.fetched_at');

        $result = [
            'data' => (array) $response->json('data'),
            'cached' => (bool) $response->json('meta.cached', false),
            'stale' => (bool) $response->json('meta.stale', false),
            'fetched_at' => is_string($fetchedAt) ? $fetchedAt : null,
        ];

        if ($this->geoipCacheMinutes > 0 && ($result['data']['success'] ?? false) === true && ! $result['stale']) {
            Cache::put($key, $result, now()->addMinutes($this->geoipCacheMinutes));
        }

        return $result;
    }

    /**
     * Check a phone number (token ability phone:check): whether it is valid, its formats, country, type and
     * network. A number written without a country code is read as a number of $country, else of the
     * application's default country, else South Africa's; `default_country` says which was used. An invalid
     * number is an answer, not an error: `data.valid` is false and `data.reason` says why.
     *
     * South African numbers are also looked up in the number portability database: `data.network.current` is
     * the network serving the number now and `data.network.ported` whether it moved. `network_lookup` says where
     * that came from: cached (the platform reuses an answer for 90 days), fetched, stale (the database couldn't be
     * reached: an older answer), unavailable (it couldn't be reached and nothing was kept) or skipped (not a
     * valid South African number). Other numbers get only `data.network.original`, who the range was given to.
     *
     * @param  string|null  $country  ISO 3166 alpha-2 code of the country of a number without a country code, e.g. "ZA"
     * @return array{data: array<string, mixed>, default_country: string, network_lookup: string}
     *
     * @throws MailcheckApiException 422 for a missing number or an unknown country
     */
    public function phone(string $number, ?string $country = null): array
    {
        $country = blank($country) ? null : strtoupper(trim((string) $country));
        $response = $this->request('post', 'phone', array_filter([
            'number' => trim($number),
            'country' => $country,
        ], fn ($v) => $v !== null));

        return [
            'data' => (array) $response->json('data'),
            'default_country' => (string) $response->json('meta.default_country', $country ?? ''),
            'network_lookup' => (string) $response->json('meta.network_lookup', 'skipped'),
        ];
    }

    /**
     * How many $to one $from buys (token ability forex:read). Currencies: AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD, ZAR.
     * The platform fixes each day's rate once, at 08:00 UTC, and replaces it with the day's close
     * after midnight (the ECB's on business days); before 08:00 UTC "today" is the previous day. `date` is the UTC
     * day of the rate. `stale` is true when today's rates weren't available and an earlier day's were returned.
     * `source` says where the rate came from: ecb, fixer or bnr (null from a currency to itself). Answers that aren't
     * stale are also kept in your default cache for mailchecker.forex.cache_minutes.
     *
     * $source 'bnr': the National Bank of Romania's official rate instead, as published on that day or the newest
     * banking day before it (`date` says which). For a Romanian invoice, ask for the day before the invoice's date.
     *
     * @param  DateTimeInterface|string|null  $date  the day (Y-m-d); null for today
     * @param  string|null  $source  null for the default rates (ECB and Fixer), 'bnr' for BNR's
     * @return array{from: string, to: string, date: string, rate: float, cached: bool, stale: bool, fetched_at: string|null, source: string|null}
     *
     * @throws MailcheckApiException 422 for an unsupported currency, source or a bad date, 503 while rates are unavailable
     */
    public function exchangeRate(string $from, string $to, DateTimeInterface|string|null $date = null, ?string $source = null): array
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        $date = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : (blank($date) ? null : trim($date));
        $source = blank($source) ? null : strtolower(trim((string) $source));

        $key = "mailchecker-tools:forex:{$from}:{$to}:".($date ?? 'today').':'.($source ?? 'default');
        if ($this->forexCacheMinutes > 0 && is_array($cached = Cache::get($key))) {
            /** @var array{from: string, to: string, date: string, rate: float, cached: bool, stale: bool, fetched_at: string|null, source: string|null} $cached */
            return $cached;
        }

        $path = 'forex/'.rawurlencode($from).'/'.rawurlencode($to);
        $query = array_filter(['date' => $date, 'source' => $source], fn ($v) => $v !== null);
        $response = $this->request('get', $path, $query, timeout: $this->forexTimeout);
        $fetchedAt = $response->json('meta.fetched_at');
        $answeredSource = $response->json('meta.source');

        $result = [
            'from' => (string) $response->json('data.from', $from),
            'to' => (string) $response->json('data.to', $to),
            'date' => (string) $response->json('data.date', $date ?? ''),
            'rate' => (float) $response->json('data.rate'),
            'cached' => (bool) $response->json('meta.cached', false),
            'stale' => (bool) $response->json('meta.stale', false),
            'fetched_at' => is_string($fetchedAt) ? $fetchedAt : null,
            'source' => is_string($answeredSource) ? $answeredSource : null,
        ];

        if ($this->forexCacheMinutes > 0 && ! $result['stale'] && $result['rate'] > 0) {
            Cache::put($key, $result, now()->addMinutes($this->forexCacheMinutes));
        }

        return $result;
    }

    /**
     * $amount in $from, converted to $to at that day's rate (not rounded: round to your currency's
     * minor unit yourself).
     *
     * @param  DateTimeInterface|string|null  $date  the day (Y-m-d); null for today
     * @param  string|null  $source  see exchangeRate()
     *
     * @throws MailcheckApiException see exchangeRate()
     */
    public function convert(float|int $amount, string $from, string $to, DateTimeInterface|string|null $date = null, ?string $source = null): float
    {
        return $amount * $this->exchangeRate($from, $to, $date, $source)['rate'];
    }

    /**
     * A month's average rate (token ability forex:read): the mean of how many $to one $from bought on each weekday of
     * $month (with $source 'bnr': on each of BNR's banking days), in the direction asked. `days` counts the days
     * averaged; `complete` is false for the current month (the average so far). `source`: ecb, fixer, mixed (both
     * in one month) or bnr. Complete months are also kept in your default cache for mailchecker.forex.cache_minutes.
     *
     * @param  DateTimeInterface|string  $month  YYYY-MM (or any day of the month)
     * @param  string|null  $source  null for the default rates, 'bnr' for BNR's
     * @return array{from: string, to: string, month: string, rate: float, source: string|null, days: int, complete: bool}
     *
     * @throws MailcheckApiException 422 for an unsupported currency or source, a bad, future or empty month
     */
    public function monthlyRate(string $from, string $to, DateTimeInterface|string $month, ?string $source = null): array
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        $month = $month instanceof DateTimeInterface ? $month->format('Y-m') : substr(trim($month), 0, 7);
        $source = blank($source) ? null : strtolower(trim((string) $source));

        $key = "mailchecker-tools:forex-month:{$from}:{$to}:{$month}:".($source ?? 'default');
        if ($this->forexCacheMinutes > 0 && is_array($cached = Cache::get($key))) {
            /** @var array{from: string, to: string, month: string, rate: float, source: string|null, days: int, complete: bool} $cached */
            return $cached;
        }

        $path = 'forex/'.rawurlencode($from).'/'.rawurlencode($to);
        $response = $this->request('get', $path, array_filter(['month' => $month, 'source' => $source], fn ($v) => $v !== null), timeout: $this->forexTimeout);
        $answeredSource = $response->json('meta.source');

        $result = [
            'from' => (string) $response->json('data.from', $from),
            'to' => (string) $response->json('data.to', $to),
            'month' => (string) $response->json('data.month', $month),
            'rate' => (float) $response->json('data.rate'),
            'source' => is_string($answeredSource) ? $answeredSource : null,
            'days' => (int) $response->json('meta.days', 0),
            'complete' => (bool) $response->json('meta.complete', false),
        ];

        if ($this->forexCacheMinutes > 0 && $result['complete'] && $result['rate'] > 0) {
            Cache::put($key, $result, now()->addMinutes($this->forexCacheMinutes));
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{url: string|null, secret: string, events: list<string>, link_stats: string}
     */
    protected function webhookSettings(array $data): array
    {
        return [
            'url' => isset($data['url']) ? (string) $data['url'] : null,
            'secret' => (string) ($data['secret'] ?? ''),
            'events' => array_values(array_map('strval', (array) ($data['events'] ?? []))),
            'link_stats' => (string) ($data['link_stats'] ?? 'off'),
        ];
    }

    /**
     * The URL of an icon drawn with these parameters (token ability icons:render): a permanent, public png, svg,
     * jpeg or webp file. The same icon and parameters always give the same URL, so it can go in emails and be
     * cached for good; it is also kept in your default cache for mailchecker.icons.cache_minutes.
     *
     * Parameters, as the API takes them: format (png, svg, jpeg, webp), size (px), colors (one per colour slot,
     * e.g. ['#ffffff']), shape (none, circle, square, rounded), shape_color (or "transparent"), radius, padding,
     * border_width, border_color, border_gap (percentages of the size), background, trim, quality.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws MailcheckApiException 422 for an unknown icon or a bad parameter, 503 when no worker can draw icons
     */
    public function iconUrl(string $icon, array $options = []): string
    {
        return $this->icon($icon, $options)['url'];
    }

    /**
     * Like iconUrl(), with the file's details; `cached` is true when the platform had made it before.
     *
     * @param  array<string, mixed>  $options
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}
     *
     * @throws MailcheckApiException 422 for an unknown icon or a bad parameter, 503 when no worker can draw icons
     */
    public function icon(string $icon, array $options = []): array
    {
        $store = app(IconStore::class);

        // With the app's own icons table, an icon is asked for once and kept for good; the cache isn't used.
        return $store->enabled() ? $store->remember($icon, $options, fn () => $this->renderIcon($icon, $options, cache: false)) : $this->renderIcon($icon, $options);
    }

    /**
     * Ask the platform for an icon, or (unless $cache is false) the app's cache.
     *
     * @param  array<string, mixed>  $options
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}
     */
    protected function renderIcon(string $icon, array $options, bool $cache = true): array
    {
        $body = ['icon' => trim($icon)] + $options;
        $key = 'mailchecker-tools:icon:'.sha1((string) json_encode(self::sortedKeys($body)));
        $cache = $cache && $this->iconCacheMinutes > 0;
        if ($cache && is_array($cached = Cache::get($key))) {
            /** @var array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool} $cached */
            return $cached;
        }

        $response = $this->request('post', 'icons/render', $body);
        $bytes = $response->json('data.bytes');
        $result = [
            'url' => (string) $response->json('data.url'),
            'format' => (string) $response->json('data.format'),
            'width' => (int) $response->json('data.width'),
            'height' => (int) $response->json('data.height'),
            'bytes' => is_numeric($bytes) ? (int) $bytes : null,
            'hash' => (string) $response->json('data.hash'),
            'cached' => (bool) $response->json('meta.cached', false),
        ];

        if ($cache && $result['url'] !== '') {
            Cache::put($key, $result, now()->addMinutes($this->iconCacheMinutes));
        }

        return $result;
    }

    /**
     * The icons the application can draw (token ability icons:render): the shared library (about 7,500: the
     * WeAnswer set and the Material Design Icons) and its own uploads (`own`), its own first.
     *
     * @param  array{search?: string|null, collection?: string|null, kind?: string|null, brand?: bool|null, own?: bool|null, page?: int|null, per_page?: int|null}  $filters  null: no filter
     * @return array{data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function icons(array $filters = []): array
    {
        $query = array_map(fn ($v) => is_bool($v) ? (int) $v : $v, array_filter($filters, fn ($v) => $v !== null && $v !== ''));
        $response = $this->request('get', 'icons', $query);

        return [
            'data' => array_values((array) $response->json('data')),
            'total' => (int) $response->json('meta.total', 0),
            'page' => (int) $response->json('meta.page', 1),
            'per_page' => (int) $response->json('meta.per_page', 100),
        ];
    }

    /**
     * Upload an SVG as one of the application's own icons, or replace the one with this slug (token ability
     * icons:manage); URLs already made keep their drawing. Colours that can change are written #000000 (the
     * first), #000001 (the second), …; or pass mono => true. `warnings` lists what was left out (scripts,
     * images, text, …).
     *
     * @param  array{name?: string, tags?: string, mono?: bool, strip_background?: bool, kind?: string}  $options
     * @return array{data: array<string, mixed>, created: bool, warnings: list<string>}
     *
     * @throws MailcheckApiException 422 for a bad slug or an SVG that can't be used
     */
    public function uploadIcon(string $slug, string $svg, array $options = []): array
    {
        $response = $this->request('post', 'icons', ['slug' => $slug, 'svg' => $svg] + $options);
        app(IconStore::class)->forget($slug); // a new drawing has new URLs

        return [
            'data' => (array) $response->json('data'),
            'created' => (bool) $response->json('meta.created', false),
            'warnings' => array_values(array_map('strval', (array) $response->json('meta.warnings', []))),
        ];
    }

    /**
     * Delete one of the application's own icons (token ability icons:manage). URLs already made keep working.
     *
     * @throws MailcheckApiException 404 when the application has no icon with this slug
     */
    public function deleteIcon(string $slug): void
    {
        $this->request('delete', 'icons/'.rawurlencode($slug));
        app(IconStore::class)->forget($slug);
    }

    /**
     * A short URL for $url (token ability links:create), e.g. https://rw2.ro/Bc7dFgH: it redirects to $url and
     * counts each click. The same URL and reference always give the same link, so asking again is safe; with
     * the app's links table on (mailchecker.links.store) it is answered from there. `unique` makes a new link every time (one per recipient, say), also when
     * the call is retried on another worker after a timeout.
     *
     * @param  string|null  $reference  your own id for the link (at most 100 characters), e.g. "sms-42"
     * @param  DateTimeInterface|string|null  $expiresAt  when the link stops working (in the future; a string
     *                                                    without a time zone is read as UTC); null: never
     *
     * @throws MailcheckApiException 422 for a URL that can't be shortened, 503 when short links aren't set up
     */
    public function shortUrl(string $url, ?string $reference = null, DateTimeInterface|string|null $expiresAt = null, bool $unique = false): string
    {
        return (string) ($this->shorten($url, $reference, $expiresAt, $unique)['short_url'] ?? '');
    }

    /**
     * Like shortUrl(), with the whole link (see the class comment); `existing` is true when the application
     * already had a link for this URL and reference: that one is returned, and it now ends at the later of the
     * two dates (never, when this call gives none).
     *
     * @param  DateTimeInterface|string|null  $expiresAt  when the link stops working (in the future); null: never
     * @return array<string, mixed> the link, plus "existing" => bool
     *
     * @throws MailcheckApiException 422 for a URL that can't be shortened, 503 when short links aren't set up
     */
    public function shorten(string $url, ?string $reference = null, DateTimeInterface|string|null $expiresAt = null, bool $unique = false): array
    {
        $body = self::linkBody($url, $reference, $expiresAt, $unique);
        $store = app(LinkStore::class);
        if (($stored = $store->find($body)) !== null) {
            return $stored;
        }

        $response = $this->request('post', 'links', $body);
        $link = (array) $response->json('data');
        $store->remember($link, $body);

        return $link + ['existing' => (bool) $response->json('meta.existing', $response->status() === 200)];
    }

    /**
     * Shorten many URLs (token ability links:create): the links come back in the order given, each with
     * `existing`. An item is a URL, or an array with the arguments of shorten(). Calls are split into chunks
     * of 100, and a chunk makes nothing unless every item in it is valid (the 422's errors are keyed
     * "items.<position in $items>.url").
     *
     * @param  array<array-key, string|array{url: string, reference?: string|int|null, expires_at?: DateTimeInterface|string|null, unique?: bool}>  $items
     * @return list<array<string, mixed>>
     *
     * @throws MailcheckApiException 422 when an item can't be shortened, 503 when short links aren't set up
     */
    public function shortenMany(array $items): array
    {
        return $this->throughLinkStore(self::linkBodies($items), function (array $bodies, array $positions): array {
            $links = [];
            foreach (array_chunk($bodies, self::LINKS_BATCH_MAX) as $chunkNo => $chunk) {
                try {
                    $response = $this->request('post', 'links/batch', ['items' => $chunk]);
                } catch (MailcheckApiException $e) {
                    throw self::itemErrorsFrom($e, array_slice($positions, $chunkNo * self::LINKS_BATCH_MAX));
                }
                foreach ((array) $response->json('data') as $link) {
                    $links[] = (array) $link;
                }
            }

            return $links;
        });
    }

    /**
     * The links for many requests, in their order: those the app's links table answers, and the rest from
     * $make, which is given what is left to ask and each one's position in the whole list.
     *
     * @param  list<array<string, mixed>>  $bodies  as linkBodies() makes them
     * @param  callable(list<array<string, mixed>>, list<int>): list<array<string, mixed>>  $make
     * @return list<array<string, mixed>>
     */
    protected function throughLinkStore(array $bodies, callable $make): array
    {
        $store = app(LinkStore::class);
        $links = [];
        foreach ($bodies as $position => $body) {
            if (($stored = $store->find($body)) !== null) {
                $links[$position] = $stored;
            }
        }

        $asked = array_diff_key($bodies, $links);
        if ($asked !== []) {
            $positions = array_keys($asked);
            foreach ($make(array_values($asked), $positions) as $n => $link) {
                $store->remember($link, $bodies[$positions[$n]] ?? null);
                $links[$positions[$n] ?? count($bodies) + $n] = $link;
            }
        }
        ksort($links);

        return array_values($links);
    }

    /**
     * The application's links, newest first (token ability links:read).
     *
     * @param  array{reference?: string|null, search?: string|null, state?: string|null, page?: int|null, per_page?: int|null}  $filters  reference: exactly this one; search: text in the destination; state: active, expired or disabled; null: no filter
     * @return array{data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function links(array $filters = []): array
    {
        $response = $this->request('get', 'links', array_filter($filters, fn ($v) => $v !== null && $v !== ''));
        $store = app(LinkStore::class);
        foreach ((array) $response->json('data') as $link) {
            $store->remember((array) $link);
        }

        return [
            'data' => array_values((array) $response->json('data')),
            'total' => (int) $response->json('meta.total', 0),
            'page' => (int) $response->json('meta.page', 1),
            'per_page' => (int) $response->json('meta.per_page', 100),
        ];
    }

    /**
     * One link with its clicks over the last $days days (1 to 365; token ability links:read), in `stats`:
     * period_days, clicks, human_clicks, qr_clicks, unique_visitors, days (one row per day: day, clicks, human_clicks, qr_clicks),
     * countries (country, name, clicks, human_clicks), and referrers, devices, systems, browsers, bots and
     * sources (name, clicks; a source is "Link" or "QR code").
     *
     * @return array<string, mixed>
     *
     * @throws MailcheckApiException 404 when the application has no link with this code
     */
    public function link(string $code, int $days = 30): array
    {
        $link = (array) $this->request('get', 'links/'.rawurlencode(trim($code)), ['days' => $days])->json('data');
        app(LinkStore::class)->remember($link);

        return $link;
    }

    /**
     * Change a link (token ability links:manage): where it goes (`url`, as for a new link), when it ends
     * (`expires_at`: a date in the future; null: never) or whether it works (`disabled`). Only the keys given
     * are changed.
     *
     * @param  array{url?: string, expires_at?: DateTimeInterface|string|null, disabled?: bool}  $changes
     * @return array<string, mixed> the link
     *
     * @throws MailcheckApiException 404 when the application has no link with this code, 422 for a bad value
     */
    public function updateLink(string $code, array $changes): array
    {
        if (array_key_exists('expires_at', $changes)) {
            $changes['expires_at'] = self::linkDate($changes['expires_at']);
        }

        $link = (array) $this->request('patch', 'links/'.rawurlencode(trim($code)), $changes)->json('data');
        app(LinkStore::class)->remember($link);

        return $link;
    }

    /**
     * Delete a link (token ability links:manage): its short URL stops working for good.
     *
     * @throws MailcheckApiException 404 when the application has no link with this code
     */
    public function deleteLink(string $code): void
    {
        $this->request('delete', 'links/'.rawurlencode(trim($code)));
        app(LinkStore::class)->forget($code);
    }

    /**
     * What POST links takes for one link: optional fields are left out when not given.
     *
     * @return array<string, mixed>
     */
    protected static function linkBody(string $url, ?string $reference = null, DateTimeInterface|string|null $expiresAt = null, bool $unique = false): array
    {
        return array_filter([
            'url' => trim($url),
            'reference' => blank($reference) ? null : $reference,
            'expires_at' => self::linkDate($expiresAt),
            'unique' => $unique ?: null,
        ], fn ($v) => $v !== null);
    }

    /**
     * The items of shortenMany(), each as POST links/batch takes it.
     *
     * @param  array<array-key, string|array{url: string, reference?: string|int|null, expires_at?: DateTimeInterface|string|null, unique?: bool}>  $items
     * @return list<array<string, mixed>>
     */
    protected static function linkBodies(array $items): array
    {
        return array_values(array_map(fn ($item) => is_array($item)
            ? self::linkBody((string) $item['url'], isset($item['reference']) ? (string) $item['reference'] : null, $item['expires_at'] ?? null, (bool) ($item['unique'] ?? false))
            : self::linkBody((string) $item), $items));
    }

    /** A date as the API takes it: an object in UTC ("2027-01-31T20:00:00Z"), a string as written. */
    protected static function linkDate(DateTimeInterface|string|null $date): ?string
    {
        if ($date instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }

        return blank($date) ? null : trim((string) $date);
    }

    /**
     * The same error, with "items.N" counted in the list the caller gave instead of in the chunk that was sent.
     *
     * @param  list<int>  $positions  where each item of the chunk is in the caller's list
     */
    protected static function itemErrorsFrom(MailcheckApiException $e, array $positions): MailcheckApiException
    {
        $shift = fn (string $text): string => (string) preg_replace_callback('/\bitems\.(\d+)\b/', fn (array $m) => 'items.'.($positions[(int) $m[1]] ?? (int) $m[1]), $text);

        $errors = [];
        foreach ($e->errors as $field => $messages) {
            $errors[$shift((string) $field)] = array_map($shift, $messages);
        }

        return new MailcheckApiException($shift($e->getMessage()), $e->status, $errors, $e);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    protected static function sortedKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => is_array($v) ? self::sortedKeys($v) : $v, $value);
    }

    /**
     * Seconds for a call that sends a photo or scan: the Mail Checker reads it (a few seconds, more for a PDF).
     */
    public const UPLOAD_TIMEOUT = 45;

    /**
     * An ID number: valid or not (and why), and what its digits say (POST /api/v2/id-numbers, token ability
     * verify:check). Types: za_id, za_tax, ro_cnp, ro_cui, bg_egn; without one, the number for people of $country
     * (else the application's default country). The rule MailcheckerTools\Rules\IdNumber checks the same without
     * a call.
     *
     * @return array{number: string, valid: bool, reason: string|null, type: string, type_label: string, country: string, formatted: string|null, data: array<string, mixed>}
     */
    public function idNumber(string $number, ?string $type = null, ?string $country = null): array
    {
        return (array) $this->request('post', 'id-numbers', array_filter(['number' => $number, 'type' => $type, 'country' => $country], fn ($v) => $v !== null))->json('data');
    }

    /**
     * A bank account: an IBAN (['iban' => …]) or a South African one (['branch_code' => …, 'account' => …])
     * (POST /api/v2/bank-accounts). Romanian banks' names and BICs come with it.
     *
     * @param  array{iban?: string, branch_code?: string, account?: string, country?: string}  $account
     * @return array{type: string, country: string|null, valid: bool, reason: string|null, data: array<string, mixed>}
     */
    public function bankAccount(array $account): array
    {
        return (array) $this->request('post', 'bank-accounts', $account)->json('data');
    }

    /**
     * @return array{type: string, country: string|null, valid: bool, reason: string|null, data: array<string, mixed>}
     */
    public function iban(string $iban): array
    {
        return $this->bankAccount(['iban' => $iban]);
    }

    /**
     * A South African driving licence from its PDF417 barcode's raw bytes (base64), or a photo or scan of it (a file
     * path: JPEG, PNG, WebP or PDF) (POST /api/v2/driving-licences). $card adds card_png: the decoded data laid out
     * like the card.
     *
     * @return array<string, mixed>
     */
    public function drivingLicence(?string $barcode = null, ?string $image = null, bool $card = false): array
    {
        return $this->document('driving-licences', ['barcode' => $barcode, 'card' => $card], $image);
    }

    /**
     * A passport or ID card from its machine-readable zone (the lines, as text) or a photo or scan (a file path)
     * (POST /api/v2/mrz). The rule MailcheckerTools\Rules\Mrz checks text without a call.
     *
     * @return array<string, mixed>
     */
    public function mrz(?string $mrz = null, ?string $image = null, bool $card = false): array
    {
        return $this->document('mrz', ['mrz' => $mrz, 'card' => $card], $image);
    }

    /**
     * A South African ID book's barcode (the ID number), from a photo or scan (a file path) or the barcode's text
     * (POST /api/v2/za-id-documents).
     *
     * @return array<string, mixed>
     */
    public function saIdDocument(?string $barcode = null, ?string $image = null): array
    {
        return $this->document('za-id-documents', ['barcode' => $barcode], $image);
    }

    /**
     * A country's public holidays in a year (ZA from 1995, RO from 2005): asked once and cached
     * (mailchecker.holidays_cache_days), so the working-day methods below answer without a call.
     *
     * @return list<array{date: string, name: string, local_name: string, kind?: string, observed: bool, declared: bool}>
     */
    public function holidays(string $country, int $year): array
    {
        $country = strtoupper($country);
        $fetch = fn () => array_values((array) $this->request('get', "holidays/{$country}/{$year}")->json('data.holidays'));
        $days = (int) config('mailchecker.verification.holidays_cache_days', 30);

        try {
            return $days > 0 ? Cache::remember("mailchecker-tools:holidays:{$country}:{$year}", now()->addDays($days), $fetch) : $fetch();
        } catch (MailcheckApiException $e) {
            throw $e;
        } catch (Throwable) {
            return $fetch();   // a cache that doesn't work: ask every time
        }
    }

    public function isWorkingDay(string $country, DateTimeInterface|string $date): bool
    {
        return $this->workingDays()->isWorkingDay($country, $date);
    }

    /** The $days-th working day after $date (negative: before it; 0: $date if it works, else the next), Y-m-d. */
    public function addWorkingDays(string $country, DateTimeInterface|string $date, int $days): string
    {
        return $this->workingDays()->add($country, $date, $days);
    }

    public function nextWorkingDay(string $country, DateTimeInterface|string $date): string
    {
        return $this->workingDays()->add($country, $date, 1);
    }

    /** Working days from $from to $to, both included (negative when $to is earlier). */
    public function workingDaysBetween(string $country, DateTimeInterface|string $from, DateTimeInterface|string $to): int
    {
        return $this->workingDays()->between($country, $from, $to);
    }

    protected function workingDays(): WorkingDays
    {
        return new WorkingDays(fn (string $country, int $year) => $this->holidays($country, $year));
    }

    /** Milliseconds between two looks at a webshot still being taken (webshot(), webshotOfHtml()). */
    public static int $webshotPollMilliseconds = 2000;

    /**
     * An image (jpeg by default, or png) or a pdf of a web page (POST /api/v2/webshots, token ability
     * webshots:take). Options, as the API takes them: format, width and height (the browser window, 1280 × 800 by
     * default), full_page (the whole page instead of the window), scale (2: twice as sharp), quality (JPEG),
     * delay (milliseconds after the page loaded), wait_until (load, or networkidle), thumbnail_width (a smaller
     * image of the top of the page), paper and landscape (PDF), max_age (seconds an earlier webshot of the same page
     * and options is reused, 3600 by default; 0: always a new one); selector (one element only), hide (CSS
     * selectors to hide), hide_banners (cookie banners and chat widgets), color_scheme (light, dark), views (up to 3
     * more pictures of the page: [['width' => 375], ['width' => 375, 'color_scheme' => 'dark']]); headers and
     * cookies (sent to the page's own origin and host only, never kept: a page behind a login; never reused).
     *
     * Waits until it is done: the platform answers within 20 seconds, then the webshot is asked for again every two
     * seconds, up to $timeout seconds in all (after which it comes back pending: getWebshot() later, or the
     * webshot.completed webhook event). A page that couldn't be opened is an answer, not an exception: status
     * failed, error {code, message} (codes: blocked, dns, timeout, navigation, too_large, crashed).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed> the webshot: id, status (completed, failed, pending), source, url, final_url,
     *                              page_status, title, partial, format, image_url, width, height, bytes, pages,
     *                              thumbnail_url, thumbnail_width, thumbnail_height, views, options, sent (the
     *                              names of the cookies and headers sent), watch, difference, diff_url, error,
     *                              created_at, taken_at, expires_at, and reused (an earlier one, by max_age)
     */
    public function webshot(string $url, array $options = [], int $timeout = 60): array
    {
        return $this->takeWebshot(['url' => trim($url)] + $options, $timeout);
    }

    /**
     * Like webshot(), of HTML you send instead of a page's URL: an invoice as a PDF, an email as an image. It has no
     * address of its own, so images and styles need full URLs (or a <base href>).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function webshotOfHtml(string $html, array $options = [], int $timeout = 60): array
    {
        return $this->takeWebshot(['html' => $html] + $options, $timeout);
    }

    /**
     * The URL of a page's webshot (webshot() with these options): a public file under a name nobody can guess,
     * kept 90 days.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws MailcheckApiException 422 when the page couldn't be taken (the message says why), 504 when it wasn't
     *                               done within $timeout seconds
     */
    public function webshotUrl(string $url, array $options = [], int $timeout = 60): string
    {
        $webshot = $this->webshot($url, $options, $timeout);
        if (($webshot['status'] ?? null) === 'completed' && is_string($webshot['image_url'] ?? null)) {
            return $webshot['image_url'];
        }
        if (($webshot['status'] ?? null) === 'failed') {
            $message = (string) ($webshot['error']['message'] ?? 'The webshot could not be taken.');

            throw new MailcheckApiException($message, 422, ['url' => [$message]]);
        }

        throw new MailcheckApiException('The webshot was not done in time: ask for it later with getWebshot(\''.($webshot['id'] ?? '').'\').', 504);
    }

    /**
     * A webshot by its id (GET /api/v2/webshots/{id}), e.g. one that came back pending.
     *
     * @return array<string, mixed>
     */
    public function getWebshot(string $id): array
    {
        return (array) $this->request('get', 'webshots/'.rawurlencode(trim($id)))->json('data');
    }

    /**
     * The application's webshots, newest first (GET /api/v2/webshots). Filters: status (pending, completed, failed),
     * search (text in the page's URL), page, per_page (100 by default).
     *
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function webshots(array $filters = []): array
    {
        $response = $this->request('get', 'webshots', array_filter($filters, fn ($v) => $v !== null && $v !== ''));

        return [
            'data' => array_values((array) $response->json('data')),
            'total' => (int) $response->json('meta.total', 0),
            'page' => (int) $response->json('meta.page', 1),
            'per_page' => (int) $response->json('meta.per_page', 100),
        ];
    }

    /** Delete a webshot and its files (DELETE /api/v2/webshots/{id}): their URLs stop working. */
    public function deleteWebshot(string $id): void
    {
        $this->request('delete', 'webshots/'.rawurlencode(trim($id)));
    }

    /**
     * Like webshot(), of a page behind a login: $curl is the page's request as the browser's developer tools copy it
     * (Network, right-click the request, Copy, Copy as cURL (bash)). Its cookies go to the page's host only and its
     * headers to the page's own origin only, for this webshot; the Mail Checker keeps their names, never their values.
     * Only GET requests; never reused. The picture is public to anyone with its URL, like every webshot.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function webshotOfCurl(string $curl, array $options = [], int $timeout = 60): array
    {
        return $this->takeWebshot(['curl' => $curl] + $options, $timeout);
    }

    /**
     * Like webshot(), of an email: $eml is the raw message (.eml), shown as a mail client shows it, without scripts;
     * 800 pixels wide and in full unless asked otherwise. More options: email_headers (From, To, Subject and Date above
     * it), remote_content (false: nothing loaded from the internet, so no tracking pixel fires). Use views for the same
     * email on a phone or in dark mode.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function webshotOfEmail(string $eml, array $options = [], int $timeout = 60): array
    {
        return $this->takeWebshot(['email' => $eml] + $options, $timeout);
    }

    /**
     * Watch a page (POST /api/v2/webshot-watches): taken again every interval_minutes (60 to 10080; 1440, daily, by
     * default) and compared with the last picture kept. A change of threshold percent of the picture or more (1 by
     * default) is kept and sent as the webshot.changed webhook event (MailcheckerTools\Events\WebshotChanged).
     * Options: name, interval_minutes, threshold, and the webshot options of an image (format jpeg or png, width,
     * height, full_page, scale, quality, delay, wait_until, selector, hide, hide_banners, color_scheme). At most 20 per
     * application.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed> the watch: id, name, url, options, interval_minutes, threshold, active,
     *                              paused_reason, failures, changes, last_difference, baseline, next_run_at,
     *                              last_run_at, last_changed_at, created_at
     */
    public function watchPage(string $url, array $options = []): array
    {
        return (array) $this->request('post', 'webshot-watches', ['url' => trim($url)] + array_filter($options, fn ($v) => $v !== null))->json('data');
    }

    /**
     * The application's watched pages, newest first (GET /api/v2/webshot-watches).
     *
     * @return list<array<string, mixed>>
     */
    public function webshotWatches(): array
    {
        return array_values((array) $this->request('get', 'webshot-watches')->json('data'));
    }

    /**
     * A watched page (GET /api/v2/webshot-watches/{id}), with history: the pictures kept because it changed, newest
     * first (each with difference and diff_url).
     *
     * @return array<string, mixed>
     */
    public function getWebshotWatch(string $id): array
    {
        return (array) $this->request('get', 'webshot-watches/'.rawurlencode(trim($id)))->json('data');
    }

    /**
     * Change a watched page (PATCH /api/v2/webshot-watches/{id}): any option of watchPage(), url, and active (false
     * pauses it, true resumes it). A new url or new options start again from a new picture.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function updateWebshotWatch(string $id, array $changes): array
    {
        return (array) $this->request('patch', 'webshot-watches/'.rawurlencode(trim($id)), $changes)->json('data');
    }

    /** Stop watching a page (DELETE /api/v2/webshot-watches/{id}); its pictures stay until they expire. */
    public function deleteWebshotWatch(string $id): void
    {
        $this->request('delete', 'webshot-watches/'.rawurlencode(trim($id)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function takeWebshot(array $data, int $timeout): array
    {
        $wait = max(0, min(20, $timeout));
        $response = $this->request('post', 'webshots', array_filter($data, fn ($v) => $v !== null) + ['wait' => $wait], $wait + 15);
        $reused = (bool) $response->json('meta.reused', false);
        $webshot = (array) $response->json('data');

        $until = microtime(true) + max(0, $timeout - $wait);
        while (($webshot['status'] ?? null) === 'pending' && isset($webshot['id']) && microtime(true) < $until) {
            usleep(max(1, static::$webshotPollMilliseconds) * 1000);
            $webshot = $this->getWebshot((string) $webshot['id']);
        }

        return $webshot + ['reused' => $reused];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function document(string $path, array $fields, ?string $image): array
    {
        $fields = array_filter($fields, fn ($v) => $v !== null);
        if ($image !== null) {
            if (! is_file($image) || ! is_readable($image)) {
                throw new MailcheckApiException("Cannot read {$image}.", 422, ['image' => ["Cannot read {$image}."]]);
            }
            unset($fields['barcode'], $fields['mrz']);

            return (array) $this->request('post', $path, $fields, self::UPLOAD_TIMEOUT, $image)->json('data');
        }

        return (array) $this->request('post', $path, $fields)->json('data');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    protected function paginated(string $path, array $filters): array
    {
        $response = $this->request('get', $path, $filters);
        $cursor = $response->json('meta.next_cursor');

        return [
            'data' => array_values((array) $response->json('data')),
            'next_cursor' => is_string($cursor) ? $cursor : null,
        ];
    }

    /**
     * An initials avatar's URL (POST /api/v2/avatars, token ability icons:render): the letters of $name (the first
     * letters of its first and last words; an email address counts by its local part) on a circle in a colour picked
     * from the name, drawn by the Mail Checker (nothing is sent anywhere else). Options: initials (1 to 3 letters
     * instead of the name's), size, format (png, svg, jpeg, webp), shape (circle, square, rounded, squircle, hexagon),
     * radius, background, background_2 and gradient_angle (a fade), shadow (soft), color, weight (semibold, medium).
     * The same parameters give the same permanent URL; answers are cached like icons.
     *
     * @param  array<string, mixed>  $options
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool, initials?: string}
     */
    public function avatar(string $name, array $options = []): array
    {
        return $this->drawImage('avatars', ['name' => $name] + $options);
    }

    /**
     * A text badge's URL (POST /api/v2/badges): $label, and optionally $value beside it in its own colour. Options:
     * icon (a library glyph before the label), height (28 px), scale (1 to 4: more pixels for high-density screens),
     * shape (rounded, square, pill), label_color, value_color, label_text_color, value_text_color, weight, format.
     *
     * @param  array<string, mixed>  $options
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}
     */
    public function badge(string $label, ?string $value = null, array $options = []): array
    {
        return $this->drawImage('badges', array_filter(['label' => $label, 'value' => $value], fn ($v) => $v !== null) + $options);
    }

    /**
     * A QR code's URL (POST /api/v2/qr-codes). $content is a URL, or the fields of another type:
     * ['type' => 'wifi', 'ssid' => …, 'password' => …], ['type' => 'vcard', 'name' => …, 'phone' => …], text, email,
     * phone, sms, geo. Options: size (256), format, dark and light (at least 3:1 apart; light may be transparent),
     * margin, error_correction (L, M, Q, H), logo (a library icon in the middle), short_link (a URL only: the code holds
     * an rw2.ro link to it, whose scans are counted; needs links:create; `short_url` in the answer).
     *
     * @param  string|array<string, mixed>  $content
     * @param  array<string, mixed>  $options
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool, short_url?: string}
     */
    public function qrCode(string|array $content, array $options = []): array
    {
        $body = (is_string($content) ? ['type' => 'url', 'url' => trim($content)] : $content) + $options;

        return $this->drawImage('qr-codes', $body, cache: empty($body['short_link']));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    protected function drawImage(string $path, array $body, bool $cache = true): array
    {
        $key = 'mailchecker-tools:'.$path.':'.sha1((string) json_encode(self::sortedKeys($body)));
        $cache = $cache && $this->iconCacheMinutes > 0;
        if ($cache && is_array($cached = Cache::get($key))) {
            return $cached;
        }

        $response = $this->request('post', $path, $body);
        $data = (array) $response->json('data');
        $result = [
            'url' => (string) ($data['url'] ?? ''),
            'format' => (string) ($data['format'] ?? ''),
            'width' => (int) ($data['width'] ?? 0),
            'height' => (int) ($data['height'] ?? 0),
            'bytes' => is_numeric($data['bytes'] ?? null) ? (int) $data['bytes'] : null,
            'hash' => (string) ($data['hash'] ?? ''),
            'cached' => (bool) $response->json('meta.cached', false),
        ] + array_intersect_key($data, array_flip(['initials', 'short_url']));

        if ($cache && $result['url'] !== '') {
            Cache::put($key, $result, now()->addMinutes($this->iconCacheMinutes));
        }

        return $result;
    }

    /**
     * A Romanian company from ANAF's public register (GET /api/v2/companies/ro/{cui}, token ability verify:check):
     * name, address, registration, CAEN, VAT and its periods, VAT on collection, split VAT, inactive, both addresses;
     * with $financials the last three filed years of its financial statements (turnover, net profit or loss,
     * employees, equity, … in lei). An invalid CUI is an answer with valid false (ANAF isn't asked); one ANAF doesn't
     * know has found false. A first lookup with financials takes a few seconds (ANAF allows one request a second).
     *
     * @return array{cui: string, valid: bool, reason: string|null, found: bool|null, company: array<string, mixed>|null, financials: list<array<string, mixed>>|null, stale: bool, fetched_at: string|null}
     */
    public function company(string $cui, bool $financials = false, ?string $date = null): array
    {
        $query = array_filter(['financials' => $financials ? 1 : null, 'date' => $date], fn ($v) => $v !== null);

        /** @var array{cui: string, valid: bool, reason: string|null, found: bool|null, company: array<string, mixed>|null, financials: list<array<string, mixed>>|null, stale: bool, fetched_at: string|null} */
        return (array) $this->request('get', 'companies/ro/'.rawurlencode(trim($cui)), $query, timeout: 45)->json('data');
    }

    /**
     * Up to 100 Romanian companies in one call (POST /api/v2/companies/ro/batch), answered in the order given, each as
     * company() answers it without financials.
     *
     * @param  list<string>  $cuis
     * @return list<array<string, mixed>>
     */
    public function companies(array $cuis, ?string $date = null): array
    {
        return array_values((array) $this->request('post', 'companies/ro/batch', array_filter(['cuis' => $cuis, 'date' => $date], fn ($v) => $v !== null), timeout: 45)->json('data'));
    }

    /**
     * An EU VAT number checked with VIES (GET /api/v2/vat-numbers/{number}): valid, and the name and address where the
     * member state gives them. $requester (your own EU VAT number) gets VIES's consultation_number, proof of the check.
     * VIES or the member state being down is a MailcheckApiException (503) whose reason is VIES's (MS_UNAVAILABLE, …).
     *
     * @return array{vat_number: string, country: string|null, number: string|null, valid: bool, reason: string|null, name: string|null, address: string|null, consultation_number: string|null, checked_at: string|null, stale: bool}
     */
    public function vatNumber(string $vatNumber, ?string $requester = null): array
    {
        /** @var array{vat_number: string, country: string|null, number: string|null, valid: bool, reason: string|null, name: string|null, address: string|null, consultation_number: string|null, checked_at: string|null, stale: bool} */
        return (array) $this->request('get', 'vat-numbers/'.rawurlencode((string) preg_replace('/\s+/', '', $vatNumber)), array_filter(['requester' => $requester]), timeout: 30)->json('data');
    }

    /**
     * A report on a domain (POST /api/v2/domain-reports, token ability domains:report): dns, mail (MX, SPF, DMARC,
     * DKIM, MTA-STS, TLS-RPT, catch-all), web (http and https followed, the certificate), safety, registration (RDAP)
     * and findings (problem, warning, info, ok), and with $webshot a picture of the homepage. Waits for it (up to 30
     * seconds more for the webshot); a report still pending then comes back with status pending, and webhook
     * domain.reported (MailcheckerTools\Events\DomainReported) follows. $async answers at once with status pending.
     *
     * @return array<string, mixed>
     */
    public function domainReport(string $domain, bool $webshot = false, bool $async = false, int $timeout = 60): array
    {
        return (array) $this->request('post', 'domain-reports', ['domain' => trim($domain), 'webshot' => $webshot, 'async' => $async], timeout: $timeout)->json('data');
    }

    /**
     * A domain report by its id (GET /api/v2/domain-reports/{id}).
     *
     * @return array<string, mixed>
     */
    public function getDomainReport(string $id): array
    {
        return (array) $this->request('get', 'domain-reports/'.rawurlencode(trim($id)))->json('data');
    }

    /**
     * The application's domain reports, newest first (GET /api/v2/domain-reports). Filters: domain, status, page,
     * per_page (20 by default).
     *
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function domainReports(array $filters = []): array
    {
        $response = $this->request('get', 'domain-reports', array_filter($filters, fn ($v) => $v !== null && $v !== ''));

        return [
            'data' => array_values((array) $response->json('data')),
            'total' => (int) $response->json('meta.total', 0),
            'page' => (int) $response->json('meta.page', 1),
            'per_page' => (int) $response->json('meta.per_page', 20),
        ];
    }

    /**
     * One API call, with failover. A connection error or a 5xx is the worker's problem: with several hosts
     * the call goes to the next one at once, and each is asked once (ck1, then ck2, then the call fails);
     * with one host it is retried `retries` times. A host that couldn't be reached, or answered 502/503/504,
     * is tried last for DOWN_SECONDS. A 429 waits and asks the same URL again, up to `retries` times (the
     * limit is per application on every worker); other 4xx are final. Every attempt sends the same body,
     * so a check retried on another worker carries the same reference and isn't made twice.
     *
     * @param  array<string, mixed>  $data
     * @param  int|null  $timeout  seconds, instead of the default (sized for a sync check)
     */
    protected function request(string $method, string $path, array $data = [], ?int $timeout = null, ?string $file = null): Response
    {
        if ($this->baseUrls === []) {
            throw new MailcheckApiException('MAILCHECKER_HOSTS has no valid host.', 400);
        }
        if (blank($this->token)) {
            throw new MailcheckApiException('MAILCHECKER_API_TOKEN is not configured.', 401);
        }

        $order = $this->attemptOrder();
        $index = 0;
        $retriesLeft = $this->retries;
        $backoff = 0;
        $last = null;

        while (true) {
            $baseUrl = $order[$index];
            $last = $this->attempt($baseUrl, $method, $path, $data, $timeout, $file);
            if ($last instanceof Response && $last->successful()) {
                return $last;
            }

            // The worker's problem (no connection, or a 5xx), rather than this request's or the rate limit's.
            $workerFailed = ! $last instanceof Response || $last->serverError();
            if (! $last instanceof Response || in_array($last->status(), [502, 503, 504], true)) {
                $this->markDown($baseUrl);
            }

            if ($workerFailed && $index + 1 < count($order)) {
                $index++;   // the next worker, at once

                continue;
            }

            $rateLimited = $last instanceof Response && $last->status() === 429;
            if (($rateLimited || ($workerFailed && count($order) === 1)) && $retriesLeft-- > 0) {
                usleep((int) (250_000 * 2 ** $backoff++));   // 250 ms, 500 ms, … then the same URL again

                continue;
            }

            break;
        }

        /** @var Response|ConnectionException $last (at least one attempt was made) */
        throw $last instanceof Response ? MailcheckApiException::fromResponse($last) : MailcheckApiException::connection($last);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function attempt(string $baseUrl, string $method, string $path, array $data, ?int $timeout, ?string $file = null): Response|ConnectionException
    {
        try {
            if ($file !== null) {
                // A photo or scan, sent as a multipart upload (read again for each worker tried).
                return $this->http($baseUrl, $timeout)->asMultipart()->attach('image', (string) file_get_contents($file), basename($file))
                    ->post($path, array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, $data));
            }

            return $this->http($baseUrl, $timeout)->{$method}($path, $data);
        } catch (ConnectionException $e) {
            return $e;
        }
    }

    /**
     * The URLs in the order this call tries them: from a random one when spreading, those that failed
     * recently last.
     *
     * @return non-empty-list<string>
     */
    protected function attemptOrder(): array
    {
        $urls = $this->baseUrls;
        if ($this->spread && count($urls) > 1) {
            $start = random_int(0, count($urls) - 1);
            $urls = [...array_slice($urls, $start), ...array_slice($urls, 0, $start)];
        }

        $up = array_values(array_filter($urls, fn (string $url) => ! $this->isDown($url)));
        $down = array_values(array_filter($urls, fn (string $url) => $this->isDown($url)));

        /** @var non-empty-list<string> */
        return [...$up, ...$down];
    }

    protected function isDown(string $url): bool
    {
        try {
            return Cache::has($this->downKey($url));
        } catch (Throwable) {
            return false;
        }
    }

    protected function markDown(string $url): void
    {
        if (count($this->baseUrls) < 2) {
            return;
        }

        try {
            Cache::put($this->downKey($url), true, now()->addSeconds(self::DOWN_SECONDS));
        } catch (Throwable) {
            // Without a working cache every call simply starts from the top again.
        }
    }

    protected function downKey(string $url): string
    {
        return 'mailchecker-tools:down:'.sha1($url);
    }

    protected function http(string $baseUrl, ?int $timeout = null): PendingRequest
    {
        $timeout ??= $this->timeout;

        return Http::baseUrl($baseUrl.'/')
            ->withToken((string) $this->token)
            ->acceptJson()
            ->asJson()
            ->withUserAgent('mailchecker-tools (Laravel)')
            ->timeout($timeout)
            ->connectTimeout(max(1, min($this->connectTimeout, $timeout)));
    }
}

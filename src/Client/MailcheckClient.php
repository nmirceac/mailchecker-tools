<?php

namespace MailcheckerTools\Client;

use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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
 */
class MailcheckClient
{
    /** Addresses per batch call (the platform's limit). */
    public const BATCH_MAX = 100;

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

    /** @return array{url: string|null, secret: string, events: list<string>} */
    public function webhook(): array
    {
        return $this->webhookSettings((array) $this->request('get', 'webhook')->json('data'));
    }

    /** @return array{url: string|null, secret: string, events: list<string>} */
    public function updateWebhook(?string $url, bool $rotateSecret = false): array
    {
        return $this->webhookSettings((array) $this->request('put', 'webhook', ['url' => $url, 'rotate_secret' => $rotateSecret])->json('data'));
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
     * after midnight; before 08:00 UTC "today" is the previous day. `date` is the UTC day of the rate. `stale` is true when today's rates weren't
     * available and an earlier day's were returned. Answers that aren't stale are also kept in
     * your default cache for mailchecker.forex.cache_minutes.
     *
     * @param  DateTimeInterface|string|null  $date  the day (Y-m-d); null for today
     * @return array{from: string, to: string, date: string, rate: float, cached: bool, stale: bool, fetched_at: string|null}
     *
     * @throws MailcheckApiException 422 for an unsupported currency or a bad date, 503 while Fixer is unavailable
     */
    public function exchangeRate(string $from, string $to, DateTimeInterface|string|null $date = null): array
    {
        $from = strtoupper(trim($from));
        $to = strtoupper(trim($to));
        $date = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : (blank($date) ? null : trim($date));

        $key = "mailchecker-tools:forex:{$from}:{$to}:".($date ?? 'today');
        if ($this->forexCacheMinutes > 0 && is_array($cached = Cache::get($key))) {
            /** @var array{from: string, to: string, date: string, rate: float, cached: bool, stale: bool, fetched_at: string|null} $cached */
            return $cached;
        }

        $path = 'forex/'.rawurlencode($from).'/'.rawurlencode($to);
        $response = $this->request('get', $path, $date === null ? [] : ['date' => $date], timeout: $this->forexTimeout);
        $fetchedAt = $response->json('meta.fetched_at');

        $result = [
            'from' => (string) $response->json('data.from', $from),
            'to' => (string) $response->json('data.to', $to),
            'date' => (string) $response->json('data.date', $date ?? ''),
            'rate' => (float) $response->json('data.rate'),
            'cached' => (bool) $response->json('meta.cached', false),
            'stale' => (bool) $response->json('meta.stale', false),
            'fetched_at' => is_string($fetchedAt) ? $fetchedAt : null,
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
     *
     * @throws MailcheckApiException see exchangeRate()
     */
    public function convert(float|int $amount, string $from, string $to, DateTimeInterface|string|null $date = null): float
    {
        return $amount * $this->exchangeRate($from, $to, $date)['rate'];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{url: string|null, secret: string, events: list<string>}
     */
    protected function webhookSettings(array $data): array
    {
        return [
            'url' => isset($data['url']) ? (string) $data['url'] : null,
            'secret' => (string) ($data['secret'] ?? ''),
            'events' => array_values(array_map('strval', (array) ($data['events'] ?? []))),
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
        $body = ['icon' => trim($icon)] + $options;
        $key = 'mailchecker-tools:icon:'.sha1((string) json_encode(self::sortedKeys($body)));
        if ($this->iconCacheMinutes > 0 && is_array($cached = Cache::get($key))) {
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

        if ($this->iconCacheMinutes > 0 && $result['url'] !== '') {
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
    protected function request(string $method, string $path, array $data = [], ?int $timeout = null): Response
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
            $last = $this->attempt($baseUrl, $method, $path, $data, $timeout);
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
    protected function attempt(string $baseUrl, string $method, string $path, array $data, ?int $timeout): Response|ConnectionException
    {
        try {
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

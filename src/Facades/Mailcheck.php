<?php

namespace MailcheckerTools\Facades;

use Illuminate\Support\Facades\Facade;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Testing\FakeMailcheckClient;

/**
 * @method static array<string, mixed> check(string $email, bool $async = false, ?string $reference = null, bool $force = false, ?int $maxAgeHours = null)
 * @method static list<array{index: int, created: bool|null, check: array<string, mixed>|null, errors: array<string, list<string>>|null, batch_id: string|null}> checkBatch(array<int, string|array{email: string, reference?: string|null}> $items, bool $force = false)
 * @method static array<string, mixed> getCheck(string $id)
 * @method static array{data: list<array<string, mixed>>, next_cursor: string|null} checks(array<string, mixed> $filters = [])
 * @method static array{url: string|null, secret: string, events: list<string>, link_stats: string} webhook()
 * @method static array{url: string|null, secret: string, events: list<string>, link_stats: string} updateWebhook(?string $url, bool $rotateSecret = false, ?string $linkStats = null)
 * @method static array{ok: bool, status: int|null, error: string|null} testWebhook()
 * @method static array{data: array<string, mixed>, cached: bool, stale: bool, fetched_at: string|null} geoip(string $ip)
 * @method static array{data: array<string, mixed>, default_country: string, network_lookup: string} phone(string $number, ?string $country = null)
 * @method static array{from: string, to: string, date: string, rate: float, cached: bool, stale: bool, fetched_at: string|null, source: string|null} exchangeRate(string $from, string $to, \DateTimeInterface|string|null $date = null, ?string $source = null)
 * @method static float convert(float|int $amount, string $from, string $to, \DateTimeInterface|string|null $date = null, ?string $source = null)
 * @method static array{from: string, to: string, month: string, rate: float, source: string|null, days: int, complete: bool} monthlyRate(string $from, string $to, \DateTimeInterface|string $month, ?string $source = null)
 * @method static string iconUrl(string $icon, array<string, mixed> $options = [])
 * @method static array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool} icon(string $icon, array<string, mixed> $options = [])
 * @method static array{data: list<array<string, mixed>>, total: int, page: int, per_page: int} icons(array<string, mixed> $filters = [])
 * @method static array{data: array<string, mixed>, created: bool, warnings: list<string>} uploadIcon(string $slug, string $svg, array<string, mixed> $options = [])
 * @method static void deleteIcon(string $slug)
 * @method static array<string, mixed> company(string $cui, bool $financials = false, ?string $date = null)
 * @method static list<array<string, mixed>> companies(list<string> $cuis, ?string $date = null)
 * @method static array<string, mixed> vatNumber(string $vatNumber, ?string $requester = null)
 * @method static array<string, mixed> avatar(string $name, array<string, mixed> $options = [])
 * @method static array<string, mixed> badge(string $label, ?string $value = null, array<string, mixed> $options = [])
 * @method static array<string, mixed> qrCode(string|array<string, mixed> $content, array<string, mixed> $options = [])
 * @method static array<string, mixed> domainReport(string $domain, bool $webshot = false, bool $async = false, int $timeout = 60)
 * @method static array<string, mixed> getDomainReport(string $id)
 * @method static array{data: list<array<string, mixed>>, total: int, page: int, per_page: int} domainReports(array<string, mixed> $filters = [])
 * @method static string shortUrl(string $url, ?string $reference = null, \DateTimeInterface|string|null $expiresAt = null, bool $unique = false)
 * @method static array<string, mixed> shorten(string $url, ?string $reference = null, \DateTimeInterface|string|null $expiresAt = null, bool $unique = false)
 * @method static list<array<string, mixed>> shortenMany(array<array-key, string|array{url: string, reference?: string|int|null, expires_at?: \DateTimeInterface|string|null, unique?: bool}> $items)
 * @method static array{data: list<array<string, mixed>>, total: int, page: int, per_page: int} links(array<string, mixed> $filters = [])
 * @method static array<string, mixed> link(string $code, int $days = 30)
 * @method static array<string, mixed> updateLink(string $code, array{url?: string, expires_at?: \DateTimeInterface|string|null, disabled?: bool} $changes)
 * @method static void deleteLink(string $code)
 * @method static array<string, mixed> idNumber(string $number, ?string $type = null, ?string $country = null)
 * @method static array<string, mixed> bankAccount(array{iban?: string, branch_code?: string, account?: string, country?: string} $account)
 * @method static array<string, mixed> iban(string $iban)
 * @method static array<string, mixed> drivingLicence(?string $barcode = null, ?string $image = null, bool $card = false)
 * @method static array<string, mixed> mrz(?string $mrz = null, ?string $image = null, bool $card = false)
 * @method static array<string, mixed> saIdDocument(?string $barcode = null, ?string $image = null)
 * @method static list<array{date: string, name: string, local_name: string, kind?: string, observed: bool, declared: bool}> holidays(string $country, int $year)
 * @method static bool isWorkingDay(string $country, \DateTimeInterface|string $date)
 * @method static string addWorkingDays(string $country, \DateTimeInterface|string $date, int $days)
 * @method static string nextWorkingDay(string $country, \DateTimeInterface|string $date)
 * @method static int workingDaysBetween(string $country, \DateTimeInterface|string $from, \DateTimeInterface|string $to)
 * @method static array<string, mixed> webshot(string $url, array<string, mixed> $options = [], int $timeout = 60)
 * @method static array<string, mixed> webshotOfHtml(string $html, array<string, mixed> $options = [], int $timeout = 60)
 * @method static string webshotUrl(string $url, array<string, mixed> $options = [], int $timeout = 60)
 * @method static array<string, mixed> getWebshot(string $id)
 * @method static array{data: list<array<string, mixed>>, total: int, page: int, per_page: int} webshots(array<string, mixed> $filters = [])
 * @method static void deleteWebshot(string $id)
 * @method static array<string, mixed> webshotOfCurl(string $curl, array<string, mixed> $options = [], int $timeout = 60)
 * @method static array<string, mixed> webshotOfEmail(string $eml, array<string, mixed> $options = [], int $timeout = 60)
 * @method static array<string, mixed> watchPage(string $url, array<string, mixed> $options = [])
 * @method static list<array<string, mixed>> webshotWatches()
 * @method static array<string, mixed> getWebshotWatch(string $id)
 * @method static array<string, mixed> updateWebshotWatch(string $id, array<string, mixed> $changes)
 * @method static void deleteWebshotWatch(string $id)
 *
 * @see MailcheckClient
 */
class Mailcheck extends Facade
{
    /**
     * Swap in a fake client: no HTTP. Results per address, '*' for the rest (default valid):
     *
     *     Mailcheck::fake(['bad@example.com' => 'invalid', '*' => 'valid']);
     *     Mailcheck::fake()->withGeoip(['1.1.1.1' => ['city' => 'Cape Town', 'country_code' => 'ZA']]);
     *     Mailcheck::fake()->withPhones(['082 123 4567' => ['network' => ['current' => 'Cell C', 'ported' => true]]]);
     *     Mailcheck::fake()->withExchangeRates(['USD/ZAR' => 18.2]);
     *     Mailcheck::fake()->withIcons(['facebook' => ['url' => 'https://cdn.example/fb.png']]);
     *     Mailcheck::fake()->withLinks(['https://example.com/offer' => ['short_url' => 'https://rw2.ro/Bc7dFgH']]);
     *     Mailcheck::fake()->withWebshots(['https://slow.example/' => ['status' => 'failed', 'error' => ['code' => 'timeout', 'message' => '…']]]);
     *
     * @param  array<string, string|array<string, mixed>>  $results  email (or "*") => valid|invalid|unknown, or ['result' => …, 'disposable' => true, …]
     */
    public static function fake(array $results = []): FakeMailcheckClient
    {
        static::swap($fake = new FakeMailcheckClient($results));

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return MailcheckClient::class;
    }
}

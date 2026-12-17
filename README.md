# mailchecker-tools

Laravel client for the **WeAnswer Mail Checker** (API v2): check whether email addresses exist,
synchronously, asynchronously or in batches, receive the results as signed webhooks, keep them in
your own table, and validate form input. Also look up the location of IP addresses, check phone numbers,
get currency exchange rates and draw icons as permanent image URLs.

* `Mailcheck::check()`: one typed client for the API (retries are safe: every check carries a reference)
* `EmailCheck` model + `mailchecker_checks` table, kept up to date by webhooks
* webhook receiver with signature verification, de-duplication, a hook and a Laravel event
* `new DeliverableEmail` validation rule, with a local cache
* `Mailcheck::geoip()`: country, city, ISP and ASN of an IPv4 or IPv6 address
* `Mailcheck::phone()`: whether a phone number is valid, its formats, country, type and network (for South African numbers, the network serving it now and whether it was ported)
* `Mailcheck::exchangeRate()` and `Mailcheck::convert()`: daily exchange rates (AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD, ZAR)
* `Mailcheck::iconUrl()`: an icon (social logos, about 7,500 in all, or your own SVGs) recoloured, alone or on a circle, square or rounded square, as a png, svg, jpeg or webp file with a permanent URL
* `mailchecker:setup`, `mailchecker:check`, `mailchecker:sync`, `mailchecker:geoip`, `mailchecker:phone`, `mailchecker:forex` and `mailchecker:icon` commands
* `Mailcheck::fake()` for your tests

PHP 8.1+, Laravel 10, 11, 12 and 13.

## Installation

```bash
composer require nmirceac/mailchecker-tools
php artisan vendor:publish --tag=mailchecker-tools-models      # app/Models/EmailCheck.php
php artisan vendor:publish --tag=mailchecker-tools-migrations
php artisan migrate
```

Ask for an application and a token in the Mail Checker portal (**Applications → API**), with the
abilities `checks:run`, `checks:read` and `webhook:manage` (and `geoip:lookup` for GeoIP, `phone:check` for
phone numbers, `forex:read` for exchange rates, `icons:render` for icons and `icons:manage` to upload your own), then:

```dotenv
MAILCHECKER_API_TOKEN=12|mc_…
```

**The Mail Checker's servers.** By default the package uses the WeAnswer workers `ck1.weanswer.it` and
`ck2.weanswer.it` (`https://<host>/api/v2`); the token works on every worker. Set `MAILCHECKER_HOSTS` only to
use other servers (a port, or `http://` for a local Mail Checker, can be given):

```dotenv
MAILCHECKER_HOSTS=ck1.weanswer.it,ck2.weanswer.it   # the default
MAILCHECKER_API_SPREAD=true    # the default: each call starts at a random worker; false = in order (primary first)
```

A call that can't reach a worker, or gets a server error (5xx) from it, goes straight to the next one; each
worker is asked once per call, so with two workers it is the first, then the second, then the call fails
(and `DeliverableEmail` lets the value through, unless `failOpen` is false). A worker that couldn't be
reached (or answered 502, 503 or 504) is asked last for the next minute. A rate limit (429) is retried on
the same worker (up to `MAILCHECKER_API_RETRIES` times): the limit is the same on all of them. Other client
errors (4xx) fail at once. Every check carries a reference, so a check retried on another worker isn't made
twice. With a single host, connection errors and 5xx are retried on it `MAILCHECKER_API_RETRIES` times.

**Timeouts.** A worker gets 1 s to accept the connection (`MAILCHECKER_API_CONNECT_TIMEOUT`, DNS and TLS
included) and 10 s for the whole request (`MAILCHECKER_API_TIMEOUT`). A check usually takes 3–4 s; the
platform allows itself up to 45 s for slow mail servers, but none of the first few hundred checks took over
7 s. If one takes longer than 10 s, the call goes to the other worker, which returns the unanswered check
at once (same reference); the platform still finishes it, so the next check of that address answers from
its cache. With two workers a failure is known within about 2 s when both are unreachable, and within about
20 s when both accept the connection and then hang.

```bash
php artisan mailchecker:setup --write-env
```

`setup` checks the token (on each host: it fails if one can't be reached), registers this app's webhook URL (`/mailchecker/webhook`; pass `--url=` to
use another), writes `MAILCHECKER_WEBHOOK_SECRET` to `.env` and sends a test event. The webhook URL must
be reachable from the Mail Checker over HTTPS. Async checks and hooks run on your queue: run a worker.

Publish the config (`--tag=mailchecker-tools-config`) to change the table, model, queue, route or rule defaults.

## Checking addresses

```php
use App\Models\EmailCheck;

$check = EmailCheck::checkNow('someone@example.com');   // waits for the answer (usually 3–4 s, at most 10 s)
$check->isValid(); $check->isInvalid(); $check->isUnknown(); $check->isFinal();

EmailCheck::request('someone@example.com');             // async: queued, the webhook completes it
EmailCheck::requestMany($emails);                        // async, in batches of 100
```

| `state` | |
|---|---|
| `pending` | saved here, not yet accepted by the Mail Checker (the job is queued) |
| `queued` | accepted, not probed yet |
| `waiting` | probed, the result is `unknown` (e.g. greylisting) and is being rechecked for up to 30 minutes |
| `completed` | final when `final` is true |
| `failed` | refused (e.g. not an address) or the Mail Checker couldn't be reached |

| `result` | |
|---|---|
| `valid` | the mailbox exists |
| `invalid` | it doesn't, or the domain has no mail server |
| `unknown` | no definite answer (greylisting, timeouts, blocks, or a domain that accepts every address); usually safe to accept |

A sync answer can be `unknown` with `final = false`: the Mail Checker keeps rechecking, and a webhook
completes the row when it knows more.

Every answer also says what the address is (kept in `details`, read with these helpers):

```php
$check->isCatchAll();   // the domain accepts every address, so the mailbox can't be confirmed
                        // (result unknown, reason accept_all, final straight away)
$check->isDisposable(); // a throwaway provider (mailinator, yopmail, …)
$check->isRole();       // info@, support@, sales@, …: a function rather than a person
$check->isFree();       // a personal mailbox (Gmail, Yahoo, Outlook, consumer ISPs like MWEB), not a company domain
$check->didYouMean();   // 'jane@gmail.com' for jane@gamil.com, or null
```

### Using the API directly

```php
use MailcheckerTools\Facades\Mailcheck;

$check = Mailcheck::check('someone@example.com');                 // array: the API's check resource
$check = Mailcheck::check('someone@example.com', async: true, reference: $myUuid);
$rows = Mailcheck::checkBatch(['a@example.com', 'b@example.com']);  // split into calls of 100
$check = Mailcheck::getCheck($id);
$page = Mailcheck::checks(['result' => 'invalid', 'per_page' => 50]);
```

Errors throw `MailcheckerTools\Client\MailcheckApiException` (`status`, `errors`, `isRetryable()`).
Checks made this way are still recorded in your table when their webhook arrives.

## GeoIP lookups

```php
use MailcheckerTools\Facades\Mailcheck;

$geo = Mailcheck::geoip('81.196.40.181');   // or an IPv6 address

$geo['data']['success'];        // false: no location (always for private and reserved addresses)
$geo['data']['country_code'];   // "RO"
$geo['data']['city'];           // "Deva"
$geo['data']['asn'];            // "AS8708 - DIGI ROMANIA S.A."
$geo['cached'];                 // answered from the Mail Checker's cache
$geo['stale'];                  // geoiplookup.io was down: an older answer
$geo['fetched_at'];             // when it was looked up (null for private addresses)
```

`data` is [geoiplookup.io](https://geoiplookup.io)'s answer as the Mail Checker returns it: `ip`, `isp`, `org`,
`hostname`, `latitude`, `longitude`, `postal_code`, `city`, `country_code`, `country_name`, `continent_code`,
`continent_name`, `region`, `district`, `timezone_name`, `connection_type`, `asn_number`, `asn_org`, `asn`,
`currency_code`, `currency_name`, `language_code`, `language_name`, `success`, `premium`.

* The Mail Checker caches answers for 30 days. Answers with a location are also kept in your default cache
  for a day (`MAILCHECKER_GEOIP_CACHE_MINUTES`, 0 = off).
* An invalid address throws a `MailcheckApiException` with status 422. While geoiplookup.io is unavailable
  and nothing is cached it throws with status 503 (`isRetryable()` is true).
* Lookups count towards the application's per-minute limit. Timeout: `MAILCHECKER_GEOIP_TIMEOUT` (10 s).
* From the command line: `php artisan mailchecker:geoip 81.196.40.181`.

## Phone numbers

```php
use MailcheckerTools\Facades\Mailcheck;

$phone = Mailcheck::phone('079 477 0100');         // read as a number of the application's default country
$phone = Mailcheck::phone('0721 234 567', 'RO');   // or of the country you name (ISO code)

$phone['data']['valid'];                  // false: see reason
$phone['data']['e164'];                   // "+27794770100": the one to store
$phone['data']['international'];          // "+27 79 477 0100"
$phone['data']['national'];               // "079 477 0100"
$phone['data']['dial'];                   // "0794770100": what to dial from the default country
$phone['data']['country']['iso'];         // "ZA"
$phone['data']['type'];                   // "mobile", "fixed_line", "toll_free", "voip", …
$phone['data']['network']['original'];    // "Vodacom": who the number range was given to
$phone['data']['network']['current'];     // "MTN": the network serving the number now (South African numbers)
$phone['data']['network']['ported'];      // true: it moved (South African numbers)
$phone['default_country'];                // "ZA": the country used for numbers without a country code
$phone['network_lookup'];                 // "fetched", "cached", "stale", "unavailable" or "skipped"
```

* Numbers are read the way people write them: `082 123 4567`, `+27 (0) 82 123 4567`, `0027…`, `27…`. A number
  without a country code is read as a number of the country you name, else of the application's default
  country (set on the application in the portal), else South Africa's; `default_country` says which.
* An invalid number is an answer, not an error: `valid` is false and `reason` says why (`not_a_number`,
  `invalid_country_code`, `too_short`, `too_long`, `invalid_length`, `invalid`). The formats, type, location
  and network are then null; `country` is the country it was read as, if any.
* **South African numbers** are also looked up in the number portability database: `network.current` is the
  network serving the number now, `network.ported` whether it moved from the network its range was given to,
  `network.serviced_by` the database's own words (`MTN/MTNSP`) and `network.checked_at` when it was asked. The
  Mail Checker reuses an answer for 90 days (and keeps each number's history). `network_lookup` says where they came from: `cached`,
  `fetched` (asked now), `stale` (the database couldn't be reached: an older answer) or `unavailable`
  (couldn't be reached and nothing kept: those fields are null).
* **Other numbers** get the range holder only (`network.original`), and `network_lookup` is `skipped`.
* Also in `data`: `number` (as given), `extension`, `country` (`iso`, `iso3`, `name`, `calling_code`), `location`
  (a country, or a city for some fixed lines) and `time_zones`.
* A missing number or an unknown country throws a `MailcheckApiException` with status 422.
* Checks count towards the application's per-minute limit. Timeout: `MAILCHECKER_API_TIMEOUT` (10 s; the Mail
  Checker answers within a few seconds even when it asks the portability database).
* From the command line: `php artisan mailchecker:phone "082 123 4567" [--country=ZA]`.

## Exchange rates

```php
use MailcheckerTools\Facades\Mailcheck;

$rate = Mailcheck::exchangeRate('ZAR', 'USD');                // today
$rate = Mailcheck::exchangeRate('ZAR', 'USD', '2025-06-30');  // or a past day (string or DateTimeInterface)

$rate['rate'];         // 0.0547…: how many USD one ZAR buys
$rate['date'];         // "2026-11-24": the UTC day of the rate
$rate['stale'];        // today's rates weren't available: an earlier day's (see date)
$rate['fetched_at'];   // when the Mail Checker got it from Fixer (null for the same currency)

$usd = Mailcheck::convert(1500, 'ZAR', 'USD');                // 1500 × the rate, not rounded
```

* Currencies: AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD, ZAR (any direction; the same currency is 1). The Mail Checker fixes
  each day's rate once, at 08:00 UTC (10:00 SAST), from the live market, and keeps it all day; after midnight
  UTC that day is replaced by its official close. Before 08:00 UTC, "today" is answered with the previous
  day's rate (`date` says which day). A past day it doesn't have yet is fetched on the first request.
* Answers that aren't stale are also kept in your default cache for an hour (`MAILCHECKER_FOREX_CACHE_MINUTES`,
  0 = off), so a "today" answer can be the previous day's for up to that long after the 08:00 UTC fix.
* An unsupported currency or a bad date (future, before 1999, not `Y-m-d`) throws a `MailcheckApiException`
  with status 422. While Fixer is unavailable and nothing is stored it throws with status 503 (`isRetryable()`
  is true).
* Requests count towards the application's per-minute limit. Timeout: `MAILCHECKER_FOREX_TIMEOUT` (10 s).
* From the command line: `php artisan mailchecker:forex ZAR USD 1500 [--date=2025-06-30]`.

## Icons

```php
use MailcheckerTools\Facades\Mailcheck;

// A white Facebook glyph on a blue circle, 40 px: a permanent, public PNG URL.
$url = Mailcheck::iconUrl('facebook', ['shape' => 'circle', 'shape_color' => '#1877f2', 'size' => 40]);

// <img src="{{ $url }}" width="20" height="20" alt="Facebook">   (40 px shown at 20: sharp on retina screens)

$icon = Mailcheck::icon('mdiEmailOutline', ['colors' => ['#333333'], 'format' => 'svg']);
$icon['url'];      // https://icons.weanswer.it/icons/3f/mdiEmailOutline-3f9a….svg
$icon['width'];    // 64 (also height, format, bytes, hash)
$icon['cached'];   // true: the Mail Checker had made it before (the same URL)
```

* The same icon and parameters always give the same URL, and it never stops working: put it in emails and
  cache it for good. URLs are also kept in your default cache for 30 days (`MAILCHECKER_ICONS_CACHE_MINUTES`,
  0 = off), so an icon is asked for once.
* **Icons**: the WeAnswer set (facebook, instagram, linkedin, x, tiktok, youtube, wa, mail, website, …) and the
  Material Design Icons (`mdiAccount`, `mdiEmailOutline`, … about 7,450), plus your own.
  `Mailcheck::icons(['search' => 'email'])` lists them (`data`, `total`, `page`, `per_page`; filters `search`,
  `collection` (custom, mdi, uploaded), `kind` (glyph, artwork), `brand`, `own`, `page`, `per_page`).
* **Parameters** (all optional; sizes and distances are percentages of the icon's size):

| parameter | values | default |
|---|---|---|
| `format` | `png`, `svg`, `jpeg`, `webp` | `png` |
| `size` | width in pixels, 8 to 1024 | 64 |
| `colors` | one per colour slot, e.g. `['#ffffff']` (a glyph has one) | black; white on a shape |
| `shape` | `none`, `circle`, `square`, `rounded` | `none` |
| `shape_color` | a hex colour, or `transparent` (with a border: an outline) | `#000000` |
| `radius` | corners of `rounded`, 0 to 50 | 20 |
| `padding` | space around the glyph, -20 to 40 (negative: bigger) | 0 (the glyph's own margin) |
| `border_width`, `border_color`, `border_gap` | a ring along the shape's edge, and the space inside it | none |
| `background` | fills the whole square; a JPEG is white unless set | transparent |
| `trim` | fit the drawing's own bounds instead of its margin | false |
| `quality` | jpeg and webp, 50 to 100 (webp 100: lossless) | 90 |

* **Artwork** (the separators, the WeAnswer logo) is drawn as it is, `size` wide in its own proportions; shapes
  and padding don't apply.
* **Your own icons** (token ability `icons:manage`): `Mailcheck::uploadIcon('our-logo', $svg, ['name' => 'Our logo'])`
  adds an SVG (or replaces the one with that slug; URLs already made keep their drawing), and
  `Mailcheck::deleteIcon('our-logo')` removes it (its URLs keep working). Colours that can change are written
  `#000000` (the first), `#000001` (the second), …; or pass `'mono' => true` to make every colour the first.
  `'strip_background' => true` takes off a background shape drawn first in `#000000`. Scripts, images, text,
  filters and links to other documents are left out (`warnings` lists them). Your icons go before the shared
  ones of the same slug.
* An unknown icon or a bad parameter throws a `MailcheckApiException` with status 422; 503 when no worker can
  draw icons (`isRetryable()` is true).
* From the command line: `php artisan mailchecker:icon facebook --shape=circle --shape-color=1877f2 --size=40`.

## Hooks and events

When a check gets its final result (by webhook, `checkNow()` or `mailchecker:sync`):

* `afterCheckCompleted()` on your model runs on the queue, if you define it;
* `MailcheckerTools\Events\EmailCheckCompleted` is fired.

```php
class EmailCheck extends \MailcheckerTools\Models\EmailCheck
{
    public function afterCheckCompleted(): void
    {
        if ($this->isInvalid()) { /* … */ }
    }
}
```

## Validation rule

```php
use MailcheckerTools\Rules\DeliverableEmail;

$request->validate([
    'email' => ['required', 'email', new DeliverableEmail],
    // stricter: unknown fails too, and so does an unreachable Mail Checker
    'work_email' => ['required', 'email', new DeliverableEmail(allowUnknown: false, failOpen: false)],
]);
```

Throwaway addresses pass by default; refuse them with `new DeliverableEmail(allowDisposable: false)` (or
`MAILCHECKER_RULE_ALLOW_DISPOSABLE=false`).

The rule makes a sync check and caches the result per address (`MAILCHECKER_RULE_CACHE_MINUTES`, 1 day).

## Webhooks

Events are POSTed as JSON to `/mailchecker/webhook`:

```json
{"id": "01J…", "type": "check.completed", "created_at": "…Z", "application": {"id": "…", "name": "…"},
 "data": {"id": "01J…", "email": "someone@example.com", "reference": "…", "state": "completed",
          "result": "valid", "reason": "accepted", "final": true, …}}
```

* `X-Mailcheck-Signature` = hex HMAC-SHA256 of the raw body with `MAILCHECKER_WEBHOOK_SECRET`, compared in
  constant time; `X-Mailcheck-Timestamp` must be within 5 minutes. Anything else gets a 401.
* Each event id (`X-Mailcheck-Webhook-Id`) is processed once (cache, 24 h); a failure lets the platform retry.
* Turn the route off with `MAILCHECKER_WEBHOOK_ROUTE=false`, or change its path with `MAILCHECKER_WEBHOOK_PATH`.

## Missed webhooks

If your app was down for a while, schedule the safety net:

```php
Schedule::command('mailchecker:sync')->everyFifteenMinutes();
```

It re-submits checks stuck in `pending` and refreshes unfinished ones from the API.

## Testing your app

```php
use MailcheckerTools\Facades\Mailcheck;

$fake = Mailcheck::fake(['gone@example.com' => 'invalid', '*' => 'valid']);

// … code under test …

$fake->assertChecked('gone@example.com');
$fake->assertNothingChecked();
$fake->assertBatchChecked(100);
```

No HTTP is made; `checkNow()` and the validation rule get the canned results. Give an array to set the
address flags too:

```php
Mailcheck::fake([
    'temp@mailinator.com' => ['result' => 'valid', 'disposable' => true],
    'jane@ymail.com' => ['catch_all' => true],          // unknown, reason accept_all
    'info@gamil.com' => ['result' => 'invalid', 'role' => true, 'did_you_mean' => 'info@gmail.com'],
]);
```

GeoIP answers default to a located address (Cape Town, ZA); override fields per address, or throw:

```php
$fake = Mailcheck::fake()->withGeoip([
    '81.196.40.181' => ['city' => 'Deva', 'country_code' => 'RO'],
    '10.0.0.1' => ['success' => false],
    '*' => new \MailcheckerTools\Client\MailcheckApiException('GeoIP lookup is temporarily unavailable.', 503),
]);

$fake->assertGeoipLookedUp('81.196.40.181');
$fake->assertNoGeoipLookups();
```

Phone numbers are read the way the Mail Checker reads them, for South Africa (the default country), the UK and
Romania; South African numbers follow the Mail Checker's own fake portability database:

| number | answer |
|---|---|
| `082 123 4567`, `+27 82 123 4567`, `0027…` | a valid South African mobile (`0[6-8]…`), not ported, on the network of its range (082 Vodacom, 083 MTN, 084 Cell C, 081 Telkom, …) |
| ending in `00` | ported to MTN (`079 477 0100`: Vodacom → MTN) |
| ending in `99` | the portability database couldn't be reached (`network_lookup` is `unavailable`) |
| `021 123 4567` | a South African fixed line |
| `+44 7700 900123`, `+40 721 234 567` (or `07…` with country GB or RO) | a UK or Romanian mobile, `network_lookup` `skipped` |
| fewer or more than 9 digits after the `0` (10 for the UK) | `too_short` or `too_long` |
| no digits; another country code or country | `not_a_number`; `invalid_country_code` |
| an empty number, or a country that isn't two letters | a `MailcheckApiException` with status 422 |

Override fields per number (as given), or throw:

```php
$fake = Mailcheck::fake()->withPhones([
    '082 123 4567' => ['network' => ['current' => 'Cell C', 'ported' => true]],   // merged into the fake's answer
    '084 123 4567' => ['network_lookup' => 'stale'],
    '*' => new \MailcheckerTools\Client\MailcheckApiException('Too many requests.', 429),
]);

$fake->assertPhoneChecked('082 123 4567');
$fake->assertPhoneChecked(fn (string $number, ?string $country) => $country === 'RO');
$fake->assertNoPhoneChecks();
```

Exchange rates default to round numbers (one EUR buys 0.8 GBP, 5 RON, 1.25 USD, 20 ZAR, so USD/ZAR is 16);
set a pair (the other direction is worked out), or throw:

```php
$fake = Mailcheck::fake()->withExchangeRates([
    'USD/ZAR' => 18.2,
    'EUR/RON' => new \MailcheckerTools\Client\MailcheckApiException('Exchange rates are temporarily unavailable.', 503),
]);

$fake->assertExchangeRateRequested('USD/ZAR');
$fake->assertNoExchangeRateRequests();
```

Icons get a URL on `https://icons.example.test`, the same for the same parameters, for the common slugs
(facebook, instagram, linkedin, x, youtube, wa, mail, website, mdiAccount, mdiEmailOutline, sep1) and the icons
you upload; other slugs throw a 422. Override fields per slug, or throw:

```php
$fake = Mailcheck::fake()->withIcons([
    'our-brand' => ['url' => 'https://cdn.example.com/brand.png'],
    '*' => new \MailcheckerTools\Client\MailcheckApiException('Icons cannot be drawn on this worker right now.', 503),
]);

$fake->assertIconRendered('facebook');
$fake->assertIconRendered(fn (string $icon, array $options) => ($options['shape'] ?? null) === 'circle');
$fake->assertNoIconRenders();
$fake->assertIconUploaded('our-logo');
```

## Development

```bash
composer install
composer test      # PHPUnit (SQLite; MAILCHECKER_TEST_DB=mysql + DB_* for MySQL, tables prefixed mct_)
composer lint      # Pint
composer analyse   # PHPStan level 6
```

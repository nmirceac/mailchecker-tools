# mailchecker-tools

Laravel client for the **WeAnswer Mail Checker** (API v2): check whether email addresses exist,
synchronously, asynchronously or in batches, receive the results as signed webhooks, keep them in
your own table, and validate form input. Also look up the location of IP addresses, check phone numbers,
get currency exchange rates, draw icons as permanent image URLs, make short links that count their clicks, verify
ID numbers and documents, and take webshots (images and PDFs of web pages).

* `Mailcheck::check()`: one typed client for the API (retries are safe: every check carries a reference)
* `EmailCheck` model + `mailchecker_checks` table, kept up to date by webhooks
* webhook receiver with signature verification, de-duplication, a hook and a Laravel event
* `new DeliverableEmail` validation rule, with a local cache
* `Mailcheck::geoip()`: country, city, ISP and ASN of an IPv4 or IPv6 address
* `Mailcheck::phone()`: whether a phone number is valid, its formats, country, type and network (for South African numbers, the network serving it now and whether it was ported)
* `Mailcheck::exchangeRate()` and `Mailcheck::convert()`: daily exchange rates (AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD, ZAR)
* `Mailcheck::iconUrl()`: an icon (social logos, about 7,500 in all, or your own SVGs) recoloured, alone or on a circle, square or rounded square, as a png, svg, jpeg or webp file with a permanent URL
* `Mailcheck::shortUrl()`: a short link (`https://rw2.ro/Bc7dFgH`) to any URL, with a QR code and click statistics (people and programs apart, days, countries, devices)
* `Mailcheck::webshotUrl()`: a JPEG, PNG or PDF of a web page (or of HTML you send, a page behind a login, an email), the window, the full page or one element, with a thumbnail; `watchPage()` to hear when a page changes
* `mailchecker:setup`, `mailchecker:check`, `mailchecker:sync`, `mailchecker:geoip`, `mailchecker:phone`, `mailchecker:forex`, `mailchecker:icon`, `mailchecker:shorten` and `mailchecker:webshot` commands
* `Mailcheck::fake()` for your tests

PHP 8.1+, Laravel 10, 11, 12 and 13.

![facebook](https://icons.weanswer.it/icons/52/facebook-52748e08befbde80b0cb2adcf4072b00.png) ![instagram](https://icons.weanswer.it/icons/7a/instagram-7af9924057e555e89e3008c7ce6f8a87.png) ![linkedin](https://icons.weanswer.it/icons/21/linkedin-218b8598c8e62b37a1603aa6a183f77f.png) ![x](https://icons.weanswer.it/icons/cf/x-cff488b87e41d320c7cb84ef3c4a2dff.png) ![youtube](https://icons.weanswer.it/icons/65/youtube-65c9ad746a150ed5fb4a6fdb5446bf09.png) ![tiktok](https://icons.weanswer.it/icons/85/tiktok-85d2613d34a1b65714d6eb15b2e42e0b.png) ![wa](https://icons.weanswer.it/icons/18/wa-1898c22edc0825caa773a7b0f9c2c28a.png) ![pinterest](https://icons.weanswer.it/icons/27/pinterest-27f222c24c759bd7fef2029f189a1e9f.png) ![mdiEmailOutline](https://icons.weanswer.it/icons/9e/mdiEmailOutline-9eb605f2e63e351b7b4fd610ee2d4d02.png) ![mdiPhone](https://icons.weanswer.it/icons/34/mdiPhone-34019e1acbe0a499348c051fa56205f8.png) ![mdiMapMarker](https://icons.weanswer.it/icons/db/mdiMapMarker-db23681954bd2f3e330c136e7c34e8ef.png) ![mdiCalendar](https://icons.weanswer.it/icons/68/mdiCalendar-68f2ddd6046d956b316b841ff347a4c7.png)

## Documentation

This page is the short version. Each feature has a page with everything: full answers, every option, limits,
errors and how to test.

| | |
|---|---|
| [Checking email addresses](docs/checks.md) | sync, async and batch checks; states, results and reasons; the model, hooks and events; the validation rule |
| [Webhooks](docs/webhooks.md) | what arrives, how it is verified, retries, managing the webhook from code |
| [GeoIP lookups](docs/geoip.md) | the location and network of an IP address |
| [Phone numbers](docs/phone.md) | validity, formats, country, type, network and porting |
| [Exchange rates](docs/exchange-rates.md) | daily rates between ten currencies, today or any past day |
| [Icons](docs/icons.md) | **a gallery of examples with the images they produce**, every parameter, your own icons; Tabler and Lucide; initials avatars, text badges and QR codes |
| [Short links](docs/links.md) | making links, one per recipient, QR codes, click statistics, changing and deleting |
| [Verification](docs/verification.md) | ID numbers, bank accounts, passports and ID cards, SA driving licences and ID books, holidays and working days; validation rules without a call |
| [Webshots](docs/webshots.md) | images and PDFs of web pages or HTML: every option, waiting and the webhook, failures |
| [Domain reports](docs/domains.md) | DNS, mail setup (SPF, DMARC, DKIM), website and certificate, safety lists, registration, a homepage picture |
| [Configuration](docs/configuration.md) | token abilities, servers and failover, timeouts, limits, errors, every setting and command |
| [Testing your app](docs/testing.md) | `Mailcheck::fake()` for every feature |

## Installation

```bash
composer require nmirceac/mailchecker-tools
php artisan vendor:publish --tag=mailchecker-tools-models      # app/Models/EmailCheck.php
php artisan vendor:publish --tag=mailchecker-tools-migrations
php artisan migrate
```

Ask for an application and a token in the Mail Checker portal (**Applications → API**), with the
abilities `checks:run`, `checks:read` and `webhook:manage` (and `geoip:lookup` for GeoIP, `phone:check` for
phone numbers, `forex:read` for exchange rates, `icons:render` for icons and `icons:manage` to upload your own,
`links:create` and `links:read` for short links and `links:manage` to change and delete them), then:

```dotenv
MAILCHECKER_API_TOKEN=12|mc_…
```

```bash
php artisan mailchecker:setup --write-env
```

`setup` checks the token (on each host: it fails if one can't be reached), registers this app's webhook URL (`/mailchecker/webhook`; pass `--url=` to
use another), writes `MAILCHECKER_WEBHOOK_SECRET` to `.env` and sends a test event. The webhook URL must
be reachable from the Mail Checker over HTTPS. Async checks and hooks run on your queue: run a worker.

**The Mail Checker's servers.** The package uses the WeAnswer workers `ck1.weanswer.it` and `ck2.weanswer.it`;
the token works on both. A call that can't reach a worker, or gets a server error from it, goes straight to the
other one; a worker gets 1 s to accept the connection and 10 s for the whole request. Other servers
(`MAILCHECKER_HOSTS`), the failover rules, timeouts and every other setting:
[Configuration](docs/configuration.md).

## Checking addresses

```php
use App\Models\EmailCheck;

$check = EmailCheck::checkNow('someone@example.com');   // waits for the answer (usually 3–4 s, at most 10 s)
$check->isValid(); $check->isInvalid(); $check->isUnknown(); $check->isFinal();

EmailCheck::request('someone@example.com');             // async: queued, the webhook completes it
EmailCheck::requestMany($emails);                        // async, in batches of 100
```

| `result` | |
|---|---|
| `valid` | the mailbox exists |
| `invalid` | it doesn't, or the domain has no mail server |
| `unknown` | no definite answer (greylisting, timeouts, blocks, or a domain that accepts every address); usually safe to accept |

A sync answer can be `unknown` with `final = false`: the Mail Checker keeps rechecking, and a webhook
completes the row when it knows more. Every answer also says what the address is:

```php
$check->isCatchAll();   // the domain accepts every address, so the mailbox can't be confirmed
$check->isDisposable(); // a throwaway provider (mailinator, yopmail, …)
$check->isRole();       // info@, support@, sales@, …: a function rather than a person
$check->isFree();       // a personal mailbox (Gmail, Yahoo, Outlook, consumer ISPs like MWEB), not a company domain
$check->didYouMean();   // 'jane@gmail.com' for jane@gamil.com, or null
```

Without the model, `Mailcheck::check()`, `checkBatch()`, `getCheck()` and `checks()` call the API directly.
When a check gets its final result, `afterCheckCompleted()` on your model runs on the queue and
`MailcheckerTools\Events\EmailCheckCompleted` is fired.

More: [states and reasons, the full answer, batches, listing, how fresh a result is, the model, hooks](docs/checks.md).

## Validation rule

```php
use MailcheckerTools\Rules\DeliverableEmail;

$request->validate([
    'email' => ['required', 'email', new DeliverableEmail],
    // stricter: unknown fails too, and so does an unreachable Mail Checker
    'work_email' => ['required', 'email', new DeliverableEmail(allowUnknown: false, failOpen: false)],
]);
```

Throwaway addresses pass by default; refuse them with `new DeliverableEmail(allowDisposable: false)`. The rule
makes a sync check and caches the result per address for a day.

More: [arguments, messages and caching](docs/checks.md#validation-rule).

## Webhooks

Results of async checks are POSTed to `/mailchecker/webhook`, signed with `MAILCHECKER_WEBHOOK_SECRET`
(`X-Mailcheck-Signature`, hex HMAC-SHA256 of the raw body). The package verifies each one, processes it once
and updates the row. If your app was down for a while, schedule the safety net:

```php
Schedule::command('mailchecker:sync')->everyFifteenMinutes();
```

More: [the event, headers, retries, rotating the secret](docs/webhooks.md).

## GeoIP lookups

```php
use MailcheckerTools\Facades\Mailcheck;

$geo = Mailcheck::geoip('8.8.8.8');   // or an IPv6 address

$geo['data']['success'];        // false: no location (always for private and reserved addresses)
$geo['data']['country_code'];   // "US"
$geo['data']['city'];           // the city, where known
$geo['data']['asn'];            // "AS15169 - Google LLC"
```

Answers are kept by the Mail Checker for 30 days and in your cache for a day.
From the command line: `php artisan mailchecker:geoip 8.8.8.8`.

More: [every field, freshness, errors](docs/geoip.md).

## Phone numbers

```php
$phone = Mailcheck::phone('079 477 0100');         // read as a number of the application's default country
$phone = Mailcheck::phone('0721 234 567', 'RO');   // or of the country you name (ISO code)

$phone['data']['valid'];                  // false: see reason
$phone['data']['e164'];                   // "+27794770100": the one to store
$phone['data']['international'];          // "+27 79 477 0100"
$phone['data']['type'];                   // "mobile", "fixed_line", "toll_free", "voip", …
$phone['data']['network']['original'];    // "Vodacom": who the number range was given to
$phone['data']['network']['current'];     // "MTN": the network serving the number now (South African numbers)
$phone['data']['network']['ported'];      // true: it moved (South African numbers)
```

An invalid number is an answer (`valid` false, with a `reason`), not an error.
From the command line: `php artisan mailchecker:phone "082 123 4567" [--country=ZA]`.

More: [every field, how numbers are read, networks and porting](docs/phone.md).

## Exchange rates

```php
$rate = Mailcheck::exchangeRate('ZAR', 'USD');                // today
$rate = Mailcheck::exchangeRate('ZAR', 'USD', '2025-06-30');  // or a past day (string or DateTimeInterface)

$rate['rate'];         // 0.0547…: how many USD one ZAR buys
$rate['date'];         // "2026-11-24": the UTC day of the rate
$rate['source'];       // "ecb", "fixer" or "bnr"

$usd = Mailcheck::convert(1500, 'ZAR', 'USD');                // 1500 × the rate, not rounded

$ron = Mailcheck::exchangeRate('EUR', 'RON', '2026-12-13', 'bnr');  // BNR's official rate (that day or the banking day before)
$avg = Mailcheck::monthlyRate('USD', 'ZAR', '2026-11');             // November's average (also with 'bnr')
```

Currencies: AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD, ZAR, in any direction. Each day's rate is fixed once,
at 08:00 UTC. From the command line: `php artisan mailchecker:forex ZAR USD 1500 [--date=2025-06-30] [--month=2026-11]
[--source=bnr]`.

More: [which rate you get, stale answers, errors](docs/exchange-rates.md).

## Icons

```php
// A white Facebook glyph on a blue circle, 48 px: a permanent, public PNG URL.
$url = Mailcheck::iconUrl('facebook', ['shape' => 'circle', 'shape_color' => '#1877f2', 'size' => 48]);

// <img src="{{ $url }}" width="24" height="24" alt="Facebook">   (48 px shown at 24: sharp on retina screens)
```

The same icon and parameters always give the same URL, and it never stops working: put it in emails and cache
it for good. Each image below is served by `icons.weanswer.it` and was made by the call next to it:

| Call | Result |
|---|---|
| `Mailcheck::iconUrl('facebook', ['shape' => 'circle', 'shape_color' => '#1877f2', 'size' => 48])` | ![facebook](https://icons.weanswer.it/icons/52/facebook-52748e08befbde80b0cb2adcf4072b00.png) |
| `Mailcheck::iconUrl('mdiEmailOutline', ['shape' => 'rounded', 'shape_color' => '#2563eb'])` | ![mdiEmailOutline](https://icons.weanswer.it/icons/74/mdiEmailOutline-74945d8557d7bbf897dfffd54696a982.png) |
| `Mailcheck::iconUrl('mdiPhone', ['shape' => 'circle', 'shape_color' => 'transparent', 'border_width' => 4, 'border_color' => '#0f766e', 'colors' => ['#0f766e']])` | ![mdiPhone](https://icons.weanswer.it/icons/e9/mdiPhone-e9630b3a654f75aa023fa6ba877ce2ef.png) |
| `Mailcheck::iconUrl('mdiPhone', ['shape' => 'rounded', 'radius' => 25, 'shape_color' => '#fef3c7', 'border_width' => 5, 'border_color' => '#f59e0b', 'colors' => ['#b45309']])` | ![mdiPhone](https://icons.weanswer.it/icons/22/mdiPhone-225c67d361a5c15053817191e8672b9e.png) |
| `Mailcheck::iconUrl('mdiStar', ['shape' => 'circle', 'shape_color' => '#7c3aed', 'padding' => -10])` | ![mdiStar](https://icons.weanswer.it/icons/13/mdiStar-1341ed4adecfef25842e5463fec0720c.png) |
| `Mailcheck::iconUrl('mdiHeart', ['shape' => 'square', 'shape_color' => '#e11d48', 'colors' => ['#ffe4e6'], 'border_width' => 6, 'border_color' => '#9f1239', 'border_gap' => 4, 'size' => 96])` | ![mdiHeart](https://icons.weanswer.it/icons/fb/mdiHeart-fb60a86d4ea8b02bda9a040307c2cee9.png) |

* **Icons**: the social set (facebook, instagram, linkedin, x, tiktok, youtube, wa, mail, website, …: the
  collection `social`) and the Material Design Icons (`mdiAccount`, `mdiEmailOutline`, … about 7,450), plus
  your own SVGs (`Mailcheck::uploadIcon()`). `Mailcheck::icons(['search' => 'email'])` lists them.
* **Parameters**: `format` (png, svg, jpeg, webp), `size`, `colors`, `shape` (circle, square, rounded),
  `shape_color`, `radius`, `padding`, `border_width`, `border_color`, `border_gap`, `background`, `trim`,
  `quality`.
* From the command line: `php artisan mailchecker:icon facebook --shape=circle --shape-color=1877f2 --size=48`.

With `MAILCHECKER_ICONS_STORE=true` the icons you asked for are kept in a table of your own: found there
without a call, with a count of how often each is used.

Avatars, badges and QR codes, drawn the same way:

```php
Mailcheck::avatar('Ana-Maria Popescu')['url'];                    // "AP" on a colour picked from the name
Mailcheck::badge('build', 'passing', ['shape' => 'pill'])['url'];
Mailcheck::qrCode('https://example.com/offer', ['short_link' => true])['url'];
```

More: [the gallery, every parameter, finding icons, your own icons, the table, avatars, badges, QR codes](docs/icons.md).

## Short links

```php
$short = Mailcheck::shortUrl('https://example.com/offer?id=1');     // "https://rw2.ro/Bc7dFgH"
$short = Mailcheck::shortUrl($url, reference: 'sms-42', expiresAt: now()->addMonth());

$link = Mailcheck::shorten($url, 'sms-42');     // the whole link
$link['code'];                                  // "Bc7dFgH"
$link['qr']['svg'];                             // "https://rw2.ro/qr/Bc7dFgH.svg": its QR code

$stats = Mailcheck::link($link['code'])['stats'];   // the last 30 days
$stats['human_clicks'];                             // clicks by people (link previews, mail scanners and crawlers left out)
$stats['qr_clicks'];                                // the people among them who scanned the QR code
$stats['days']; $stats['countries']; $stats['devices'];
```

The short URL redirects to yours and counts each click. The same URL and reference always give the same link,
so asking again is safe; `unique: true` makes a new one every time. `Mailcheck::shortenMany()` makes up to 100
per call, `links()` lists them, `updateLink()` and `deleteLink()` change and remove them.

With `MAILCHECKER_LINKS_STORE=true` the links are kept in a table of your own: a URL shortened before is
answered from it without a call, and `php artisan mailchecker:setup --link-stats=daily` (or `hourly`) has the
Mail Checker send each link's clicks to your webhook, which keeps the rows up to date.
From the command line: `php artisan mailchecker:shorten "https://example.com/offer?id=1" [--reference=sms-42]`.

More: [references and unique links, QR codes, every statistic, changing and deleting](docs/links.md).

## Verification

```php
Mailcheck::idNumber('8001015009087');                     // a South African ID: date of birth, sex, citizenship
Mailcheck::iban('RO49 AAAA 1B31 0075 9384 0000');          // country, bank code, SEPA; Romanian bank names
Mailcheck::mrz(image: '/path/to/passport.jpg');            // a passport's or ID card's MRZ, from text or a photo
Mailcheck::drivingLicence(barcode: $bytesFromAScanner);   // a South African licence, with the portrait
Mailcheck::addWorkingDays('ZA', '2026-12-18', 5);          // '2026-12-28', holidays known
```

Rules that check without a call: `new IdNumber('za_id')`, `new Iban`, `new SouthAfricanBankAccount('branch_code')`,
`new Mrz`.

More: [every type and field, photos, holidays, the rules](docs/verification.md).

## Webshots

```php
$url = Mailcheck::webshotUrl('https://example.com/');                       // a JPEG of the browser window
$shot = Mailcheck::webshot('https://example.com/', ['full_page' => true, 'thumbnail_width' => 300, 'format' => 'png']);
$pdf = Mailcheck::webshotOfHtml($invoiceHtml, ['format' => 'pdf', 'paper' => 'a4']);
$pdf['image_url']; $pdf['pages'];
$account = Mailcheck::webshotOfCurl($copyAsCurlFromTheBrowser);              // a page behind a login
$email = Mailcheck::webshotOfEmail($eml, ['views' => [['width' => 375, 'color_scheme' => 'dark']]]);
$watch = Mailcheck::watchPage('https://example.com/pricing');               // webshot.changed when it changes
```

Taken by Chromium on the Mail Checker in a few seconds; the files are public, under names nobody can guess, and
kept 90 days. The same page and options are reused for an hour (`max_age`). A page that can't be opened comes back
with `status: failed` and the reason. From the command line: `php artisan mailchecker:webshot https://example.com/`.

More: [every option, logins, emails, watching a page, waiting and the webhook, failures](docs/webshots.md).

## Domain reports

```php
$report = Mailcheck::domainReport('example.com', webshot: true);
$report['findings'];   // [['key' => 'mail.dmarc_missing', 'level' => 'warning', 'message' => 'No DMARC record: …'], …]
```

More: [every part of the answer, waiting and the webhook](docs/domains.md).

## Testing your app

```php
use MailcheckerTools\Facades\Mailcheck;

$fake = Mailcheck::fake(['gone@example.com' => 'invalid', '*' => 'valid']);

// … code under test …

$fake->assertChecked('gone@example.com');
```

No HTTP is made. GeoIP, phone numbers, exchange rates, icons, short links, verification and webshots are faked
too, with `withGeoip()`, `withPhones()`, `withExchangeRates()`, `withIcons()`, `withLinks()`, `withDocuments()`,
`withHolidays()` and `withWebshots()` to set answers and an assertion for each.

More: [canned answers and assertions for every feature](docs/testing.md).

## Development

```bash
composer install
composer test      # PHPUnit (SQLite; MAILCHECKER_TEST_DB=mysql + DB_* for MySQL, tables prefixed mct_)
composer lint      # Pint
composer analyse   # PHPStan level 6
```

# Testing your app

`Mailcheck::fake()` replaces the client for the rest of the test: no HTTP is made, every feature answers with
canned results you can override, and assertions say what your code asked for.

* [Email checks](#email-checks)
* [GeoIP](#geoip)
* [Phone numbers](#phone-numbers)
* [Exchange rates](#exchange-rates)
* [Icons](#icons)
* [Short links](#short-links)
* [Webhooks](#webhooks)
* [Assertions](#assertions)

## Email checks

```php
use MailcheckerTools\Facades\Mailcheck;

$fake = Mailcheck::fake(['gone@example.com' => 'invalid', '*' => 'valid']);

// … code under test …

$fake->assertChecked('gone@example.com');
$fake->assertNothingChecked();
$fake->assertBatchChecked(100);
```

`checkNow()` and the validation rule get the canned results (`valid` when you give none). Give an array to set
the address flags too:

```php
Mailcheck::fake([
    'temp@mailinator.com' => ['result' => 'valid', 'disposable' => true],
    'jane@ymail.com' => ['catch_all' => true],          // unknown, reason accept_all
    'info@gamil.com' => ['result' => 'invalid', 'role' => true, 'did_you_mean' => 'info@gmail.com'],
]);
```

* Sync checks come back `completed` and final, with reason `accepted`, `rejected` or `greylisted`.
* Async and batch checks come back `queued` with no result, and stay that way: no webhook arrives. To test what
  happens when one does, give the row its answer yourself:

```php
$check = EmailCheck::request('someone@example.com');
$check->applyApiCheck(['id' => '01JTEST', 'state' => 'completed', 'result' => 'invalid', 'reason' => 'rejected', 'final' => true]);
// afterCheckCompleted() is queued (if your model has one) and EmailCheckCompleted is fired
```

* A reference used twice returns the first check with `created` false, as the platform does.

## GeoIP

Answers default to a located address (Cape Town, ZA); override fields per address, or throw:

```php
$fake = Mailcheck::fake()->withGeoip([
    '1.1.1.1' => ['city' => 'Cape Town', 'country_code' => 'ZA'],
    '10.0.0.1' => ['success' => false],
    '*' => new \MailcheckerTools\Client\MailcheckApiException('GeoIP lookup is temporarily unavailable.', 503),
]);

$fake->assertGeoipLookedUp('1.1.1.1');
$fake->assertNoGeoipLookups();
```

`FakeMailcheckClient::geoipAnswer($ip, $overrides)` gives the same `data` array on its own, for factories and
fixtures.

## Phone numbers

Numbers are read the way the Mail Checker reads them, for South Africa (the default country), the UK and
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

`FakeMailcheckClient::phoneAnswer($number, $country, $overrides)` gives the same `data` array on its own.

## Exchange rates

Rates default to round numbers (one EUR buys 0.8 GBP, 5 RON, 1.25 USD, 20 ZAR, so USD/ZAR is 16); set a pair
(the other direction is worked out), or throw:

```php
$fake = Mailcheck::fake()->withExchangeRates([
    'USD/ZAR' => 18.2,
    'EUR/RON' => new \MailcheckerTools\Client\MailcheckApiException('Exchange rates are temporarily unavailable.', 503),
]);

$fake->assertExchangeRateRequested('USD/ZAR');
$fake->assertNoExchangeRateRequests();
```

The other defaults, per EUR: 2 AUD, 1.6 CAD, 0.9375 CHF, 200 JPY, 12.5 SEK
(`FakeMailcheckClient::EUR_RATES`). `source` is `ecb`, or `bnr` when you ask for BNR's rates; `monthlyRate()`
answers with the same rates as a 21-day average (`complete` for a past month) and counts as a rate request.

## Icons

Icons get a URL on `https://icons.example.test`, the same for the same parameters, for the common slugs
(facebook, instagram, linkedin, x, youtube, wa, mail, website, mdiAccount, mdiEmailOutline, headersep) and the icons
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

* A slug named in `withIcons()` is known to the fake, so that is also how to add one of the 7,500 real slugs
  your code uses: `->withIcons(['mdiCartOutline' => []])`.
* `width` and `height` follow `size` (64), `format` follows the option, and `cached` is true the second time
  the same icon and options are drawn.
* `uploadIcon()` checks the slug and that the text is an SVG (422 otherwise); `deleteIcon()` of an unknown slug
  throws a 404.
* With [the icons table](icons.md#a-table-of-your-icons) on, the fake fills it like the real client: migrate it
  in your tests and assert on `GeneratedIcon` rows. `assertIconRendered()` counts every call your code made,
  answered from the table or not.

## Short links

Links are made on `https://short.example.test` (`FakeMailcheckClient::SHORT_URL`) and follow the Mail
Checker's rules: the same URL and reference give the same link (`existing` true from the second time, the
later end date kept), `unique` a new one each time. Override fields per destination URL, or throw:

```php
$fake = Mailcheck::fake()->withLinks([
    'https://example.com/offer' => ['short_url' => 'https://rw2.ro/Bc7dFgH', 'clicks' => 4, 'stats' => ['clicks' => 4, 'human_clicks' => 3]],
    '*' => new \MailcheckerTools\Client\MailcheckApiException('Short links are not set up on this server.', 503),
]);

$fake->assertShortened('https://example.com/offer');
$fake->assertShortened(fn (string $url, ?string $reference, array $request) => $reference === 'sms-42' && ! $request['unique']);
$fake->assertNothingShortened();
```

* A link's code is worked out from the URL and the reference, so `Mailcheck::shortUrl('https://example.com/a')`
  is the same short URL in every test run (`unique` links get other codes).
* A URL that doesn't start with `http://` or `https://`, has a user name or password, is over 2,048
  characters or points at the service (`short.example.test`, `rw2.ro`, the WeAnswer workers), a reference over
  100 characters and an end date that isn't in the future throw a 422, with the Mail Checker's messages
  ("The URL must start with http:// or https://.", …); `shortenMany()` then makes nothing, with the errors
  keyed `items.N.url`. `updateLink()` checks the same way: a `url` as for a new link, an `expires_at` in the
  future or null, a `disabled` that is `true` or `false`.
* `link($code)` answers with `stats` without clicks and a row per day of the period; `stats` given to
  `withLinks()` are merged into it. A link is `expired` once its end date has passed (travel in time to see
  it) and `disabled` after `updateLink($code, ['disabled' => true])`.
* `links()` filters and pages like the Mail Checker; `link()`, `updateLink()` and `deleteLink()` of an unknown
  code throw a 404. The links are in `$fake->links`, by code.
* With [the links table](links.md#a-table-of-your-links) on, the fake fills and reads it like the real client:
  assert on `ShortLink` rows. `assertShortened()` counts every call your code made, answered from the table or
  not. To test what you do with click statistics, post a signed `links.clicks` event as under
  [Webhooks](#webhooks) below, or fire `LinkClicksReported` yourself.

## Verification

ID numbers, IBANs, South African accounts and MRZ text are worked out with the same rules as the validation rules, so
the fake answers what the Mail Checker would. Licences answer a synthetic card; photos of passports, ID cards and ID
books throw a 422 (`reason` `mrz_not_found` or `barcode_not_found`) unless you give an answer; holidays are what you
set (weekends only otherwise).

```php
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Testing\FakeMailcheckClient;

$fake = Mailcheck::fake()
    ->withHolidays('ZA', 2026, ['2026-12-16', '2026-12-25', '2026-12-26'])
    ->withDocuments([
        'licence' => FakeMailcheckClient::licenceAnswer(),     // or your own answer, or an exception
        'mrz' => new MailcheckApiException('The machine-readable zone could not be read reliably.', 422, reason: 'mrz_unreadable'),
    ]);

Mailcheck::idNumber('8001015009087')['valid'];                 // true, worked out locally
Mailcheck::addWorkingDays('ZA', '2026-12-24', 1);               // "2026-12-28"

$fake->assertVerified('id_number', '8001015009087');
$fake->assertVerified('mrz', times: 0);
```

More: [verification](verification.md#testing).

## Webshots

Every page is answered with a completed JPEG of the window (or the format asked for), kept for `getWebshot()`,
`webshots()` and `deleteWebshot()`. `withWebshots()` gives other answers by URL (`'html'` for HTML sent, `'*'` for
the rest): fields over the default, or an exception to throw.

```php
$fake = Mailcheck::fake()->withWebshots([
    'https://slow.example/' => ['status' => 'failed', 'error' => ['code' => 'timeout', 'message' => 'The page did not answer in time.']],
]);

Mailcheck::webshotUrl('https://example.com/');    // "https://webshots.example/webshots/….jpg"

$fake->assertWebshotTaken('https://example.com/');
$fake->assertNoWebshotsTaken();

Mailcheck::watchPage('https://example.com/pricing');
$fake->assertPageWatched('https://example.com/pricing');
$fake->assertNoPagesWatched();
```

`webshotOfCurl()` is answered by the curl's URL, `webshotOfEmail()` by `'email'`; watched pages are kept for
`webshotWatches()`, `getWebshotWatch()`, `updateWebshotWatch()` and `deleteWebshotWatch()`.

More: [webshots](webshots.md#testing).

## Webhooks

`Mailcheck::webhook()` answers with the secret `whsec_fake` and the event types, `updateWebhook()` keeps
what you set (and makes a new secret when asked to rotate), and `testWebhook()` always succeeds.

To test your own handling of an incoming webhook, post a signed event to the route:

```php
config(['mailchecker.webhook.secret' => 'whsec_test']);
$body = json_encode(['id' => '01JEVENT', 'type' => 'check.completed', 'data' => [
    'id' => '01JTEST', 'email' => 'someone@example.com', 'reference' => (string) Str::uuid(),
    'state' => 'completed', 'result' => 'valid', 'reason' => 'accepted', 'final' => true,
]]);

$this->call('POST', '/mailchecker/webhook', [], [], [], [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_MAILCHECK_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_test'),
    'HTTP_X_MAILCHECK_TIMESTAMP' => (string) time(),
], $body)->assertOk()->assertJson(['result' => 'created']);
```

## Assertions

| Assertion | The callback gets |
|---|---|
| `assertChecked($email)`, `assertNothingChecked()`, `assertBatchChecked($size)` | the check (array) |
| `assertGeoipLookedUp($ip)`, `assertNoGeoipLookups()` | the address |
| `assertPhoneChecked($number)`, `assertNoPhoneChecks()` | the number and the country |
| `assertExchangeRateRequested('USD/ZAR')`, `assertNoExchangeRateRequests()` | the pair, as `"FROM/TO"` |
| `assertIconRendered($icon)`, `assertNoIconRenders()`, `assertIconUploaded($slug)` | the icon and its options |
| `assertShortened($url)`, `assertNothingShortened()` | the URL, the reference and the request (`url`, `reference`, `expires_at`, `unique`) |
| `assertVerified($kind, $input)`, `assertNothingVerified()` | the input: the number, IBAN, MRZ text or file path |

* Each takes a value or a callback, and a second argument for how many times: `$fake->assertChecked('a@example.com', 2)`.
  Without a first argument it asserts that anything at all was asked.
* What was asked is also there to read: `$fake->checks`, `$fake->batches`, `$fake->geoipLookups`,
  `$fake->phoneChecks`, `$fake->exchangeRateRequests`, `$fake->iconRenders`, `$fake->shortened`, `$fake->verifications`.

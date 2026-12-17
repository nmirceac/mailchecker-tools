# Phone numbers

Whether a phone number is valid, how to write, store and dial it, its country and type, and its network. For
South African numbers the network is the one serving the number **now**, from the number portability
database, with whether it was ported.

Token ability: `phone:check`.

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

## The answer

A South African mobile that moved from Vodacom to MTN:

```json
{
  "data": {
    "number": "079 477 0100",
    "valid": true,
    "reason": null,
    "e164": "+27794770100",
    "international": "+27 79 477 0100",
    "national": "079 477 0100",
    "dial": "0794770100",
    "extension": null,
    "country": {"iso": "ZA", "iso3": "ZAF", "name": "South Africa", "calling_code": "27"},
    "type": "mobile",
    "location": "South Africa",
    "time_zones": ["Africa/Johannesburg"],
    "network": {
      "original": "Vodacom",
      "current": "MTN",
      "serviced_by": "MTN/MTNSP",
      "ported": true,
      "checked_at": "2026-12-17T08:15:02Z"
    }
  },
  "default_country": "ZA",
  "network_lookup": "fetched"
}
```

| Field | |
|---|---|
| `number` | as you gave it |
| `e164` | the one to store and compare: one spelling per number |
| `international`, `national` | for showing |
| `dial` | what to dial from the default country: national for its own numbers, with the international prefix for others |
| `type` | `mobile`, `fixed_line`, `toll_free`, `voip`, `uan`, … |
| `location` | a country, or a city for some fixed lines |
| `network.original` | who the number range was given to |
| `network.current`, `network.ported`, `network.serviced_by`, `network.checked_at` | South African numbers: see below |

## How numbers are read

* The way people write them: `082 123 4567`, `+27 (0) 82 123 4567`, `0027…`, `27…`.
* A number without a country code is read as a number of the country you name, else of the application's
  default country (set on the application in the portal), else South Africa's; `default_country` says which.

## Invalid numbers

An invalid number is an answer, not an error: `valid` is false and `reason` says why. The formats, type,
location and network are then null; `country` is the country it was read as, if any.

| `reason` | |
|---|---|
| `not_a_number` | no digits to read |
| `invalid_country_code` | the country code doesn't exist |
| `too_short`, `too_long` | for its country |
| `invalid_length` | a length no number of its country has |
| `invalid` | the right length, but not a number range in use |

## Networks and porting

* **South African numbers** are looked up in the number portability database: `network.current` is the
  network serving the number now, `network.ported` whether it moved from the network its range was given to,
  `network.serviced_by` the database's own words (`MTN/MTNSP`) and `network.checked_at` when it was asked.
* The Mail Checker reuses an answer for 90 days (and keeps each number's history). `network_lookup` says where
  the network fields came from:

| `network_lookup` | |
|---|---|
| `fetched` | asked now |
| `cached` | from an answer of the last 90 days |
| `stale` | the database couldn't be reached: an older answer |
| `unavailable` | it couldn't be reached and nothing is kept: `current`, `ported` and `serviced_by` are null |
| `skipped` | not looked up: not a valid South African number |

* **Other numbers** get the range holder only (`network.original`), and `network_lookup` is `skipped`.
* Only a few numbers a minute are looked up in the portability database. When many new numbers are checked at
  once, some are answered without it; check `network_lookup` before relying on `network.current`.

## Errors and limits

* A missing number or an unknown country throws a `MailcheckApiException` with status 422.
* Checks count towards the application's per-minute limit. Timeout: `MAILCHECKER_API_TIMEOUT` (10 s; the Mail
  Checker answers within a few seconds even when it asks the portability database).
* Answers are not kept in your cache: store what you need (`e164`, the network) with your record.

## Command line

```bash
php artisan mailchecker:phone "082 123 4567"
php artisan mailchecker:phone "0721 234 567" --country=RO
```

Prints one line per field (`country.iso`, `network.current`, …), then the default country and where the
network came from.

## In your tests

`Mailcheck::fake()` reads numbers the way the Mail Checker does, without HTTP: see
[Testing](testing.md#phone-numbers).

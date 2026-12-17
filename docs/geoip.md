# GeoIP lookups

Where an IPv4 or IPv6 address is: country, region, city, time zone, and who runs the network (ISP and ASN).
Useful for pre-filling a country, flagging sign-ups from unexpected places, or showing "last signed in from".

Token ability: `geoip:lookup`.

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

## The answer

`data` is [geoiplookup.io](https://geoiplookup.io)'s answer as the Mail Checker returns it. Its shape, with the
values `Mailcheck::fake()` gives:

```json
{
  "data": {
    "ip": "196.25.1.1",
    "isp": "Fake Telecom",
    "org": "Fake Telecom",
    "hostname": "",
    "latitude": -33.9249,
    "longitude": 18.4241,
    "postal_code": "",
    "city": "Cape Town",
    "country_code": "ZA",
    "country_name": "South Africa",
    "continent_code": "AF",
    "continent_name": "Africa",
    "region": "Western Cape",
    "district": "",
    "timezone_name": "Africa/Johannesburg",
    "connection_type": "Corporate",
    "asn_number": 64500,
    "asn_org": "Fake Telecom",
    "asn": "AS64500 - Fake Telecom",
    "currency_code": "ZAR",
    "currency_name": "South African Rand",
    "language_code": "en",
    "language_name": "English",
    "success": true,
    "premium": false
  },
  "cached": false,
  "stale": false,
  "fetched_at": "2026-12-17T08:15:02Z"
}
```

* **Check `success` first.** An address with no known location answers with `success` false and empty
  fields; it is an answer, not an error.
* **Private and reserved addresses** (`10.…`, `192.168.…`, `127.0.0.1`, `::1`, …) are answered at once, without
  a lookup: `success` is false and `fetched_at` is null.

## How fresh an answer is

* The Mail Checker keeps an answer with a location for 30 days, and one without for 24 hours (`cached` is true
  when yours came from there).
* While geoiplookup.io can't be reached, an older answer is returned with `stale` true.
* Answers with a location are also kept in your default cache for a day (`MAILCHECKER_GEOIP_CACHE_MINUTES`,
  0 = off), so repeated lookups of an address make no call. Stale answers and answers without a location are
  not kept.

## Errors and limits

* An invalid address throws a `MailcheckApiException` with status 422.
* While geoiplookup.io is unavailable and nothing is stored it throws with status 503 (`isRetryable()` is
  true).
* Lookups count towards the application's per-minute limit. Timeout: `MAILCHECKER_GEOIP_TIMEOUT` (10 s).

## Command line

```bash
php artisan mailchecker:geoip 81.196.40.181
```

Prints one line per field, then where the answer came from: `fetched now`, `cached by the Mail Checker,
fetched …`, `stale (geoiplookup.io unreachable), fetched …` or `private or reserved address (no lookup)`.

## In your tests

`Mailcheck::fake()` answers lookups without HTTP: see [Testing](testing.md#geoip).

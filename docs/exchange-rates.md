# Exchange rates

Daily exchange rates between AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD and ZAR, for today or any past day,
in any direction. One rate per pair per day, the same for everyone who asks, so invoices and reports agree.

Token ability: `forex:read`.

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

## The answer

```json
{
  "from": "ZAR",
  "to": "USD",
  "date": "2026-11-24",
  "rate": 0.0547,
  "cached": true,
  "stale": false,
  "fetched_at": "2026-11-24T08:00:04Z"
}
```

* `rate` is how many `to` one `from` buys. The same currency is 1.
* `convert()` multiplies and doesn't round: round to the currency's decimals yourself (`round($usd, 2)`; JPY
  has none).
* Always store `date` with an amount you converted: it says which day's rate was used.

## Which rate you get

* The Mail Checker fixes each day's rate once, at 08:00 UTC (10:00 SAST), from the live market, and keeps it
  all day. After midnight UTC that day's rate is replaced by its official close.
* Before 08:00 UTC, "today" is answered with the previous day's rate (`date` says which day).
* A past day the Mail Checker doesn't have yet is fetched on the first request and kept for good.
* If today's rates can't be fetched, the latest earlier day's are returned (up to a week old) with `stale`
  true.
* Answers that aren't stale are also kept in your default cache for an hour
  (`MAILCHECKER_FOREX_CACHE_MINUTES`, 0 = off), so a "today" answer can be the previous day's for up to that
  long after the 08:00 UTC fix.

## Errors and limits

* An unsupported currency or a bad date (future, before 1999, not `Y-m-d`) throws a `MailcheckApiException`
  with status 422.
* While Fixer is unavailable and nothing is stored it throws with status 503 (`isRetryable()` is true).
* Requests count towards the application's per-minute limit. Timeout: `MAILCHECKER_FOREX_TIMEOUT` (10 s).

## Command line

```bash
php artisan mailchecker:forex ZAR USD 1500
php artisan mailchecker:forex USD ZAR 100 --date=2025-06-30
```

```
  100 USD = 1825 ZAR on 2025-06-30
  stored by the Mail Checker, fetched 2025-07-01T00:05:12Z
```

## In your tests

`Mailcheck::fake()` answers with round numbers, without HTTP: see [Testing](testing.md#exchange-rates).

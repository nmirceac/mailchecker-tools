# Exchange rates

Daily exchange rates between AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD and ZAR, for today or any past day,
in any direction. One rate per pair per day, the same for everyone who asks, so invoices and reports agree. Also
the National Bank of Romania's official rates, and monthly averages.

Token ability: `forex:read`.

```php
use MailcheckerTools\Facades\Mailcheck;

$rate = Mailcheck::exchangeRate('ZAR', 'USD');                // today
$rate = Mailcheck::exchangeRate('ZAR', 'USD', '2025-06-30');  // or a past day (string or DateTimeInterface)

$rate['rate'];         // 0.0547…: how many USD one ZAR buys
$rate['date'];         // "2026-11-24": the UTC day of the rate
$rate['stale'];        // today's rates weren't available: an earlier day's (see date)
$rate['fetched_at'];   // when the Mail Checker got it (null for the same currency)
$rate['source'];       // "ecb", "fixer" or "bnr" (null for the same currency)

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
  "fetched_at": "2026-11-24T08:00:04Z",
  "source": "fixer"
}
```

* `rate` is how many `to` one `from` buys. The same currency is 1.
* `convert()` multiplies and doesn't round: round to the currency's decimals yourself (`round($usd, 2)`; JPY
  has none).
* Always store `date` with an amount you converted: it says which day's rate was used.

## Which rate you get

* The Mail Checker fixes each day's rate once, at 08:00 UTC (10:00 SAST), from the live market (Fixer), and
  keeps it all day. After midnight UTC that day's rate is replaced by its close: the European Central Bank's
  reference rate on a business day (`source` `ecb`), Fixer's close on a weekend or an ECB holiday (`fixer`).
  Every business day since 1999 is the ECB's.
* Before 08:00 UTC, "today" is answered with the previous day's rate (`date` says which day).
* A past day the Mail Checker doesn't have yet is fetched on the first request and kept for good.
* If today's rates can't be fetched, the latest earlier day's are returned (up to a week old) with `stale`
  true.
* Answers that aren't stale are also kept in your default cache for an hour
  (`MAILCHECKER_FOREX_CACHE_MINUTES`, 0 = off), so a "today" answer can be the previous day's for up to that
  long after the 08:00 UTC fix.

## BNR's official rates

```php
$rate = Mailcheck::exchangeRate('EUR', 'RON', '2026-12-13', 'bnr');

$rate['date'];         // "2026-12-11": BNR publishes no rates on weekends and Romanian holidays
$rate['rate'];         // 5.3496
$rate['source'];       // "bnr"
```

* The rate the National Bank of Romania published on that day, or on the newest banking day before it (up to
  10 days back). BNR publishes shortly after 13:00 Bucharest time; before that, today is answered with the
  previous banking day's rate.
* For a Romanian invoice, ask for the day before the invoice's date: you get the rate BNR published on the
  banking day before it.
* Any pair of the supported currencies: a pair without RON is worked out through RON (USD/ZAR = RON per USD ÷
  RON per ZAR). BNR publishes 4 decimals.
* From 2005-01-03 (ZAR from 2009-03-02); a day BNR has no rate for throws 422.

## Monthly averages

```php
$avg = Mailcheck::monthlyRate('USD', 'ZAR', '2026-11');          // or a DateTimeInterface in that month
$avg = Mailcheck::monthlyRate('EUR', 'RON', '2026-11', 'bnr');   // BNR's

$avg['rate'];          // 16.9862: the mean of the month's daily rates
$avg['days'];          // 21: the weekdays averaged (BNR: its banking days)
$avg['complete'];      // false for the current month: the average so far
$avg['source'];        // "ecb", "fixer", "mixed" (both in one month) or "bnr"
```

* Weekends are left out, as in the ECB's own monthly averages. The mean is of the rates in the direction you
  ask (ZAR/USD is the mean of the daily ZAR/USD rates, not 1 ÷ the USD/ZAR average).
* Complete months are kept in your default cache like daily rates; the current month isn't.
* A future month, one before 1999 (BNR: 2005), or one without a stored rate throws 422.

## Errors and limits

* An unsupported currency or source, or a bad date (future, before 1999, not `Y-m-d`) throws a
  `MailcheckApiException` with status 422.
* While the rates can't be had (Fixer unavailable, or BNR's daily fetch behind) and nothing is stored it throws
  with status 503 (`isRetryable()` is true).
* Requests count towards the application's per-minute limit. Timeout: `MAILCHECKER_FOREX_TIMEOUT` (10 s).

## Command line

```bash
php artisan mailchecker:forex ZAR USD 1500
php artisan mailchecker:forex USD ZAR 100 --date=2025-06-30
php artisan mailchecker:forex EUR RON 100 --date=2026-12-13 --source=bnr
php artisan mailchecker:forex USD ZAR --month=2026-11
```

```
  100 USD = 1825 ZAR on 2025-06-30
  stored by the Mail Checker (ECB), fetched 2025-07-01T00:05:12Z
```

## In your tests

`Mailcheck::fake()` answers with round numbers, without HTTP: see [Testing](testing.md#exchange-rates).

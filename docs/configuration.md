# Configuration

Most apps need one line in `.env`, the token. This page has everything else: the servers and how calls fail
over between them, timeouts, limits, errors, and every setting.

* [The token and its abilities](#the-token-and-its-abilities)
* [The Mail Checker's servers](#the-mail-checkers-servers)
* [Timeouts](#timeouts)
* [Limits](#limits)
* [Errors](#errors)
* [`mailchecker:setup`](#mailcheckersetup)
* [Settings](#settings)
* [Commands](#commands)

## The token and its abilities

Ask for an application and a token in the Mail Checker portal (**Applications → API**):

```dotenv
MAILCHECKER_API_TOKEN=12|mc_…
```

| Ability | For |
|---|---|
| `checks:run` | [checking addresses](checks.md) |
| `checks:read` | reading checks back (`getCheck()`, `checks()`, `mailchecker:sync`) |
| `webhook:manage` | [the webhook](webhooks.md) (`mailchecker:setup`) |
| `geoip:lookup` | [GeoIP lookups](geoip.md) |
| `phone:check` | [phone numbers](phone.md) |
| `forex:read` | [exchange rates](exchange-rates.md) |
| `icons:render` | drawing and listing [icons](icons.md) |
| `icons:manage` | uploading your own icons |
| `links:create` | making [short links](links.md) |
| `links:read` | listing links and reading their clicks |
| `links:manage` | changing and deleting links |
| `verify:check` | [verification](verification.md): ID numbers, bank accounts, documents, holidays |
| `webshots:take` | [webshots](webshots.md): take, list, read and delete them |

A call without its ability fails with status 403. The token works on every worker.

## The Mail Checker's servers

By default the package uses the WeAnswer workers `ck1.weanswer.it` and `ck2.weanswer.it`
(`https://<host>/api/v2`). Set `MAILCHECKER_HOSTS` only to use other servers (a port, or `http://` for a local
Mail Checker, can be given):

```dotenv
MAILCHECKER_HOSTS=ck1.weanswer.it,ck2.weanswer.it   # the default
MAILCHECKER_API_SPREAD=true    # the default: each call starts at a random worker; false = in order (primary first)
```

How a call fails over:

| What happened | What the client does |
|---|---|
| a worker can't be reached, or answers 5xx | goes straight to the next worker; each is asked once per call |
| a worker couldn't be reached, or answered 502, 503 or 504 | it is asked last for the next minute |
| 429 (rate limit) | waits and retries on the same worker, up to `MAILCHECKER_API_RETRIES` times: the limit is the same on all of them |
| another 4xx | fails at once |

With two workers that is the first, then the second, then the call fails (and `DeliverableEmail` lets the value
through, unless `failOpen` is false). Every check carries a reference, so a check retried on another worker
isn't made twice. With a single host, connection errors and 5xx are retried on it `MAILCHECKER_API_RETRIES`
times.

To talk to one worker, or to see which are configured:

```php
use MailcheckerTools\Client\MailcheckClient;

$client = app(MailcheckClient::class);
$client->urls();                                   // ['https://ck1.weanswer.it/api/v2', 'https://ck2.weanswer.it/api/v2']
$client->forHost('ck2.weanswer.it')->webhook();    // this call goes to ck2 only
```

## Timeouts

A worker gets 1 s to accept the connection (`MAILCHECKER_API_CONNECT_TIMEOUT`, DNS and TLS included) and 10 s
for the whole request (`MAILCHECKER_API_TIMEOUT`). A check usually takes 3–4 s; the platform allows itself up
to 45 s for slow mail servers, but none of the first few hundred checks took over 7 s. If one takes longer
than 10 s, the call goes to the other worker, which returns the unanswered check at once (same reference);
the platform still finishes it, so the next check of that address answers from its cache.

With two workers a failure is known within about 2 s when both are unreachable, and within about 20 s when
both accept the connection and then hang.

## Limits

* Each application has a per-minute limit, 600 unless changed in the portal. Every call counts, whatever it
  is for; checks also count addresses (a batch of 100 uses 100), while a batch of 100 short links is one call.
  The count is shared by the workers.
* Over it, the answer is 429 with `Retry-After`. The client retries a few times with a short wait; a job that
  still fails is retried by your queue.
* Answers kept in your cache (GeoIP, exchange rates, icon URLs, the validation rule) make no call.

## Errors

Every failed call throws `MailcheckerTools\Client\MailcheckApiException`:

```php
use MailcheckerTools\Client\MailcheckApiException;

try {
    $geo = Mailcheck::geoip($ip);
} catch (MailcheckApiException $e) {
    $e->status;          // 422, 429, 503, … or 0 when no worker could be reached
    $e->getMessage();    // the Mail Checker's message
    $e->errors;          // ['ip' => ['…']] for a 422, else []
    $e->isRetryable();   // true for 0, 429 and 5xx: worth trying again later
}
```

| Status | |
|---|---|
| 0 | no worker could be reached ("Could not reach the Mail Checker: …") |
| 401 | no token, or one that isn't valid |
| 403 | the token doesn't have the ability, or the application is suspended |
| 404 | no such check, or icon or short link of yours |
| 422 | a value was refused; `errors` says which |
| 429 | over the per-minute limit |
| 503 | the Mail Checker can't answer right now (its own source is down and nothing is stored) |

A missing token or an empty host list throws before any call is made (401 and 400).

## `mailchecker:setup`

```bash
php artisan mailchecker:setup --write-env
```

1. Checks the token on each host (it fails if one can't be reached; calls go to the others meanwhile).
2. Registers this app's webhook URL (`/mailchecker/webhook`; `--url=` to use another).
3. Writes `MAILCHECKER_WEBHOOK_SECRET` to `.env` (with `--write-env`; without it, prints the line to add). If
   your configuration is cached, run `php artisan config:cache` afterwards.
4. Sends a test event to the URL (`--skip-test` to leave that out, e.g. before the app is reachable).

Run it again whenever the app's URL changes; it is safe to repeat.

## Settings

Everything can be set in `.env`. To change what has no variable (the route's name and middleware), publish
the config: `php artisan vendor:publish --tag=mailchecker-tools-config`.

| `.env` | Default | |
|---|---|---|
| `MAILCHECKER_API_TOKEN` | | the application's token |
| `MAILCHECKER_HOSTS` | `ck1.weanswer.it,ck2.weanswer.it` | the workers, separated by commas |
| `MAILCHECKER_API_SPREAD` | `true` | start each call at a random worker |
| `MAILCHECKER_API_TIMEOUT` | 10 | seconds for a whole request |
| `MAILCHECKER_API_CONNECT_TIMEOUT` | 1 | seconds to connect |
| `MAILCHECKER_API_RETRIES` | 2 | retries of a 429 (and of everything, with one host) |
| `MAILCHECKER_WEBHOOK_SECRET` | | the signing secret (`mailchecker:setup --write-env`) |
| `MAILCHECKER_WEBHOOK_ROUTE` | `true` | register the webhook route |
| `MAILCHECKER_WEBHOOK_PATH` | `mailchecker/webhook` | its path |
| `MAILCHECKER_WEBHOOK_TOLERANCE` | 300 | seconds a webhook's timestamp may be off; 0 = don't check |
| `MAILCHECKER_WEBHOOK_DEDUPE_TTL` | 86400 | seconds an event id is remembered |
| `MAILCHECKER_CHECK_MODEL` | `App\Models\EmailCheck` | your model (it must extend the package's) |
| `MAILCHECKER_CHECKS_TABLE` | `mailchecker_checks` | its table (set before migrating) |
| `MAILCHECKER_CHECKS_CONNECTION` | your default | its database connection |
| `MAILCHECKER_QUEUE_CONNECTION` | your default | the queue connection of the package's jobs |
| `MAILCHECKER_QUEUE` | your default | their queue name |
| `MAILCHECKER_RULE_CACHE_MINUTES` | 1440 | how long `DeliverableEmail` keeps a result; 0 = off |
| `MAILCHECKER_RULE_ALLOW_UNKNOWN` | `true` | `unknown` passes validation |
| `MAILCHECKER_RULE_ALLOW_DISPOSABLE` | `true` | throwaway addresses pass validation |
| `MAILCHECKER_RULE_FAIL_OPEN` | `true` | the value passes when the Mail Checker can't be reached |
| `MAILCHECKER_GEOIP_TIMEOUT` | 10 | seconds |
| `MAILCHECKER_GEOIP_CACHE_MINUTES` | 1440 | how long located addresses are kept in your cache; 0 = off |
| `MAILCHECKER_FOREX_TIMEOUT` | 10 | seconds |
| `MAILCHECKER_FOREX_CACHE_MINUTES` | 60 | how long rates are kept in your cache; 0 = off |
| `MAILCHECKER_ICONS_CACHE_MINUTES` | 43200 | how long icon URLs are kept in your cache (30 days); 0 = off |
| `MAILCHECKER_ICONS_STORE` | `false` | keep icons in [a table of your own](icons.md#a-table-of-your-icons) instead of the cache |
| `MAILCHECKER_ICONS_COUNT_USES` | `true` | count how often each stored icon is used |
| `MAILCHECKER_ICONS_TABLE` | `mailchecker_icons` | its table (set before migrating) |
| `MAILCHECKER_ICONS_CONNECTION` | your default | its database connection |
| `MAILCHECKER_LINKS_STORE` | `false` | keep short links in [a table of your own](links.md#a-table-of-your-links) |
| `MAILCHECKER_HOLIDAYS_CACHE_DAYS` | `30` | how long a country's holidays for a year are kept ([holidays](verification.md#holidays-and-working-days)) |
| `MAILCHECKER_LINKS_TABLE` | `mailchecker_links` | its table (set before migrating) |
| `MAILCHECKER_LINKS_CONNECTION` | your default | its database connection |

The caches use your app's default cache store, under keys starting with `mailchecker-tools:`.

## Commands

| Command | |
|---|---|
| `mailchecker:setup [--url=] [--write-env] [--skip-test] [--link-stats=daily\|hourly\|off]` | check the token, register and test the webhook, switch [click statistics](webhooks.md#click-statistics-of-short-links) on or off |
| `mailchecker:check {email} [--async] [--force]` | [check an address](checks.md#commands) and store it |
| `mailchecker:sync [--days=3] [--limit=500]` | [re-submit stuck checks, refresh unfinished ones](checks.md#commands) |
| `mailchecker:geoip {ip}` | [look up an address](geoip.md#command-line) |
| `mailchecker:phone {number} [--country=]` | [check a phone number](phone.md#command-line) |
| `mailchecker:forex {from} {to} [amount] [--date=]` | [show a rate or convert](exchange-rates.md#command-line) |
| `mailchecker:icon {icon} [--shape=] [--size=] …` | [draw an icon](icons.md#command-line) |
| `mailchecker:shorten {url} [--reference=] [--expires=] [--unique]` | [make a short link](links.md#command-line) |
| `mailchecker:webshot {url} [--format=] [--width=] [--height=] [--full-page] [--scale=] [--thumbnail=] [--fresh]` | [take a webshot](webshots.md#command-line) |
| `mailchecker:sync-links [--state=]` | [copy the application's links and clicks into your links table](links.md#a-table-of-your-links) |

# Short links

One call turns a long URL into a short one on `rw2.ro`, such as `https://rw2.ro/Bc7dFgH`. The short URL
redirects to yours and counts each click, so you can see how many people opened it, when, from which country
and on what device. It is made for text messages (where every character counts), printed material (each link
has a QR code) and emails.

```php
use MailcheckerTools\Facades\Mailcheck;

$short = Mailcheck::shortUrl('https://example.com/offer?id=1');
// https://rw2.ro/Bc7dFgH
```

* [Making a link](#making-a-link)
* [The same link again](#the-same-link-again)
* [Many at once](#many-at-once)
* [What a short URL does](#what-a-short-url-does)
* [QR codes](#qr-codes)
* [Clicks](#clicks)
* [Finding links](#finding-links)
* [Changing and deleting](#changing-and-deleting)
* [Errors and limits](#errors-and-limits)
* [Command line](#command-line)

Token abilities: `links:create` to make links and `links:read` to list and read them (every token has both),
`links:manage` to change and delete them (ticked per token in the portal).

## Making a link

```php
$short = Mailcheck::shortUrl($url);                                    // it never ends
$short = Mailcheck::shortUrl($url, reference: 'sms-42');               // with your own id
$short = Mailcheck::shortUrl($url, expiresAt: now()->addMonth());      // it stops working after a month
$short = Mailcheck::shortUrl($url, unique: true);                      // a new link every time
```

| Argument | | |
|---|---|---|
| `$url` | where the link goes | starts with `http://` or `https://`, at most 2,048 characters, without a user name and password, and not pointing at the Mail Checker itself (a short link, say) |
| `$reference` | your own id for the link: a message, a campaign, a customer | at most 100 characters; you can list links by it later |
| `$expiresAt` | when the link stops working | a `DateTimeInterface` or a string, in the future; left out, the link never ends |
| `$unique` | make a new link even when this URL and reference already have one | `false` |

A `DateTimeInterface` is sent in UTC. A string is sent as you wrote it, and one without a time zone is read
as UTC (`2027-01-31 20:00` is 22:00 in Johannesburg): write the time zone to be sure (`2027-01-31T20:00:00Z`,
`2027-01-31T22:00:00+02:00`).

`Mailcheck::shortUrl()` returns the short URL. `Mailcheck::shorten()` takes the same arguments and returns the
whole link:

```php
$link = Mailcheck::shorten('https://example.com/offer?id=1', 'sms-42', '2027-01-31T20:00:00Z');
```

```json
{
  "code": "Bc7dFgH",
  "short_url": "https://rw2.ro/Bc7dFgH",
  "url": "https://example.com/offer?id=1",
  "reference": "sms-42",
  "state": "active",
  "expires_at": "2027-01-31T20:00:00Z",
  "created_at": "2026-12-17T10:00:00Z",
  "clicks": 0,
  "human_clicks": 0,
  "qr_clicks": 0,
  "last_clicked_at": null,
  "qr": {
    "svg": "https://rw2.ro/qr/Bc7dFgH.svg",
    "png": "https://rw2.ro/qr/Bc7dFgH-300.png"
  },
  "existing": false
}
```

* `code` is what the other calls take (`link()`, `updateLink()`, `deleteLink()`): store it, or the reference.
* `state` is `active`, `expired` (its end date has passed) or `disabled` (switched off with `updateLink()`).
* `clicks` counts every request for the short URL; `human_clicks` leaves out programs (see [Clicks](#clicks));
  `qr_clicks` are the people among them who came through the link's QR code.
* `existing` is true when your application already had this link (see below).

## The same link again

**The same URL and reference always give the same link.** Asking again doesn't make a second one: you get the
link you had, with `existing` true and its clicks so far. So there is nothing to store before you send, a retry
is safe, and the package keeps nothing in your cache (it can keep the links in [a table of your
own](#a-table-of-your-links), which then answers without a call).

* The reference is part of what makes a link the same: the same URL with another reference (or with none) is
  another link, with its own clicks. Use it to tell apart where a link was used.
* Asking again can only make a link last longer. If the new call gives a later end date, the link gets it; if
  it gives none, the link never ends; an earlier date changes nothing. To shorten a link's life, use
  [`updateLink()`](#changing-and-deleting).
* `unique: true` always makes a new link, whatever the application already has.
* **Retries.** A call that fails on one worker is sent to the other (see
  [Configuration](configuration.md#the-mail-checkers-servers)). For a normal call that is safe: the second
  worker returns the same link. A `unique: true` call is the exception: if the first worker made the link and
  then timed out, the second makes another, and the first is left over (unused, in `links()`). Where that
  matters, use a reference per link instead of `unique`.

To know who clicked, give each recipient their own link. A reference per recipient does it, and is safe to
repeat (a second run of the loop gets the same links back); `unique: true` does it without one:

```php
foreach ($recipients as $recipient) {
    $short = Mailcheck::shortUrl($url, "campaign-7-{$recipient->id}");
}
```

## Many at once

```php
$links = Mailcheck::shortenMany([
    'https://example.com/a',                                                       // a URL
    ['url' => 'https://example.com/b', 'reference' => 'sms-43'],                   // or the arguments by name
    ['url' => 'https://example.com/c', 'expires_at' => now()->addWeek(), 'unique' => true],
]);

$links[1]['short_url'];   // https://rw2.ro/…
$links[1]['existing'];    // true: the application already had it
```

* The links come back in the order you gave the items, each as in `shorten()`, with `existing`.
* A call takes 100 items; longer lists are sent in calls of 100.
* **A call makes nothing unless every item in it is valid.** The exception's `errors` say which, counted from
  the start of your list: `['items.104.url' => ['…']]`. With more than 100 items, the calls before the one
  that failed have made their links; sending the list again returns those (unless they were `unique`).

## What a short URL does

* `https://rw2.ro/<code>` answers with a redirect (302) to your URL and counts the click.
* The code is 7 characters and **case-sensitive**: `Bc7dFgH` and `bc7dfgh` are different links. Don't
  lower-case short URLs.
* A link that is unknown, expired, disabled or deleted shows a "link not found" page instead.
* The short URL is public: anyone who has it can follow it. It needs no token, and opening it doesn't count
  towards your application's API limit.

## QR codes

Every link has a QR code, as two public image URLs:

```php
$link = Mailcheck::shorten('https://example.com/menu', 'table-12');

$link['qr']['svg'];   // https://rw2.ro/qr/Bc7dFgH.svg       scales to any size: the one for print
$link['qr']['png'];   // https://rw2.ro/qr/Bc7dFgH-300.png   300 pixels wide: for emails and documents
```

* **A bigger PNG:** replace the number in the URL with `600` or `1200`
  (`https://rw2.ro/qr/Bc7dFgH-600.png`). Those three sizes are the only ones: any other is a 404.

```php
$large = str_replace('-300.png', '-1200.png', $link['qr']['png']);
```

* **Scans are counted apart.** The code holds a URL of the same link that counts the opening as a QR scan, so
  [`stats.sources`](#clicks) tells clicks on the link (`Link`) from scans of the code (`QR code`).
* **The images are served only while the link is live:** once it has expired, or is disabled or deleted, they
  are gone too.
* Fetching the images needs no token and doesn't count towards your application's API limit.

## Clicks

`Mailcheck::link($code)` returns the link with what happened in the last 30 days, or the number of days you
give (1 to 365):

```php
$link = Mailcheck::link('Bc7dFgH');        // the last 30 days
$link = Mailcheck::link('Bc7dFgH', 7);     // the last 7

$link['clicks'];                     // 4: all time
$link['stats']['clicks'];            // 4: in the period
$link['stats']['human_clicks'];      // 3: without programs
$link['stats']['unique_visitors'];   // 2
$link['stats']['qr_clicks'];         // 1: the people among them who scanned the QR code
$link['stats']['days'];              // [['day' => '2026-12-17', 'clicks' => 4, 'human_clicks' => 3, 'qr_clicks' => 1], …]: one per day
$link['stats']['countries'];         // [['country' => 'ZA', 'name' => 'South Africa', 'clicks' => 2, 'human_clicks' => 2], …]
$link['stats']['referrers'];         // [['name' => 'news.example.org', 'clicks' => 1], …]
$link['stats']['devices'];           // [['name' => 'Mobile', 'clicks' => 3], …]
$link['stats']['systems'];           // the operating systems, the same way
$link['stats']['browsers'];          // the browsers
$link['stats']['bots'];              // [['name' => 'WhatsApp', 'clicks' => 1], …]: the programs
$link['stats']['sources'];           // [['name' => 'Link', 'clicks' => 3], ['name' => 'QR code', 'clicks' => 1]]
```

* **`human_clicks` is the number to report.** Many requests for a link aren't a person: chat apps fetch it to
  show a preview, mail scanners open every link in a message, crawlers and browsers fetch pages ahead of time.
  `clicks` counts those too; `human_clicks` leaves them out, and `bots` names them.
* `stats.period_days` is the period asked for, and `days` has a row for each of its days, also those without
  clicks.
* A click whose country isn't known is counted under `country` null.
* How far back it goes: totals per day and per country, and the QR scans in them, are kept for good. Single clicks (what referrers,
  devices, systems, browsers, bots and sources are counted from) are kept for 360 days, and their IP addresses
  for 90, so `unique_visitors` reaches back 90 days at most.
* A code that isn't one of your application's links throws a 404.

## A table of your links

The package can keep the links you make in a table of your own. A URL and reference shortened before are then
answered from your database without a call, and each row carries the link's clicks, kept up to date by the
Mail Checker.

```bash
php artisan vendor:publish --tag=mailchecker-tools-migrations   # also the checks and icons tables: delete what you don't want
php artisan migrate
```

```dotenv
MAILCHECKER_LINKS_STORE=true
```

```bash
php artisan mailchecker:setup --link-stats=daily   # or hourly: the Mail Checker sends the clicks to your webhook
php artisan mailchecker:sync-links                 # once: the links you made before the table
```

```php
use MailcheckerTools\Models\ShortLink;

ShortLink::query()->where('reference', 'sms-42')->first()?->human_clicks;
ShortLink::query()->orderByDesc('human_clicks')->limit(10)->get(['short_url', 'url', 'reference', 'human_clicks', 'qr_clicks']);
ShortLink::query()->where('last_clicked_at', '>=', now()->subDay())->count();
```

| Column | |
|---|---|
| `code`, `short_url`, `url`, `reference` | the link (`code` is case-sensitive, also in MySQL) |
| `state`, `expires_at`, `deleted_at` | `active`, `expired`, `disabled` or `deleted` |
| `clicks`, `human_clicks`, `qr_clicks`, `last_clicked_at` | the totals since the link was made, as of `stats_at` |
| `made_at` | when the Mail Checker made it |
| `is_unique` | made with `unique: true` |

**What is answered from the table.** `shortUrl()`, `shorten()` and `shortenMany()` make no call when the table
has a link for the URL and reference that still redirects, and you ask for no later end than it has. The
answer has the same keys as the API's, with `existing` true and the clicks as of `stats_at`. The Mail Checker
is still asked when:

* the link is new to the table, or it is disabled, expired or deleted;
* you ask for a later end date than the link has, or for none where it has one (that is how a link's life is
  made longer);
* the call says `unique: true`. A unique link is kept in the table but never answers another request.

`shortenMany()` sends only the URLs the table can't answer, and returns all of them in the order given.

**How the rows stay up to date.**

* Every link the API answers with is written: `shorten()`, `shortenMany()`, `link()`, `links()`,
  `updateLink()`. `deleteLink()` marks the row deleted.
* **Clicks arrive by webhook.** With `--link-stats=daily` (just after midnight in South Africa) or `hourly`,
  the Mail Checker sends a [`links.clicks` event](webhooks.md#click-statistics-of-short-links) with the links
  clicked since the last one and their totals; the receiver updates their rows. A report older than what a
  row already has changes nothing.
* **`mailchecker:sync-links`** copies every link of the application with its state and clicks. Run it once
  after switching the table on, and schedule it daily as a safety net: a link disabled or deleted on the Mail
  Checker's side (in the portal, by another app with the same token) is otherwise only noticed when it is next
  clicked or read.

  ```php
  Schedule::command('mailchecker:sync-links')->dailyAt('03:30');
  ```

* Between a change on the Mail Checker's side and the next report or sync, the table can still answer with a
  link that no longer redirects. If that matters for a link, read it with `Mailcheck::link($code)` first.
* If the table can't be read or written (not migrated yet), the Mail Checker is asked as if it were off, and
  a warning is logged. `MAILCHECKER_LINKS_TABLE` and `MAILCHECKER_LINKS_CONNECTION` name the table and its
  connection (set them before migrating).

## Finding links

```php
$page = Mailcheck::links(['reference' => 'sms-42']);

$page['total'];   // how many match
$page['data'];    // the links, newest first, each as in shorten() (without stats)
```

| Filter | |
|---|---|
| `reference` | exactly this reference |
| `search` | text in the destination URL |
| `state` | `active`, `expired` or `disabled` |
| `page`, `per_page` | 100 a page by default, at most 500 |

Only your application's own links are listed.

## Changing and deleting

With the token ability `links:manage`:

```php
Mailcheck::updateLink('Bc7dFgH', ['url' => 'https://example.com/new-offer']);   // the same short URL, another destination
Mailcheck::updateLink('Bc7dFgH', ['expires_at' => now()->addWeek()]);           // in the future; or null: it never ends
Mailcheck::updateLink('Bc7dFgH', ['disabled' => true]);                         // switch it off; false: back on

Mailcheck::deleteLink('Bc7dFgH');
```

* `updateLink()` changes only the keys you give and returns the link. `url` follows the rules of a new link,
  `expires_at` is a date in the future or null (a past date is a 422: to stop a link now, disable it), and
  `disabled` is `true` or `false`.
* A disabled link shows the "link not found" page until you enable it again.
* **Deleting is for good:** the short URL stops working and can't be brought back. To stop a link that is
  already in messages or in print, disabling it is usually the better choice.

## Errors and limits

| Status | When |
|---|---|
| 422 | a URL that can't be shortened, a reference over 100 characters, an end date that isn't in the future (also in `updateLink()`), `disabled` that isn't true or false, `days` outside 1 to 365; `errors` says which (`url`, or `items.3.url` in `shortenMany()`) |
| 403 | the token doesn't have `links:create`, `links:read` or `links:manage` |
| 404 | `link()`, `updateLink()` or `deleteLink()` of a code that isn't one of your application's links |
| 429 | over the application's per-minute limit (retried by the client) |
| 503 | "Short links are not set up on this server."; `isRetryable()` is true |

All throw `MailcheckerTools\Client\MailcheckApiException` (`status`, `errors`). What a URL is refused for:

| Message | |
|---|---|
| The URL must start with http:// or https://. | another scheme (`ftp://`, `mailto:`), or none |
| The URL must not hold a user name or password. | `https://user:secret@example.com/` |
| The URL points at this service. | a short link, or another address of the Mail Checker |

**Limits.** Every API call counts once towards the application's per-minute limit, whatever it does: a
`shortenMany()` call of 100 links is one (a longer list makes one call per 100). Opening short links and
fetching QR images on `rw2.ro` are not API calls and are not counted.

## Command line

```bash
php artisan mailchecker:shorten "https://example.com/offer?id=1" --reference=sms-42
```

```
  Short URL ........ https://rw2.ro/Bc7dFgH
  Goes to .......... https://example.com/offer?id=1
  Reference ........ sms-42
  Expires .......... never
  QR code .......... https://rw2.ro/qr/Bc7dFgH.svg
  Made ............. now
```

Options: `--reference=`, `--expires=` (e.g. `2027-01-31T20:00:00Z`), `--unique`. Run again, it prints the
same link, with "before" and its clicks so far.

## In your tests

`Mailcheck::fake()` makes links without HTTP: see [Testing](testing.md#short-links).

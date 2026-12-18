# Changelog

## Unreleased

Images and domain reports (batch 7). Needs the Mail Checker release with them; `domains:report` is granted to existing tokens. Docs: `docs/icons.md`, `docs/domains.md`.

- `Mailcheck::avatar($name, $options)`, `badge($label, $value, $options)`, `qrCode($content, $options)`: initials avatars, text badges and QR codes (eight types, a logo, `short_link`), drawn like icons and cached the same way.
- Icons: shapes `squircle` and `hexagon`, `shape_color_2`/`gradient_angle` (a fade), `shadow: soft`; Tabler Icons and Lucide in the library.
- `Mailcheck::domainReport($domain, $webshot, $async, $timeout)`, `getDomainReport($id)`, `domainReports($filters)`.
- Company lookups (Verification, ability `verify:check`): `Mailcheck::company($cui, $financials, $date)` (ANAF: register, VAT, inactive, and the last three years of financial statements), `companies($cuis)`, `vatNumber($number, $requester)` (VIES, with a consultation number). The fake: `withCompanies()`, `withVatNumbers()`. Docs: `docs/verification.md`.
- The webhook receiver announces `domain.reported` with `MailcheckerTools\Events\DomainReported`; earlier versions answer it with "ignored".
- `Mailcheck::fake()`: the new calls, `$fake->imagesDrawn`, `assertImageDrawn($kind, $test)`, `$fake->domainReportStore`, `assertDomainReported($domain)`.
- Holidays: bridge days. `holidays()` lists them with `kind: "bridge"` (public holidays have `kind: "public"`); like every listed day they are days off for `isWorkingDay()`, `addWorkingDays()` and the rest. `withHolidays()` in the fake takes `['date' => …, 'kind' => 'bridge']`. Needs nothing new from the Mail Checker but its release with bridge days for the `kind` field.

## 0.0.14 (2026-12-18), pre-release

Pages behind a login, emails, more options, watched pages. Needs the Mail Checker release with them (batch 6b). Docs:
`docs/webshots.md`.

- `Mailcheck::webshotOfCurl($curl, $options = [])`: a page behind a login, from the browser's "Copy as cURL (bash)". Its cookies go to the page's host only and its headers to its own origin only, for that webshot; the Mail Checker keeps their names (`sent`), never their values. `webshot($url, ['headers' => […], 'cookies' => […]])` does the same without a curl.
- `Mailcheck::webshotOfEmail($eml, $options = [])`: an email (the raw message) as a mail client shows it, without scripts; `email_headers`, `remote_content`.
- New options for every webshot: `selector` (one element), `hide`, `hide_banners`, `color_scheme` (`dark`), `views` (up to 3 more pictures of the page at other widths or in dark mode). New answer fields: `sent`, `views`, `watch`, `difference`, `diff_url`; a new `error.code`, `selector`.
- Watched pages: `Mailcheck::watchPage($url, $options)`, `webshotWatches()`, `getWebshotWatch($id)` (with `history`), `updateWebshotWatch($id, $changes)`, `deleteWebshotWatch($id)`; `webshots(['watch' => $id])`.
- The webhook receiver announces the new `webshot.changed` event with `MailcheckerTools\Events\WebshotChanged` (`watch`, `webshot`, `previous`, `difference()`); earlier versions answer it with "ignored".
- `mailchecker:webshot`: the URL is optional with `--curl=<file>` or `--email=<file>`; `--selector`, `--hide`, `--hide-banners`, `--dark`.
- `Mailcheck::fake()`: the new calls, `assertPageWatched()`, `assertNoPagesWatched()`, `$fake->pagesWatched`; `$fake->webshotsTaken` entries have `curl` and `email` too; `webhook()` lists `webshot.changed`.

## 0.0.13 (2026-12-18), pre-release

Webshots. Needs the Mail Checker release with webshots and the token ability `webshots:take` (granted to existing tokens). Docs: `docs/webshots.md`.

- `Mailcheck::webshot($url, $options = [], $timeout = 60)` and `webshotOfHtml($html, …)`: a JPEG, PNG or PDF of a web page or of HTML you send, taken by Chromium on the Mail Checker: the browser window or the full page, `scale: 2` for a sharp picture, a thumbnail, a PDF's paper. Waits until it is done (the platform answers within 20 seconds, then the client asks again every two seconds, up to `$timeout`).
- `Mailcheck::webshotUrl($url, $options = [])`: the file's URL; a `MailcheckApiException` (422) when the page couldn't be taken, 504 when it wasn't done in time.
- `Mailcheck::getWebshot($id)`, `webshots($filters)`, `deleteWebshot($id)`.
- The webhook receiver announces the new `webshot.completed` event with `MailcheckerTools\Events\WebshotCompleted` (earlier versions answer it with "ignored").
- `mailchecker:webshot {url}` command.
- `Mailcheck::fake()`: every new call, `withWebshots()`, `assertWebshotTaken()`, `assertNoWebshotsTaken()`, `$fake->webshotsTaken`; `webhook()` lists `webshot.completed`.

## 0.0.12 (2026-12-18), pre-release

Verification. Needs the Mail Checker release of 2026-12-18 or later and the token ability `verify:check` (granted to existing tokens). Docs: `docs/verification.md`.

- `Mailcheck::idNumber($number, $type = null, $country = null)`: South African ID and income tax numbers, Romanian CNP and CUI, Bulgarian EGN; valid or not (and why) and what the digits say.
- `Mailcheck::bankAccount([...])` and `iban($iban)`: IBANs (SWIFT's registry, bank and branch codes, SEPA, Romanian bank names) and South African accounts (the bank from its universal branch code).
- `Mailcheck::mrz($mrz = null, $image = null, $card = false)`: passports and ID cards from their machine-readable zone, as text or a photo or scan; Romanian CNPs checked against it.
- `Mailcheck::drivingLicence($barcode = null, $image = null, $card = false)`: South African driving licences (cards with the portrait, temporary and learner's licences) from the barcode's bytes or a photo or scan; `saIdDocument()` for an ID book's barcode.
- `Mailcheck::holidays($country, $year)`, `isWorkingDay()`, `addWorkingDays()`, `nextWorkingDay()`, `workingDaysBetween()`: South Africa and Romania; a year is asked once and cached (`MAILCHECKER_HOLIDAYS_CACHE_DAYS`), the rest worked out locally.
- Validation rules without a call: `IdNumber`, `Iban`, `SouthAfricanBankAccount`, `Mrz`, tested against the Mail Checker's own cases.
- Photos and scans are sent as multipart uploads with a longer timeout (`MailcheckClient::UPLOAD_TIMEOUT`, 45 s).
- `Mailcheck::fake()`: every new call, `withDocuments()`, `withHolidays()`, `assertVerified($kind, $input = null, $times = 1)`, `assertNothingVerified()`, `$fake->verifications`.
- `MailcheckApiException::$reason`: the Mail Checker's code for a refusal that has one (`barcode_not_found`, `mrz_not_found`, `mrz_unreadable`, `reader_unavailable`); null otherwise. A new last constructor argument, so existing code is unaffected.
- Docs: `docs/verification.md` (every call, field, reason and error, with example answers and the decoded-card images, all from made-up data), a section in `docs/testing.md`. The GeoIP examples now use public resolvers' addresses (8.8.8.8, 1.1.1.1) instead of a residential one.

## 0.0.11 (2026-12-17), pre-release

Exchange rates from the ECB and BNR, and monthly averages. Needs the Mail Checker release of 2026-12-17 or later (older ones ignore `source` and `month`).

- `Mailcheck::exchangeRate($from, $to, $date = null, $source = null)` and `convert(…, $source = null)`: `source: 'bnr'` gives the National Bank of Romania's official rate, as published on that day or the newest banking day before it (`date` says which). For a Romanian invoice, ask for the day before the invoice's date. Pairs without RON are worked out through RON; BNR's rates start in 2005 (ZAR in March 2009).
- Every answer has `source`: where the rate came from (`ecb`, `fixer` or `bnr`; null from a currency to itself). The Mail Checker now closes each business day with the ECB's reference rate instead of Fixer's close.
- `Mailcheck::monthlyRate($from, $to, $month, $source = null)`: a month's average (`month`, `rate`, `source`, `days`, `complete`), the mean of the month's weekdays (or of BNR's banking days). Complete months are cached like daily rates; the current month (the average so far) isn't.
- `mailchecker:forex` takes `--source=bnr` and `--month=YYYY-MM`.
- `Mailcheck::fake()`: `monthlyRate()`, and `source` in its answers (`ecb`, or `bnr` when asked for).
- Rates cached by an earlier version are not used (the cache key now has the source).

## 0.0.10 (2026-12-17), pre-release

Two optional tables in your app, and click statistics over the webhook. Nothing changes until you switch them on.

- **A table of your icons** (`MAILCHECKER_ICONS_STORE=true`, model `MailcheckerTools\Models\GeneratedIcon`, table `mailchecker_icons`): `Mailcheck::icon()` and `iconUrl()` ask the Mail Checker for an icon and its parameters once and find it in the table for good, instead of in the cache for 30 days. `uses` and `last_used_at` count how often your app took each URL, written once per icon when a request, queued job or command ends (`MAILCHECKER_ICONS_COUNT_USES`). `uploadIcon()` and `deleteIcon()` remove that icon's rows.
- **A table of your short links** (`MAILCHECKER_LINKS_STORE=true`, model `MailcheckerTools\Models\ShortLink`, table `mailchecker_links`): every link the API answers with is kept, with its clicks. `shortUrl()`, `shorten()` and `shortenMany()` answer from the table, without a call, for a URL and reference shortened before whose link still redirects, unless you ask for a later end date or for `unique`. `shortenMany()` sends only what the table can't answer.
- **Click statistics over the webhook**: the new `links.clicks` event holds the links clicked since the last one with their totals (`clicks`, `human_clicks`, `qr_clicks`, `last_clicked_at`, `state`), daily or hourly. Switch it on with `mailchecker:setup --link-stats=daily|hourly|off` or `Mailcheck::updateWebhook($url, linkStats: 'daily')`; `Mailcheck::webhook()['link_stats']` shows the setting. The receiver updates the links table and fires `MailcheckerTools\Events\LinkClicksReported` (also without the table). Earlier versions answer this event with "ignored": update before switching it on.
- `mailchecker:sync-links [--state=]` copies the application's links, with their state and clicks, into the links table: for links made before the table, and as a daily safety net.
- `php artisan vendor:publish --tag=mailchecker-tools-migrations` now also publishes the two new migrations (delete the ones you don't want before migrating). Link codes are case-sensitive in the table, also on MySQL.
- `qr_clicks` (people's openings through a link's QR code) is in every link and in `stats`: the API has returned it since 2026-12-17; now the docs and `Mailcheck::fake()` have it too.
- `Mailcheck::fake()` fills and reads both tables like the real client; `assertIconRendered()` and `assertShortened()` count every call your code made, answered from a table or not.
- Docs: "A table of your icons" in `docs/icons.md`, "A table of your links" in `docs/links.md`, "Click statistics of short links" in `docs/webhooks.md`, the new settings and command in `docs/configuration.md`.

## 0.0.9 (2026-12-17), pre-release

The first tagged release since 0.0.6: it includes 0.0.7 (phone numbers) and 0.0.8 (icons) below, which have no tags of their own.

- Short links. `Mailcheck::shortUrl($url, $reference = null, $expiresAt = null, $unique = false)` returns a short URL on `rw2.ro` that redirects to `$url` and counts each click; `Mailcheck::shorten()` takes the same arguments and returns the whole link (`code`, `short_url`, `url`, `reference`, `state`, `expires_at`, `clicks`, `human_clicks`, `qr.svg`, `qr.png`, `existing`) (`POST /api/v2/links`, token ability `links:create`). The same URL and reference always give the same link (`existing` true, and the later end date kept), so nothing is cached locally; `unique: true` makes a new link every time.
- `Mailcheck::shortenMany($items)`: many links at once, in the order given (`POST /api/v2/links/batch`, in calls of 100; a call makes nothing unless every item in it is valid, and the errors are keyed by the position in your list).
- `Mailcheck::links($filters)` lists the application's links (`reference`, `search`, `state`, `page`, `per_page`) and `Mailcheck::link($code, $days = 30)` returns one with its `stats`: clicks, clicks by people, unique visitors, per day, country, referrer, device, system, browser, program and source (link or QR code) (`GET /api/v2/links`, `GET /api/v2/links/{code}`, token ability `links:read`).
- `Mailcheck::updateLink($code, $changes)` (`url`, `expires_at`, `disabled`) and `deleteLink($code)` (`PATCH` and `DELETE /api/v2/links/{code}`, token ability `links:manage`).
- `mailchecker:shorten {url} {--reference=} {--expires=} {--unique}` command.
- `Mailcheck::fake()` makes links too (on `https://short.example.test`, the same code for the same URL and reference in every run): `withLinks([...])`, `assertShortened()`, `assertNothingShortened()`.
- Docs: `docs/links.md`.

## 0.0.8 (2026-12-17, released in 0.0.9), pre-release

- Icons: the platform's library has a new collection, `social` (the 13 logos with `mail`, `website`, `web-alt` and `link`: `Mailcheck::icons(['collection' => 'social'])`), and no longer has the WeAnswer logo (`wai`), the `lwat-*` badges and the separators `sep1`–`sep5`, `sep10`, `sep11` (URLs already made from them keep working). `Mailcheck::fake()` follows: its social icons report `social`, and its one artwork icon is `headersep` (was `sep1`).
- Docs: a page per feature in `docs/` (checks, webhooks, GeoIP, phone numbers, exchange rates, icons, configuration, testing), with full answers, every option, limits and errors; the README is now the short version. `docs/icons.md` has a gallery of example calls with the images they produce.
- `Mailcheck::iconUrl($icon, $options = [])` and `Mailcheck::icon()`: an icon recoloured, alone or on a circle, square or rounded square (with a border, padding, background, trim), as a png, svg, jpeg or webp file with a permanent public URL (`POST /api/v2/icons/render`, token ability `icons:render`). The same icon and parameters always give the same URL; URLs are kept in your default cache for 30 days (`MAILCHECKER_ICONS_CACHE_MINUTES`, 0 = off).
- `Mailcheck::icons($filters)`: the icons an application can draw (`GET /api/v2/icons`): the WeAnswer set, the Material Design Icons and its own.
- `Mailcheck::uploadIcon($slug, $svg, $options)` and `deleteIcon($slug)`: an application's own icons (`POST /api/v2/icons`, `DELETE /api/v2/icons/{slug}`, token ability `icons:manage`).
- `mailchecker:icon {icon} {--format=} {--size=} {--color=*} {--shape=} …` command.
- `Mailcheck::fake()` draws icons too: `withIcons([...])`, `assertIconRendered()`, `assertNoIconRenders()`, `assertIconUploaded()`.

## 0.0.7 (2026-12-03, released in 0.0.9), pre-release

- `Mailcheck::phone($number, $country = null)`: whether a phone number is valid, its formats (`e164`, `international`, `national`, `dial`), country, type and the network its range was given to (`POST /api/v2/phone`, token ability `phone:check`). A number without a country code is read as a number of `$country`, else of the application's default country, else South Africa's. An invalid number is an answer (`valid` false, with a `reason`), not an exception; a missing number or an unknown country throws (422). South African numbers also get the network serving them now and whether they were ported, from the number portability database (`network_lookup`: cached, fetched, stale, unavailable or skipped). Phone checks fail over between workers like every other call.
- `mailchecker:phone {number} {--country=}` command.
- `Mailcheck::fake()` answers phone checks for South African, UK and Romanian numbers (…00 ported, …99 portability database unreachable, too short or too long, …); `withPhones([...])`, `assertPhoneChecked()`, `assertNoPhoneChecks()`.

## 0.0.6 (2026-11-27), pre-release

- **Servers by host, with failover.** `MAILCHECKER_HOSTS` lists the Mail Checker workers, separated by commas (`ck1.weanswer.it,ck2.weanswer.it`); the API is `https://<host>/api/v2` on each (a port, or `http://` for a local Mail Checker, can be given). **Not set or empty, the WeAnswer workers ck1 and ck2 are used**, so most apps need only `MAILCHECKER_API_TOKEN`. `MAILCHECKER_API_URL` is no longer read: remove it, or replace it with `MAILCHECKER_HOSTS` if it pointed elsewhere.
- A connection error or a server error (5xx) sends the call straight to the next worker; each worker is asked once per call (with two: the first, the second, then the call fails). A worker that couldn't be reached (or answered 502/503/504) is asked last for a minute. A 429 is retried on the same worker (up to `MAILCHECKER_API_RETRIES` times), other 4xx fail at once. Checks keep their reference across workers, so a retry never checks an address twice. GeoIP and exchange-rate calls fail over the same way. With one host, connection errors and 5xx are retried on it as before.
- Shorter timeouts: 1 s to connect (`MAILCHECKER_API_CONNECT_TIMEOUT`, new; DNS and TLS included) and 10 s for a whole request (`MAILCHECKER_API_TIMEOUT`, was 60 s). A check usually takes 3–4 s; one that takes longer than 10 s fails over like a worker that doesn't answer, and the platform still finishes and caches it.
- `MAILCHECKER_API_SPREAD` (default `true`): each call starts at a random worker, so they share the load; `false` tries the hosts in order (primary first).
- `mailchecker:setup` checks the token on each host and fails if one can't be reached.
- `MailcheckClient`: the constructor takes the hosts (a string, comma-separated, or a list); `urls()`, `forHost($host)`, `apiUrls($hosts)`, `DEFAULT_HOSTS`.

## 0.0.5 (2026-11-25), pre-release

- Check answers say what an address is: `catch_all` (the domain accepts every address; the result is then `unknown`, reason `accept_all`, final straight away), `role`, `free`, `disposable` and `did_you_mean`. They're kept in `details`; read them with `EmailCheck::isCatchAll()`, `isRole()`, `isFree()`, `isDisposable()` and `didYouMean()`. No migration needed.
- `DeliverableEmail(allowDisposable: false)` (or `MAILCHECKER_RULE_ALLOW_DISPOSABLE=false`) refuses throwaway addresses. The rule's cache keeps the flag (new cache keys, so earlier cached results are simply asked again).
- `Mailcheck::fake()` takes arrays with flags: `['temp@mailinator.com' => ['result' => 'valid', 'disposable' => true]]`.

## 0.0.4 (2026-11-25), pre-release

- Exchange rates for five more currencies: AUD, CAD, CHF, JPY and SEK (the platform now serves AUD, CAD, CHF, EUR, GBP, JPY, RON, SEK, USD and ZAR). No API change: `Mailcheck::exchangeRate()` and `convert()` already accepted any code the platform supports.
- `Mailcheck::fake()` knows the new currencies too (default rates follow the platform's fake ones: USD/JPY 160, USD/CHF 0.75, USD/SEK 10, USD/AUD 1.6, USD/CAD 1.28).

## 0.0.3 (2026-11-24), pre-release

- `Mailcheck::geoip($ip)`: location, ISP and ASN of an IPv4 or IPv6 address (`GET /api/v2/geoip/{ip}`, token ability `geoip:lookup`), with its own timeout (`MAILCHECKER_GEOIP_TIMEOUT`, 10 s) and a local cache for answers with a location (`MAILCHECKER_GEOIP_CACHE_MINUTES`, 1 day).
- `mailchecker:geoip {ip}` command.
- `Mailcheck::fake()->withGeoip([...])`, `assertGeoipLookedUp()`, `assertNoGeoipLookups()`.
- `Mailcheck::exchangeRate($from, $to, $date = null)` and `Mailcheck::convert($amount, $from, $to, $date = null)`: daily exchange rates for EUR, GBP, RON, USD and ZAR (`GET /api/v2/forex/{from}/{to}?date=`, token ability `forex:read`), with their own timeout (`MAILCHECKER_FOREX_TIMEOUT`, 10 s) and a local cache (`MAILCHECKER_FOREX_CACHE_MINUTES`, 1 hour).
- `mailchecker:forex {from} {to} {amount=1} {--date=}` command.
- `Mailcheck::fake()->withExchangeRates([...])`, `assertExchangeRateRequested()`, `assertNoExchangeRateRequests()`.

## 0.0.2 (2026-11-17), pre-release

- Laravel 10: model casts declared as a property (`casts()` only exists from Laravel 11), so `details` is stored as JSON.

## 0.0.1 (2026-11-17), pre-release

- Client for the Mail Checker API v2: sync, async and batch checks (references make retries safe), check lookups, webhook settings.
- `EmailCheck` model and `mailchecker_checks` table, kept up to date by signed `check.completed` webhooks, with the `afterCheckCompleted()` hook and the `EmailCheckCompleted` event.
- `DeliverableEmail` validation rule with a local cache.
- `mailchecker:setup`, `mailchecker:check`, `mailchecker:sync`.
- `Mailcheck::fake()` with assertions.

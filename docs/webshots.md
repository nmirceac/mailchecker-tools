# Webshots

A webshot is an image (JPEG or PNG) or a PDF of a web page, taken by a real browser (Chromium) on the Mail
Checker. Give it the page's URL, the HTML itself, a page behind a login (a "Copy as cURL" from the browser), or an
email: a preview of a newsletter, a thumbnail of a link, an invoice as a PDF, an account page. A page can also be
watched: taken again every day or hour, and you hear when it changes.

```php
use MailcheckerTools\Facades\Mailcheck;

$url = Mailcheck::webshotUrl('https://example.com/');
// https://<bucket>.cdn.digitaloceanspaces.com/webshots/01kcra2n5vj4q8x3m7t9w2b6zd-k3m9x2q8w7t4v6b1n5c0z8y3.jpg
```

* [Taking one](#taking-one)
* [Options](#options)
* [HTML instead of a URL](#html-instead-of-a-url)
* [Pages behind a login](#pages-behind-a-login)
* [An email](#an-email)
* [One element, hidden parts, dark mode](#one-element-hidden-parts-dark-mode)
* [More pictures of the same page](#more-pictures-of-the-same-page)
* [The answer](#the-answer)
* [Waiting, and the webhook](#waiting-and-the-webhook)
* [The same page again](#the-same-page-again)
* [When a page can't be taken](#when-a-page-cant-be-taken)
* [Finding and deleting webshots](#finding-and-deleting-webshots)
* [Watching a page](#watching-a-page)
* [What a page may load](#what-a-page-may-load)
* [Command line](#command-line)
* [Testing](#testing)

Token ability: `webshots:take` (every token has it).

## Taking one

```php
$webshot = Mailcheck::webshot('https://example.com/', ['full_page' => true, 'thumbnail_width' => 300]);

$webshot['status'];          // "completed"
$webshot['image_url'];       // the whole page, as a JPEG
$webshot['thumbnail_url'];   // the top of the page, 300 pixels wide
```

`webshotUrl()` returns the file's URL only, and throws a `MailcheckApiException` when the page couldn't be taken.
The files are public, under names nobody can guess, and kept **90 days** (`expires_at`): copy them if you need them
longer.

## Options

| Option | Default | |
|---|---|---|
| `format` | `jpeg` | `jpeg`, `png` or `pdf` |
| `width`, `height` | 1280, 800 | the browser window, in CSS pixels (width 320 to 2560, height 200 to 2560) |
| `full_page` | false | the whole page, as tall as it is (cut at 16,384 pixels), instead of the window |
| `scale` | 1 | 2 for a sharp ("retina") picture, twice as wide and tall |
| `quality` | 85 | JPEG quality, 1 to 100 |
| `thumbnail_width` | | also a smaller image of the top of the page (the window's proportions), 50 to 1280 pixels wide |
| `wait_until` | `load` | `load`: the page and its images are in; `networkidle`: also until nothing has loaded for half a second |
| `delay` | 0 | milliseconds to wait after that, for animations and late content (at most 10,000) |
| `paper` | `a4` | a PDF's paper: `a4`, `letter`, `legal`, `a3` or `a5` |
| `landscape` | false | a PDF in landscape |
| `selector` | | only the first element that matches this CSS selector (an image; not with `full_page`) |
| `hide` | | CSS selectors of elements to hide before the picture, at most 20 |
| `hide_banners` | false | hide the usual cookie-consent banners and chat widgets (hidden, never clicked) |
| `color_scheme` | `light` | `dark`: the page's own dark styles (`prefers-color-scheme`); an email without any is darkened, as the Gmail and Outlook apps do |
| `views` | | up to 3 more pictures of the same page, resized: [more pictures](#more-pictures-of-the-same-page) |
| `headers`, `cookies` | | sent with the page: [pages behind a login](#pages-behind-a-login) |
| `max_age` | 3600 | seconds an earlier webshot of the same page and options is reused (0: always a new one) |

A page that hasn't finished loading after 20 seconds is taken as it is then (`partial: true`).

## HTML instead of a URL

```php
$pdf = Mailcheck::webshotOfHtml(view('invoices.pdf', ['invoice' => $invoice])->render(), ['format' => 'pdf']);
$pdf['image_url'];   // the PDF
$pdf['pages'];       // 2
```

HTML has no address of its own, so its images, styles and fonts need full URLs (`https://…`), or a
`<base href="https://your-site/">` in its head. At most 1 MB.

## Pages behind a login

In the browser where you are logged in, open the developer tools, then Network; reload the page, right-click its
request (the first one, the page itself), and choose Copy, then **Copy as cURL (bash)**. Paste that:

```php
$webshot = Mailcheck::webshotOfCurl($curlFromTheBrowser, ['full_page' => true, 'hide_banners' => true]);
$webshot['sent'];   // ['cookies' => ['laravel_session', 'XSRF-TOKEN'], 'headers' => ['accept-language'], 'login' => false, …]
```

Or give the URL with the headers and cookies yourself:

```php
Mailcheck::webshot('https://app.example.com/account', [
    'headers' => ['Authorization' => 'Bearer …'],
    'cookies' => ['laravel_session' => '…'],   // or the text of a Cookie header: 'a=1; b=2'
]);
```

* **The cookies go to the page's host only, the headers to its own origin only** (scheme, host and port), never to
  the other sites the page loads from, and never after a redirect to another site. A login (`curl -u`, or an
  `Authorization: Basic` header) is answered only when the page's own site asks for it.
* **They are used for this webshot and not kept**: the Mail Checker keeps their names (`sent`), never their values;
  they aren't logged either. Such a webshot is never reused (`max_age`), and never reuses one taken without them.
* Only pages that are read (GET): a curl that sends data (`-d`, `-F`, `--json`), another method, or options that
  choose how to reach the page (`--proxy`, `--resolve`) is refused (422, on `curl`), as is a copy for Windows (cmd
  or PowerShell). What the browser sets itself (`sec-*`, `accept`, caching) is left out; the curl's user agent and
  referrer are used.
* **The picture is public to anyone with its URL, like every webshot**, and kept 90 days: delete it
  (`deleteWebshot()`) when you have what you need. Log out of that session in your browser when you are done, if it
  shouldn't stay valid.
* The page is still loaded through the Mail Checker's filter ([what a page may load](#what-a-page-may-load)), from
  the Mail Checker's address: a site that ties sessions to an address may ask for a login again.

## An email

```php
$webshot = Mailcheck::webshotOfEmail(file_get_contents('newsletter.eml'), [
    'email_headers' => true,                                         // From, To, Subject and Date above it
    'views' => [['width' => 375, 'height' => 812], ['width' => 375, 'height' => 812, 'color_scheme' => 'dark']],
]);
$webshot['image_url'];          // 800 pixels wide, the whole email
$webshot['views'][1]['image_url'];   // on a phone, in dark mode
```

The raw message (an `.eml`: "Show original" or "Save as" in most mail clients, up to 5 MB) is shown as a mail client
shows it: its HTML part (or its text), its inline images, **without scripts**. It is 800 pixels wide and taken in
full unless you ask otherwise. `remote_content: false` loads nothing from the internet (images, styles, fonts), so no
tracking pixel fires. In dark mode an email is shown as the Gmail and Outlook apps show it: with its own dark styles,
or, when it has none, darkened by the browser (photos are kept). Icons from the service (`Mailcheck::iconUrl()`) show
in the picture as they do in a mail client.

## One element, hidden parts, dark mode

```php
Mailcheck::webshot('https://example.com/report', ['selector' => '#sales-chart', 'scale' => 2]);       // the chart only
Mailcheck::webshot('https://example.com/', ['hide' => ['.ad', '#live-clock'], 'hide_banners' => true, 'color_scheme' => 'dark']);
```

An element that isn't on the page (or can't be seen) fails the webshot with `error.code: selector`. `hide` and
`hide_banners` hide with `display: none` (and undo a banner's scroll lock); a selector that isn't CSS is skipped.

## More pictures of the same page

`views` takes up to 3 more pictures of the page in the same browser: other widths, perhaps in the other colour
scheme. The page is resized, not loaded again, and each is taken like the first (the window, the full page or the
element). Images only.

```php
$webshot = Mailcheck::webshot('https://example.com/', ['views' => [['width' => 375, 'height' => 812], ['width' => 1280, 'color_scheme' => 'dark']]]);
$webshot['views'];   // [['window_width' => 375, 'window_height' => 812, 'color_scheme' => 'light', 'image_url' => '…-v1.jpg', 'width' => 375, 'height' => 812, 'bytes' => …], …]
```

## The answer

```php
[
    'id' => '01KCRA2N5VJ4Q8X3M7T9W2B6ZD',
    'status' => 'completed',                 // completed, failed, or pending (still being taken)
    'source' => 'url',                       // url, html, curl or email
    'url' => 'https://example.com/',         // as the Mail Checker stores it (null for HTML and emails)
    'sent' => null,                          // with cookies or headers: their names, never their values
    'final_url' => 'https://example.com/',   // after redirects
    'page_status' => 200,                    // the page's HTTP status (a 404 page is taken too)
    'title' => 'Example Domain',
    'partial' => false,                      // taken before the page finished loading
    'format' => 'jpeg',
    'image_url' => 'https://…/webshots/01kcra2n5vj4q8x3m7t9w2b6zd-k3m9x2q8w7t4v6b1n5c0z8y3.jpg',
    'width' => 1280, 'height' => 800,        // the image's pixels (null for a PDF)
    'bytes' => 70648,
    'pages' => null,                         // a PDF's pages
    'thumbnail_url' => null, 'thumbnail_width' => null, 'thumbnail_height' => null,
    'views' => [],                           // more pictures of the page (views)
    'options' => ['format' => 'jpeg', 'width' => 1280, 'height' => 800, 'full_page' => false, 'scale' => 1, 'quality' => 85, 'delay' => 0, 'wait_until' => 'load'],
    'watch' => null,                         // a watched page's picture: the watch's id
    'difference' => null, 'diff_url' => null,   // and how much it changed, and where (in red)
    'error' => null,                         // ['code' => …, 'message' => …] when failed
    'created_at' => '2026-12-18T13:00:00Z',
    'taken_at' => '2026-12-18T13:00:02Z',
    'expires_at' => '2027-03-18T13:00:02Z',  // when the files are deleted
    'reused' => false,                       // an earlier webshot (max_age)
]
```

## Waiting, and the webhook

Each Mail Checker worker takes one page at a time, in a few seconds. `webshot()` waits for it: the Mail Checker
answers within 20 seconds, then the client asks again every two seconds, up to `$timeout` seconds in all (60 by
default: `Mailcheck::webshot($url, $options, timeout: 120)`). After that it comes back with `status: pending`;
ask for it later with `Mailcheck::getWebshot($id)`.

If your application has a webhook, a webshot that was still pending when the Mail Checker answered is also sent to
it when done, as a `webshot.completed` event, which this package announces with
`MailcheckerTools\Events\WebshotCompleted`:

```php
Event::listen(function (WebshotCompleted $event) {
    if ($event->completed()) {
        Newsletter::where('webshot_id', $event->webshot['id'])->update(['preview_url' => $event->webshot['image_url']]);
    }
});
```

## The same page again

The same page with the same options, taken by your application in the last `max_age` seconds (an hour by default),
is returned again instead of being taken anew (`reused: true`). One that is still being taken is returned too, so
asking twice in a row takes the page once. Pass `'max_age' => 0` for a fresh one (e.g. after the page changed).

## When a page can't be taken

That is an answer, not an exception: `status: failed` with `error.code` and a message.

| `error.code` | |
|---|---|
| `blocked` | the page, or one it redirected to, is not on a public address (a private network, the Mail Checker itself) |
| `dns` | the page's host name has no address |
| `timeout` | the page didn't answer in time |
| `navigation` | the browser couldn't open it (refused, an invalid certificate, a download instead of a page) |
| `too_large` | the page downloaded more than 50 MB, or opened too many connections |
| `crashed` | the browser crashed on the page |
| `selector` | the element asked for (`selector`) isn't on the page, or can't be seen |

`webshotUrl()` throws these as a `MailcheckApiException` with status 422. The request itself is refused (422,
before anything is taken) for a URL that isn't `http://` or `https://`, holds a user name or password, points at a
private address or the Mail Checker, or is on the Mail Checker's blocked list or Google's list of unsafe sites. A
worker that can't take webshots answers 503, and the client asks the other one.

## Finding and deleting webshots

```php
Mailcheck::webshots(['status' => 'failed', 'search' => 'example.com']);   // newest first: data, total, page, per_page
Mailcheck::getWebshot('01KCRA2N5VJ4Q8X3M7T9W2B6ZD');
Mailcheck::deleteWebshot('01KCRA2N5VJ4Q8X3M7T9W2B6ZD');                    // the files too: their URLs stop working
```

## Watching a page

```php
$watch = Mailcheck::watchPage('https://competitor.example/pricing', [
    'name' => 'Their pricing',
    'interval_minutes' => 1440,        // daily (default); 60 (hourly) to 10080 (weekly)
    'threshold' => 1,                  // percent of the picture that must change (default 1)
    'full_page' => true,
    'hide' => ['.live-chat-count'],    // parts that change on every visit
    'hide_banners' => true,
]);
```

The Mail Checker takes the page again every interval and compares it with the last picture kept. When `threshold`
percent of the picture or more changed, the new picture is kept and your webhook gets a `webshot.changed` event,
which this package announces with `MailcheckerTools\Events\WebshotChanged`:

```php
Event::listen(function (WebshotChanged $event) {
    $event->watch['name'];            // "Their pricing"
    $event->difference();             // 4.2 (percent)
    $event->webshot['image_url'];     // now
    $event->webshot['diff_url'];      // what changed, in red
    $event->previous['image_url'];    // before
});
```

An unchanged picture isn't kept (the one it was compared with is kept as long as it is the last). A page that fails
10 times in a row pauses its watch (`active: false`, `paused_reason`). Each picture counts as a webshot. At most 20
watches per application; the options are those of an image (`format` jpeg or png, `width`, `height`, `full_page`,
`scale`, `quality`, `delay`, `wait_until`, `selector`, `hide`, `hide_banners`, `color_scheme`). A page behind a login
can't be watched.

```php
Mailcheck::webshotWatches();                                   // newest first
Mailcheck::getWebshotWatch($watch['id'])['history'];           // the pictures kept because it changed, newest first
Mailcheck::updateWebshotWatch($watch['id'], ['active' => false]);   // pause; true resumes; a new url or options start again
Mailcheck::deleteWebshotWatch($watch['id']);                   // its pictures stay until they expire
Mailcheck::webshots(['watch' => $watch['id']]);                // its pictures
```

## What a page may load

The browser loads the page and everything on it (images, scripts, frames) through a filter on the Mail Checker:
private and reserved addresses, the Mail Checker's own servers, and ports below 1024 other than 80 and 443 are
refused (the webshot shows what is left, and fails as `blocked` if the page itself was refused). It has no cookies,
no logins and no saved data from one webshot to the next, so pages behind a login show their login page unless you
send the login with it ([pages behind a login](#pages-behind-a-login)).

## Command line

```
php artisan mailchecker:webshot https://example.com/ [--format=png] [--width=1280] [--height=800] [--full-page] [--scale=2] [--thumbnail=300] [--fresh]
    [--selector=#chart] [--hide=.ad] [--hide-banners] [--dark]
php artisan mailchecker:webshot --curl=page.curl      # a file with the "Copy as cURL (bash)"
php artisan mailchecker:webshot --email=news.eml
```

## Testing

`Mailcheck::fake()` answers every page with a completed JPEG of the window (no HTTP), and keeps it for
`getWebshot()`, `webshots()` and `deleteWebshot()`:

```php
$fake = Mailcheck::fake()->withWebshots([
    'https://slow.example/' => ['status' => 'failed', 'error' => ['code' => 'timeout', 'message' => 'The page did not answer in time.']],
]);

// … code under test …

$fake->assertWebshotTaken('https://example.com/');
$fake->assertWebshotTaken(fn (?string $url, array $options) => ($options['format'] ?? null) === 'pdf');
$fake->assertWebshotTaken(fn (?string $url, array $options, array $asked) => $asked['curl'] !== null);   // a curl
$fake->assertNoWebshotsTaken();

Mailcheck::watchPage('https://example.com/pricing');
$fake->assertPageWatched('https://example.com/pricing');
$fake->assertNoPagesWatched();
```

A curl is answered by its URL (the first `http(s)://` address in it), an email by `'email'` in `withWebshots()`;
nothing is sent anywhere. `views` are answered with an image each. Watches are kept for `webshotWatches()`,
`getWebshotWatch()`, `updateWebshotWatch()` and `deleteWebshotWatch()`; the fake never sends `webshot.changed`.

# Webshots

A webshot is an image (JPEG or PNG) or a PDF of a web page, taken by a real browser (Chromium) on the Mail
Checker. Give it the page's URL, or the HTML itself: a preview of a newsletter, a thumbnail of a link, an invoice
as a PDF.

```php
use MailcheckerTools\Facades\Mailcheck;

$url = Mailcheck::webshotUrl('https://example.com/');
// https://<bucket>.cdn.digitaloceanspaces.com/webshots/01kcra2n5vj4q8x3m7t9w2b6zd-k3m9x2q8w7t4v6b1n5c0z8y3.jpg
```

* [Taking one](#taking-one)
* [Options](#options)
* [HTML instead of a URL](#html-instead-of-a-url)
* [The answer](#the-answer)
* [Waiting, and the webhook](#waiting-and-the-webhook)
* [The same page again](#the-same-page-again)
* [When a page can't be taken](#when-a-page-cant-be-taken)
* [Finding and deleting webshots](#finding-and-deleting-webshots)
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

## The answer

```php
[
    'id' => '01KCRA2N5VJ4Q8X3M7T9W2B6ZD',
    'status' => 'completed',                 // completed, failed, or pending (still being taken)
    'source' => 'url',                       // or html
    'url' => 'https://example.com/',         // as the Mail Checker stores it (null for HTML)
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
    'options' => ['format' => 'jpeg', 'width' => 1280, 'height' => 800, 'full_page' => false, 'scale' => 1, 'quality' => 85, 'delay' => 0, 'wait_until' => 'load'],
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

## What a page may load

The browser loads the page and everything on it (images, scripts, frames) through a filter on the Mail Checker:
private and reserved addresses, the Mail Checker's own servers, and ports below 1024 other than 80 and 443 are
refused (the webshot shows what is left, and fails as `blocked` if the page itself was refused). It has no cookies,
no logins and no saved data from one webshot to the next, so pages behind a login show their login page.

## Command line

```
php artisan mailchecker:webshot https://example.com/ [--format=png] [--width=1280] [--height=800] [--full-page] [--scale=2] [--thumbnail=300] [--fresh]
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
$fake->assertNoWebshotsTaken();
```

# Webhooks

The Mail Checker tells your app when a check has its final result, with a signed POST. The package receives
it, verifies it and updates your `EmailCheck` row; you only have to make the URL reachable.

* [Setting up](#setting-up)
* [What arrives](#what-arrives)
* [What the receiver does](#what-the-receiver-does)
* [Retries, and an endpoint that keeps failing](#retries-and-an-endpoint-that-keeps-failing)
* [Managing the webhook from code](#managing-the-webhook-from-code)
* [Missed webhooks](#missed-webhooks)

Token ability: `webhook:manage`.

## Setting up

```bash
php artisan mailchecker:setup --write-env
```

This registers your app's webhook URL (`https://your-app/mailchecker/webhook`; `--url=` to give another),
writes the signing secret to `.env` as `MAILCHECKER_WEBHOOK_SECRET` and sends a test event. The URL must be
HTTPS and reachable from the Mail Checker. An application has one webhook URL.

## What arrives

Events are POSTed as JSON:

```json
{
  "id": "01JEXAMPLE0000000000000001",
  "type": "check.completed",
  "created_at": "2026-12-17T08:15:02Z",
  "application": {"id": "01JEXAMPLE0000000000000002", "name": "Your app"},
  "data": {
    "id": "01JEXAMPLE0000000000000000",
    "email": "someone@example.com",
    "reference": "8a6f0f0e-6c1c-4a57-9d6e-3f2b1c0d9e11",
    "state": "completed",
    "result": "valid",
    "reason": "accepted",
    "final": true
  }
}
```

`data` is the whole check, with every field of [the answer](checks.md#the-answer) (shortened here).

| `type` | Sent |
|---|---|
| `check.completed` | when an async or batch check has its final result, and when a sync check that answered `unknown`, not final, is settled |
| `links.clicks` | daily or hourly, when [switched on](#click-statistics-of-short-links): the short links clicked since the last one, with their totals |
| `webshot.completed` | a [webshot](webshots.md#waiting-and-the-webhook) that was still being taken when the API answered is done (completed or failed): the webshot; announced with `MailcheckerTools\Events\WebshotCompleted` |
| `webshot.changed` | when a [watched page](webshots.md#watching-a-page) changed: `data` is `{watch, webshot, previous}`; announced with `MailcheckerTools\Events\WebshotChanged` |
| `domain.reported` | a [domain report](domains.md#waiting-and-the-webhook) that wasn't done when the API answered is done: the report; announced with `MailcheckerTools\Events\DomainReported` |
| `webhook.test` | by `mailchecker:setup` and `Mailcheck::testWebhook()`; `data` is `{"testing": true}` |

| Header | |
|---|---|
| `X-Mailcheck-Signature` | hex HMAC-SHA256 of the raw body with your signing secret |
| `X-Mailcheck-Webhook-Id` | the event's `id`: the same on every retry |
| `X-Mailcheck-Timestamp` | when it was sent (Unix seconds) |
| `User-Agent` | `WeAnswer-MailCheck-Webhooks/2.0` |

## What the receiver does

* **Verifies** the signature in constant time, and that the timestamp is within 5 minutes
  (`MAILCHECKER_WEBHOOK_TOLERANCE`, seconds; 0 = don't check). Anything else gets a 401.
* **Processes each event once:** the event id is remembered for 24 hours
  (`MAILCHECKER_WEBHOOK_DEDUPE_TTL`, seconds). If processing throws, the id is forgotten and the error is
  returned, so the platform's retry is processed.
* **Finds the row** by the check's id, then by its reference, and updates it; a check it has never seen (made
  with `Mailcheck::check()` directly) gets a new row.
* **Runs your hook and fires the event** when the check became final: see
  [Hooks and events](checks.md#hooks-and-events).

It answers `{"ok": true, "result": "…"}` with `created`, `updated`, `unchanged`, `duplicate`, `tested`,
`ignored` (a type it doesn't know) or `invalid` (no check in it).

The route is `POST /mailchecker/webhook`, named `mailchecker-tools.webhook`, outside the `web` group (no
session, no CSRF). Change its path with `MAILCHECKER_WEBHOOK_PATH`; turn it off with
`MAILCHECKER_WEBHOOK_ROUTE=false` to route `MailcheckerTools\Http\Controllers\WebhookController` yourself
behind `MailcheckerTools\Http\Middleware\VerifyWebhookSignature`. Extra middleware goes in the published
config (`webhook.route.middleware`).

## Retries, and an endpoint that keeps failing

* Your app has 10 seconds to answer with a 2xx. Anything else is tried again after 10 seconds, about 2
  minutes, 17 minutes, 3 hours and 28 hours: 6 tries in all.
* When your endpoint has been failing for 2 hours (or 100 deliveries), the Mail Checker stops sending and
  **holds** new events. It tries the endpoint every 5 minutes; once it answers, the held events are sent in
  order, and so are those it gave up on in the last 7 days.

So an outage of your app loses nothing, and events can arrive late or twice: the receiver handles both.

## Managing the webhook from code

```php
use MailcheckerTools\Facades\Mailcheck;

$webhook = Mailcheck::webhook();
$webhook['url'];      // null when none is set
$webhook['secret'];   // "whsec_…"
$webhook['events'];       // ['check.completed', 'links.clicks', 'webshot.completed', 'webshot.changed', 'domain.reported', 'webhook.test']
$webhook['link_stats'];   // 'off', 'daily' or 'hourly'

Mailcheck::updateWebhook('https://your-app.example/mailchecker/webhook');
Mailcheck::updateWebhook($webhook['url'], rotateSecret: true)['secret'];   // a new secret: put it in .env
Mailcheck::updateWebhook(null);                                            // stop sending
Mailcheck::updateWebhook($webhook['url'], linkStats: 'daily');             // click statistics of your short links

$test = Mailcheck::testWebhook();
$test['ok']; $test['status']; $test['error'];   // true, 200, null
```

After rotating the secret, events signed with the new one are refused (401, then retried) until your app has
it: run `php artisan mailchecker:setup --write-env`, or set `MAILCHECKER_WEBHOOK_SECRET` yourself.

## Click statistics of short links

The Mail Checker can send the clicks of your [short links](links.md) to the same webhook, daily or hourly. It
is off until you ask for it:

```bash
php artisan mailchecker:setup --link-stats=daily    # or hourly, or off
```

(or `Mailcheck::updateWebhook($url, linkStats: 'hourly')`, or "Short link click statistics" on the
application's API tab in the portal).

```json
{
  "id": "01KHQ5J7E0W9TZ2B6V4C8XN3SD",
  "type": "links.clicks",
  "created_at": "2026-12-17T11:10:02Z",
  "application": {"id": "01KHPZZ4RN6C8E9W3V5T7B2XMA", "name": "Shop"},
  "data": {
    "frequency": "hourly",
    "from": "2026-12-17T10:09:00Z",
    "to": "2026-12-17T11:09:00Z",
    "part": 1,
    "parts": 1,
    "links": [
      {"code": "Bc7dFgH", "short_url": "https://rw2.ro/Bc7dFgH", "url": "https://example.com/offer?id=1",
       "reference": "sms-42", "state": "active", "expires_at": null, "created_at": "2026-12-17T10:00:00Z",
       "clicks": 14, "human_clicks": 11, "qr_clicks": 2, "last_clicked_at": "2026-12-17T10:58:31Z",
       "qr": {"svg": "https://rw2.ro/qr/Bc7dFgH.svg", "png": "https://rw2.ro/qr/Bc7dFgH-300.png"}}
    ]
  }
}
```

* `links` are the links clicked between `from` and `to`, each as [the API shows it](links.md#making-a-link).
  The numbers are **totals since the link was made**, not the clicks of that hour or day: a report that is
  lost, late or sent twice is put right by the next one. A link deleted since is reported with
  `state: "deleted"`.
* Nothing clicked: no event. Many links: several events, at most 500 links each (`part` of `parts`).
* Daily reports are sent just after midnight in South Africa, hourly ones ten minutes past the hour. They
  start when you switch them on.
* While your endpoint is failing, no report is made; the first one after it answers again covers the gap.

**What the package does with it.** With [the links table](links.md#a-table-of-your-links) on, the rows of the
reported links are updated (unless a row is already newer than the report). Either way it fires an event you
can listen to:

```php
use Illuminate\Support\Facades\Event;
use MailcheckerTools\Events\LinkClicksReported;

Event::listen(function (LinkClicksReported $report) {
    foreach ($report->links as $link) {
        // $link['code'], $link['reference'], $link['human_clicks'], $link['qr_clicks'], $link['last_clicked_at'], …
    }
    // $report->from, $report->to (UTC, "…Z"), $report->frequency
});
```

Versions before 0.0.10 answer this event with "ignored": update the package before switching the statistics on.

## Missed webhooks

The platform's retries cover most outages. For the rest (a row stuck in `pending` because your queue was
down, a webhook URL that was wrong for a while), schedule the safety net:

```php
Schedule::command('mailchecker:sync')->everyFifteenMinutes();
```

It re-submits checks stuck in `pending` and refreshes unfinished ones from the API: see
[Commands](checks.md#commands).

## In your tests

`Mailcheck::fake()` makes no HTTP, so no webhook arrives: `checkNow()` answers at once, and async checks
stay `queued`. See [Testing](testing.md).

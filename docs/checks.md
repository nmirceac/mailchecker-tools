# Checking email addresses

The Mail Checker asks the address's own mail server whether the mailbox exists, without sending a message.
A check answers `valid`, `invalid` or `unknown`, and says what kind of address it is (catch-all, disposable,
role, free, a likely typo).

* [Three ways to check](#three-ways-to-check)
* [States, results and reasons](#states-results-and-reasons)
* [The answer](#the-answer)
* [Using the API directly](#using-the-api-directly)
* [How fresh a result is](#how-fresh-a-result-is)
* [Your `EmailCheck` model](#your-emailcheck-model)
* [Hooks and events](#hooks-and-events)
* [Validation rule](#validation-rule)
* [Commands](#commands)
* [Errors and limits](#errors-and-limits)

Token abilities: `checks:run` to check, `checks:read` to read checks back.

## Three ways to check

```php
use App\Models\EmailCheck;

$check = EmailCheck::checkNow('someone@example.com');   // waits for the answer (usually 3–4 s, at most 10 s)
$check->isValid(); $check->isInvalid(); $check->isUnknown(); $check->isFinal();

EmailCheck::request('someone@example.com');             // async: queued, the webhook completes it
EmailCheck::requestMany($emails);                        // async, in batches of 100
```

| | When to use it | What happens |
|---|---|---|
| `checkNow()` | a person is waiting (a form, a support screen) | one call from this request; the row is saved with the answer |
| `request()` | nobody is waiting (imports, sign-ups you verify later) | the row is saved as `pending`, a queued job submits it, the [webhook](webhooks.md) completes it |
| `requestMany()` | lists | one queued job per 100 addresses; one webhook per address |

Async checks and hooks run on your queue, so a worker must be running. All three store a row in your
`mailchecker_checks` table; to check without storing anything, [use the API directly](#using-the-api-directly).

Addresses are lower-cased and trimmed. Extra columns of your own can be set as the row is made:

```php
EmailCheck::request($user->email, ['user_id' => $user->id]);
EmailCheck::checkNow($lead->email, ['lead_id' => $lead->id], force: true);   // probe now, whatever is cached
```

## States, results and reasons

| `state` | |
|---|---|
| `pending` | saved here, not yet accepted by the Mail Checker (the job is queued) |
| `queued` | accepted, not probed yet |
| `waiting` | probed, the result is `unknown` (e.g. greylisting) and is being rechecked for up to 30 minutes |
| `completed` | final when `final` is true |
| `failed` | refused (e.g. not an address) or the Mail Checker couldn't be reached |

| `result` | |
|---|---|
| `valid` | the mailbox exists |
| `invalid` | it doesn't, or the domain has no mail server |
| `unknown` | no definite answer (greylisting, timeouts, blocks, or a domain that accepts every address); usually safe to accept |

A sync answer can be `unknown` with `final = false`: the Mail Checker keeps rechecking for up to 30 minutes,
and a webhook completes the row when it knows more.

`reason` says why:

| `reason` | |
|---|---|
| `accepted` | the mail server accepted the mailbox |
| `rejected` | the mail server said there is no such mailbox |
| `no_mx` | the domain has no mail server |
| `unreachable` | the mail server couldn't be reached |
| `greylisted` | the server asked to try again later (rechecked) |
| `temporary` | a temporary failure at the mail server (rechecked) |
| `accept_all` | the domain accepts every address, so this mailbox can't be confirmed (`unknown`, final straight away) |
| `account_found` | a catch-all domain, but Microsoft 365 knows the address as a sign-in name |
| `no_account` | a catch-all domain whose Microsoft 365 directory has no such sign-in name |
| `typo_domain` | a catch-all domain that is a typo of a free provider's (gmai.com for gmail.com) |
| `parked_domain` | a catch-all domain whose mail goes to a parking server |
| `blocked` | the mail server refuses the Mail Checker |
| `relay_denied`, `unknown_banner`, `protocol_error`, `empty_response` | the mail server answered in a way that settles nothing |
| `error` | an error at the Mail Checker |

Every answer also says what the address is (kept in `details`, read with these helpers):

```php
$check->isCatchAll();   // the domain accepts every address, so the mailbox can't be confirmed
                        // (result unknown, reason accept_all, final straight away)
$check->isDisposable(); // a throwaway provider (mailinator, yopmail, …)
$check->isRole();       // info@, support@, sales@, …: a function rather than a person
$check->isFree();       // a personal mailbox (Gmail, Yahoo, Outlook, consumer ISPs like MWEB), not a company domain
$check->didYouMean();   // 'jane@gmail.com' for jane@gamil.com, or null
```

## The answer

The API's check, as `Mailcheck::check()` returns it, as webhooks carry it in `data`, and as your model keeps it
in `details`:

```json
{
  "id": "01JEXAMPLE0000000000000000",
  "email": "someone@example.com",
  "reference": "8a6f0f0e-6c1c-4a57-9d6e-3f2b1c0d9e11",
  "batch_id": null,
  "mode": "sync",
  "state": "completed",
  "result": "valid",
  "reason": "accepted",
  "final": true,
  "cached": false,
  "mx_host": "mx.example.com",
  "smtp_code": 250,
  "smtp_response": "250 2.1.5 OK",
  "checked_at": "2026-12-17T08:15:02Z",
  "requested_at": "2026-12-17T08:14:59Z",
  "completed_at": "2026-12-17T08:15:02Z",
  "catch_all": false,
  "role": false,
  "free": false,
  "disposable": false,
  "did_you_mean": null
}
```

| Field | |
|---|---|
| `id` | the Mail Checker's id of this request (26 characters), `check_id` on your model |
| `reference` | yours: the model makes a UUID. Sending the same reference again returns the same request instead of checking twice |
| `mode` | `sync`, `async` or `batch` |
| `cached` | answered from a recent check of this address (see [How fresh a result is](#how-fresh-a-result-is)) |
| `mx_host`, `smtp_code`, `smtp_response` | the mail server asked and what it said |
| `checked_at` | when the address was probed; `requested_at` and `completed_at` are this request's (UTC) |
| `catch_all` | `true`, `false`, or `null` when it isn't known |

## Using the API directly

Nothing is stored at the time of the call; a check made this way is still recorded in your table when its
webhook arrives.

```php
use MailcheckerTools\Facades\Mailcheck;

$check = Mailcheck::check('someone@example.com');                 // the answer above, plus 'created'
$check = Mailcheck::check('someone@example.com', async: true, reference: $myUuid);
$check = Mailcheck::check('someone@example.com', force: true);    // probe now, even if checked recently
$check = Mailcheck::check('someone@example.com', maxAgeHours: 24); // accept a stored result up to a day old

$check = Mailcheck::getCheck($id);
```

`created` is false when the reference had been used before: the answer is the original request.

**Batches** are always async. Give addresses, or addresses with your references:

```php
$rows = Mailcheck::checkBatch(['a@example.com', 'b@example.com']);
$rows = Mailcheck::checkBatch([
    ['email' => 'a@example.com', 'reference' => 'import-7-row-1'],
    ['email' => 'not an address', 'reference' => 'import-7-row-2'],
]);

$rows[0]['check'];    // the check (state queued), or null
$rows[1]['errors'];   // ['email' => ['…']]: this address was refused, the others go ahead
$rows[0]['index'];    // its position in what you gave; also 'created' and 'batch_id'
```

Any number of addresses can be given: the client sends them 100 at a time (each call has its own `batch_id`).

**Listing** is newest first, with a cursor:

```php
$page = Mailcheck::checks(['result' => 'invalid', 'per_page' => 50]);

$page['data'];          // checks
$page['next_cursor'];   // null on the last page

$next = Mailcheck::checks(['result' => 'invalid', 'per_page' => 50, 'cursor' => $page['next_cursor']]);
```

| Filter | |
|---|---|
| `state` | `queued`, `waiting`, `completed` |
| `result` | `valid`, `invalid`, `unknown` |
| `email`, `reference`, `batch_id` | exact |
| `from`, `to` | requested from (inclusive) and before (exclusive), ISO 8601 |
| `per_page` | 1 to 100, 25 by default |

The Mail Checker keeps check requests for 90 days.

## How fresh a result is

An address checked recently is answered from that check (`cached` is true) instead of asking the mail server
again: a `valid` or `invalid` result for up to 7 days, an `unknown` one for 24 hours.

* `maxAgeHours` (1 to 168) accepts a stored result only if it is at most that old.
* `force: true` probes now, whatever is stored.
* A domain known to accept every address is remembered for 7 days, so its addresses answer `accept_all` at once.

## Your `EmailCheck` model

`php artisan vendor:publish --tag=mailchecker-tools-models` writes `app/Models/EmailCheck.php`, which extends
`MailcheckerTools\Models\EmailCheck`: add relations, columns and scopes there. The table:

| Column | |
|---|---|
| `check_id` | the Mail Checker's id, null while `pending` |
| `reference` | the UUID sent with the check (unique) |
| `email` | lower-cased |
| `mode`, `state`, `result`, `reason`, `final`, `cached`, `mx_host`, `smtp_code` | as in [the answer](#the-answer) |
| `details` | the whole answer, as an array (the flags, `smtp_response`, or `error` after a failure) |
| `requested_at`, `checked_at`, `completed_at` | in your app's time zone |

```php
$check->stateEnum();    // MailcheckerTools\Enums\CheckState: Pending, Queued, Waiting, Completed, Failed
$check->resultEnum();   // MailcheckerTools\Enums\CheckResult: Valid, Invalid, Unknown, or null
$check->details['smtp_response'] ?? null;
```

A final result is never replaced by a non-final one, so a late or repeated webhook can't undo an answer.

The model class, table, database connection and queue can be changed: see
[Configuration](configuration.md#settings).

## Hooks and events

When a check gets its final result (by webhook, `checkNow()` or `mailchecker:sync`):

* `afterCheckCompleted()` on your model runs on the queue, if you define it (tried 3 times);
* `MailcheckerTools\Events\EmailCheckCompleted` is fired, with the model as `$event->check`.

```php
class EmailCheck extends \MailcheckerTools\Models\EmailCheck
{
    public function afterCheckCompleted(): void
    {
        if ($this->isInvalid()) { /* … */ }
    }
}
```

Both happen once per check, when it first becomes final.

## Validation rule

```php
use MailcheckerTools\Rules\DeliverableEmail;

$request->validate([
    'email' => ['required', 'email', new DeliverableEmail],
    // stricter: unknown fails too, and so does an unreachable Mail Checker
    'work_email' => ['required', 'email', new DeliverableEmail(allowUnknown: false, failOpen: false)],
]);
```

The rule makes a sync check (it stores no `EmailCheck` row) and keeps the result per address.

| Argument | Default | `.env` |
|---|---|---|
| `allowUnknown` | true: `unknown` passes | `MAILCHECKER_RULE_ALLOW_UNKNOWN` |
| `failOpen` | true: the value passes when the Mail Checker can't be reached (a warning is logged) | `MAILCHECKER_RULE_FAIL_OPEN` |
| `cacheMinutes` | 1440 (a day); 0 = off | `MAILCHECKER_RULE_CACHE_MINUTES` |
| `allowDisposable` | true: throwaway addresses pass | `MAILCHECKER_RULE_ALLOW_DISPOSABLE` |

It fails, in this order, with:

| When | Message |
|---|---|
| the Mail Checker refuses the value as an address | The :attribute must be a valid email address. |
| the Mail Checker can't be reached and `failOpen` is false | The :attribute could not be verified right now. Please try again later. |
| `invalid` | The :attribute does not exist. Please check the address. |
| disposable and `allowDisposable` is false | The :attribute is a disposable address. Please use a permanent one. |
| `unknown` and `allowUnknown` is false | The :attribute could not be verified. |

An `unknown` result that isn't final yet is not cached, so the next attempt asks again.

## Commands

```bash
php artisan mailchecker:check someone@example.com            # checkNow(): prints address, result, reason, final, cached
php artisan mailchecker:check someone@example.com --force    # probe now, whatever is stored
php artisan mailchecker:check someone@example.com --async    # request(): the result arrives by webhook
```

If your app was down for a while and missed webhooks, schedule the safety net:

```php
Schedule::command('mailchecker:sync')->everyFifteenMinutes();
```

`mailchecker:sync` re-submits checks stuck in `pending` for more than 10 minutes and refreshes unfinished
ones from the API. `--days=3` limits it to checks created in the last days, `--limit=500` to that many rows a
run.

## Errors and limits

* Errors throw `MailcheckerTools\Client\MailcheckApiException` (`status`, `errors`, `isRetryable()`): 422 when
  the value isn't an address, 429 over the limit, 0 when no worker could be reached. See
  [Configuration](configuration.md#errors).
* The application's per-minute limit (600 unless changed in the portal) counts requests and also addresses
  checked: a batch of 100 uses 100.
* A queued submission that fails is tried 5 times (after 10 s, 1 min, 5 min and 15 min), then the row is
  `failed` with the error in `details`.
* Every check carries its reference, so a call retried on the other worker never checks an address twice.

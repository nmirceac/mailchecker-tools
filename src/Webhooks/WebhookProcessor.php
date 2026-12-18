<?php

namespace MailcheckerTools\Webhooks;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MailcheckerTools\Events\DomainReported;
use MailcheckerTools\Events\LinkClicksReported;
use MailcheckerTools\Events\WebshotChanged;
use MailcheckerTools\Events\WebshotCompleted;
use MailcheckerTools\MailcheckerTools;
use MailcheckerTools\Models\EmailCheck;
use MailcheckerTools\Storage\LinkStore;

/**
 * Handles a verified webhook event:
 *   {"id", "type", "created_at", "application": {"id", "name"}, "data": {…a check, link statistics, a webshot…}}
 * Returns what happened, for the response body and for logs.
 */
class WebhookProcessor
{
    /** @param  array<string, mixed>  $event */
    public function process(array $event): string
    {
        return match ($event['type'] ?? null) {
            'webhook.test' => 'tested',
            'check.completed' => $this->check((array) ($event['data'] ?? [])),
            'links.clicks' => $this->linkClicks((array) ($event['data'] ?? [])),
            'webshot.completed' => $this->webshot((array) ($event['data'] ?? [])),
            'webshot.changed' => $this->webshotChanged((array) ($event['data'] ?? [])),
            'domain.reported' => $this->domainReported((array) ($event['data'] ?? [])),
            default => 'ignored',
        };
    }

    /**
     * Applies a check resource (webhook data, or GET /checks/{id} from mailchecker:sync).
     * A check this app didn't save (made with the client directly) is recorded too.
     *
     * @param  array<string, mixed>  $data
     */
    public function check(array $data): string
    {
        if (! isset($data['id'], $data['email'])) {
            Log::warning('mailchecker-tools: check event without id/email', ['data' => $data]);

            return 'invalid';
        }

        $class = MailcheckerTools::checkModel();
        $check = $class::query()->where('check_id', $data['id'])->first()
            ?? (isset($data['reference']) && Str::isUuid((string) $data['reference'])
                ? $class::query()->where('reference', $data['reference'])->first()
                : null);

        if ($check === null) {
            /** @var EmailCheck $check */
            $check = new $class([
                'email' => Str::lower((string) $data['email']),
                'reference' => isset($data['reference']) && Str::isUuid((string) $data['reference']) ? $data['reference'] : (string) Str::uuid(),
            ]);
            $check->applyApiCheck($data);

            return 'created';
        }

        return $check->applyApiCheck($data) ? 'updated' : 'unchanged';
    }

    /**
     * Click statistics of the app's short links: {"frequency", "from", "to", "part", "parts", "links": [link…]},
     * each link as the API shows it, with its totals since it was made. Kept in the links table when it is on
     * (LinkStore), and announced with LinkClicksReported either way.
     *
     * @param  array<string, mixed>  $data
     */
    public function linkClicks(array $data): string
    {
        $links = array_values(array_filter((array) ($data['links'] ?? []), 'is_array'));
        $stored = app(LinkStore::class)->applyReport(['links' => $links] + $data);

        event(new LinkClicksReported(
            $links,
            isset($data['from']) ? (string) $data['from'] : null,
            isset($data['to']) ? (string) $data['to'] : null,
            (string) ($data['frequency'] ?? 'daily'),
        ));

        return count($links).' links, '.$stored.' stored';
    }

    /**
     * A webshot that was still being taken when the API answered: announced with WebshotCompleted.
     *
     * @param  array<string, mixed>  $data
     */
    public function webshot(array $data): string
    {
        event(new WebshotCompleted($data));

        return 'webshot '.(string) ($data['status'] ?? 'unknown');
    }

    /**
     * A watched page changed: announced with WebshotChanged.
     *
     * @param  array<string, mixed>  $data  {watch, webshot, previous}
     */
    public function webshotChanged(array $data): string
    {
        event(new WebshotChanged((array) ($data['watch'] ?? []), (array) ($data['webshot'] ?? []), (array) ($data['previous'] ?? [])));

        return 'page changed';
    }

    /**
     * A domain report done after the API answered: announced with DomainReported.
     *
     * @param  array<string, mixed>  $data
     */
    public function domainReported(array $data): string
    {
        if (! isset($data['id'], $data['domain'])) {
            Log::warning('mailchecker-tools: domain.reported event without id/domain', ['data' => $data]);

            return 'invalid';
        }
        event(new DomainReported($data));

        return 'domain reported';
    }
}

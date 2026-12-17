<?php

namespace MailcheckerTools\Storage;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use MailcheckerTools\MailcheckerTools;
use MailcheckerTools\Models\ShortLink;
use Throwable;

/**
 * The app's own table of the short links it made (mailchecker.links.store, table mailchecker_links). Every
 * link the API answers with is kept; a URL and reference shortened before are answered from here without a
 * call; the clicks follow the platform's links.clicks webhook events and mailchecker:sync-links.
 *
 * The table is never allowed to break a page: when it can't be read or written, the platform is asked as if
 * the table were off.
 */
class LinkStore
{
    public function enabled(): bool
    {
        return (bool) config('mailchecker.links.store', false);
    }

    /** A destination and reference as one key: `request_key` (the URL as asked for) and `url_key` (as stored). */
    public static function key(string $url, ?string $reference): string
    {
        return sha1(trim($url)."\n".(string) $reference);
    }

    /**
     * The stored link that answers a request (what POST links takes: url, reference?, expires_at?, unique?), as
     * the API would answer it, with "existing" => true; null when the platform has to be asked: nothing stored,
     * a link that no longer redirects, a "unique" request, or a request for a later end than the link has (the
     * platform is what makes a link last longer).
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>|null
     */
    public function find(array $request): ?array
    {
        if (! $this->enabled() || ! empty($request['unique']) || blank($request['url'] ?? null)) {
            return null;
        }
        $key = self::key((string) $request['url'], isset($request['reference']) ? (string) $request['reference'] : null);

        try {
            $rows = ShortLink::query()->where('is_unique', false)->whereNull('deleted_at')
                ->where(fn ($query) => $query->where('request_key', $key)->orWhere('url_key', $key))
                ->orderByDesc('id')->limit(5)->get();
        } catch (Throwable $e) {
            $this->unusable($e);

            return null;
        }

        $until = isset($request['expires_at']) ? self::time((string) $request['expires_at']) : null;
        if (isset($request['expires_at']) && $until === null) {
            return null; // not a date: the platform says so
        }
        foreach ($rows as $row) {
            if ($row->isLive() && ($row->expires_at === null || ($until !== null && $until->lessThanOrEqualTo($row->expires_at)))) {
                return $row->toLink() + ['existing' => true];
            }
        }

        return null;
    }

    /**
     * Keep a link the API answered with (also its clicks, as of now).
     *
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>|null  $request  what was asked, when the link answers a shorten() call
     */
    public function remember(array $link, ?array $request = null): void
    {
        if ($this->enabled()) {
            $this->store($link, now(), $request);
        }
    }

    /**
     * Keep the links of a links.clicks event: their clicks are as of the event's `to`. A link whose row is
     * newer than that (another event, or an API answer since) keeps what it has.
     *
     * @param  array<string, mixed>  $data  the event's data
     * @return int rows written
     */
    public function applyReport(array $data): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $asOf = self::time((string) ($data['to'] ?? '')) ?? now();
        $written = 0;
        foreach ((array) ($data['links'] ?? []) as $link) {
            if (is_array($link) && $this->store($link, $asOf, null, onlyNewer: true)) {
                $written++;
            }
        }

        return $written;
    }

    /** The link was deleted on the platform: it is no answer any more, and stays in the table as deleted. */
    public function forget(string $code): void
    {
        if (! $this->enabled()) {
            return;
        }
        try {
            ShortLink::query()->where('code', trim($code))->update(['state' => 'deleted', 'deleted_at' => now(), 'request_key' => null]);
        } catch (Throwable $e) {
            $this->unusable($e);
        }
    }

    /**
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>|null  $request
     */
    private function store(array $link, Carbon $asOf, ?array $request, bool $onlyNewer = false): bool
    {
        $code = trim((string) ($link['code'] ?? ''));
        if ($code === '' || blank($link['short_url'] ?? null) || blank($link['url'] ?? null)) {
            return false;
        }

        try {
            $row = ShortLink::query()->where('code', $code)->first() ?? new ShortLink(['code' => $code]);
            if ($onlyNewer && $row->exists && $row->stats_at !== null && $row->stats_at->greaterThan($asOf)) {
                return false;
            }

            $reference = isset($link['reference']) ? (string) $link['reference'] : null;
            $state = (string) ($link['state'] ?? 'active');
            $row->fill([
                'short_url' => (string) $link['short_url'],
                'url' => (string) $link['url'],
                'reference' => $reference,
                'url_key' => self::key((string) $link['url'], $reference),
                'state' => $state,
                'expires_at' => MailcheckerTools::localTime(isset($link['expires_at']) ? (string) $link['expires_at'] : null),
                'clicks' => (int) ($link['clicks'] ?? 0),
                'human_clicks' => (int) ($link['human_clicks'] ?? 0),
                'qr_clicks' => (int) ($link['qr_clicks'] ?? 0),
                'last_clicked_at' => MailcheckerTools::localTime(isset($link['last_clicked_at']) ? (string) $link['last_clicked_at'] : null),
                'made_at' => MailcheckerTools::localTime(isset($link['created_at']) ? (string) $link['created_at'] : null) ?? $row->made_at,
                'stats_at' => $asOf,
                'deleted_at' => $state === 'deleted' ? ($row->deleted_at ?? now()) : null,
            ]);
            if ($request !== null) {
                $row->request_key = self::key((string) ($request['url'] ?? $link['url']), isset($request['reference']) ? (string) $request['reference'] : null);
                $row->is_unique = $row->is_unique || ! empty($request['unique']);
            }
            // A link pointed elsewhere, or deleted, is no longer the answer to what was once asked for.
            if ($row->exists && ($row->isDirty('url') || $state === 'deleted') && $request === null) {
                $row->request_key = null;
            }
            $row->save();

            return true;
        } catch (Throwable $e) {
            $this->unusable($e);

            return false;
        }
    }

    /** A date as the API takes it; without a time zone it is UTC, as on the platform. */
    private static function time(string $date): ?Carbon
    {
        try {
            return $date === '' ? null : Carbon::parse($date, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }

    private function unusable(Throwable $e): void
    {
        Log::warning('mailchecker-tools: the links table can\'t be used (published and migrated?): '.$e->getMessage());
    }
}

<?php

namespace MailcheckerTools\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A short link this app made through the Mail Checker (mailchecker.links.store), with its clicks as of
 * `stats_at`: kept up to date by the platform's links.clicks webhook events and by mailchecker:sync-links.
 *
 * @property int $id
 * @property string $code case-sensitive
 * @property string $short_url
 * @property string $url the destination, as the platform stores it
 * @property string|null $reference
 * @property string|null $request_key
 * @property string $url_key
 * @property bool $is_unique
 * @property string $state active, expired, disabled or deleted
 * @property Carbon|null $expires_at
 * @property int $clicks every opening
 * @property int $human_clicks without programs (link previews, scanners, crawlers)
 * @property int $qr_clicks people's openings through the QR code
 * @property Carbon|null $last_clicked_at
 * @property Carbon|null $stats_at
 * @property Carbon|null $made_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ShortLink extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['state' => 'active', 'is_unique' => false, 'clicks' => 0, 'human_clicks' => 0, 'qr_clicks' => 0];

    /** A property, not casts(): the method only exists from Laravel 11. */
    protected $casts = [
        'is_unique' => 'boolean',
        'clicks' => 'integer',
        'human_clicks' => 'integer',
        'qr_clicks' => 'integer',
        'expires_at' => 'datetime',
        'last_clicked_at' => 'datetime',
        'stats_at' => 'datetime',
        'made_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return (string) config('mailchecker.links.table', 'mailchecker_links');
    }

    public function getConnectionName(): ?string
    {
        return config('mailchecker.links.connection') ?: parent::getConnectionName();
    }

    /** Whether its short URL redirects, as far as this app knows. */
    public function isLive(): bool
    {
        return $this->deleted_at === null && $this->state === 'active' && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * The link as the API shows it (times in UTC, "…Z"). The QR code's addresses follow from the short URL.
     *
     * @return array<string, mixed>
     */
    public function toLink(): array
    {
        $zulu = fn (?Carbon $time): ?string => $time?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        $base = substr($this->short_url, 0, max(0, strlen($this->short_url) - strlen($this->code) - 1));

        return [
            'code' => $this->code,
            'short_url' => $this->short_url,
            'url' => $this->url,
            'reference' => $this->reference,
            'state' => $this->state === 'active' && $this->expires_at !== null && $this->expires_at->isPast() ? 'expired' : $this->state,
            'expires_at' => $zulu($this->expires_at),
            'created_at' => $zulu($this->made_at),
            'clicks' => $this->clicks,
            'human_clicks' => $this->human_clicks,
            'qr_clicks' => $this->qr_clicks,
            'last_clicked_at' => $zulu($this->last_clicked_at),
            'qr' => ['svg' => "{$base}/qr/{$this->code}.svg", 'png' => "{$base}/qr/{$this->code}-300.png"],
        ];
    }
}

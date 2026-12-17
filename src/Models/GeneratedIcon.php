<?php

namespace MailcheckerTools\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An icon this app asked the Mail Checker for, with its permanent URL (mailchecker.icons.store). One row per
 * icon and parameters as asked for; `uses` counts how often the app took the URL.
 *
 * @property int $id
 * @property string $request_key
 * @property string $icon the icon's slug
 * @property array<string, mixed>|null $params
 * @property string $url
 * @property string $format
 * @property int $width
 * @property int $height
 * @property int|null $bytes
 * @property string $hash
 * @property int $uses
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GeneratedIcon extends Model
{
    protected $guarded = ['id'];

    /** A property, not casts(): the method only exists from Laravel 11. */
    protected $casts = [
        'params' => 'array',
        'width' => 'integer',
        'height' => 'integer',
        'bytes' => 'integer',
        'uses' => 'integer',
        'last_used_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return (string) config('mailchecker.icons.table', 'mailchecker_icons');
    }

    public function getConnectionName(): ?string
    {
        return config('mailchecker.icons.connection') ?: parent::getConnectionName();
    }

    /**
     * As Mailcheck::icon() answers; `cached` is true: the platform is not asked.
     *
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}
     */
    public function toIcon(): array
    {
        return ['url' => $this->url, 'format' => $this->format, 'width' => $this->width, 'height' => $this->height, 'bytes' => $this->bytes, 'hash' => $this->hash, 'cached' => true];
    }
}

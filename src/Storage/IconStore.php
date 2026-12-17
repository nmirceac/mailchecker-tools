<?php

namespace MailcheckerTools\Storage;

use Illuminate\Support\Facades\Log;
use MailcheckerTools\Models\GeneratedIcon;
use Throwable;

/**
 * The app's own table of the icons it asked for (mailchecker.icons.store, table mailchecker_icons): an icon and
 * its parameters are asked of the platform once, and found here from then on, for good (the URLs are permanent).
 *
 * Uses are counted without a write per call: they are tallied here and written when the request, the queued
 * job or the command ends (flush()), one UPDATE per icon. The table is never allowed to break a page: when it
 * can't be read or written, the platform is asked as if the table were off.
 */
class IconStore
{
    /** @var array<string, array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}> found in this request, by request key */
    private array $found = [];

    /** @var array<string, int> uses not written yet, by request key */
    private array $uses = [];

    public function enabled(): bool
    {
        return (bool) config('mailchecker.icons.store', false);
    }

    /**
     * The key of an icon and its parameters as asked for; the order of the parameters doesn't matter.
     *
     * @param  array<string, mixed>  $options
     */
    public static function key(string $icon, array $options = []): string
    {
        return sha1((string) json_encode(self::sorted(['icon' => trim($icon)] + $options)));
    }

    /**
     * The stored icon, or the one $render gets from the platform, which is stored.
     *
     * @param  array<string, mixed>  $options
     * @param  callable(): array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}  $render
     * @return array{url: string, format: string, width: int, height: int, bytes: int|null, hash: string, cached: bool}
     */
    public function remember(string $icon, array $options, callable $render): array
    {
        $key = self::key($icon, $options);

        if (! isset($this->found[$key])) {
            try {
                $row = GeneratedIcon::query()->where('request_key', $key)->first();
            } catch (Throwable $e) {
                $this->unusable($e);

                return $render();
            }
            if ($row !== null) {
                $this->found[$key] = $row->toIcon();
            }
        }
        if (isset($this->found[$key])) {
            $this->used($key);

            return $this->found[$key];
        }

        $result = $render();
        if ($result['url'] === '') {
            return $result;
        }

        try {
            // Two requests at once: the second one's insert finds the row there.
            GeneratedIcon::query()->firstOrCreate(['request_key' => $key], [
                'icon' => trim($icon),
                'params' => $options === [] ? null : self::sorted($options),
                'url' => $result['url'],
                'format' => $result['format'],
                'width' => $result['width'],
                'height' => $result['height'],
                'bytes' => $result['bytes'],
                'hash' => $result['hash'],
            ]);
            $this->found[$key] = ['cached' => true] + $result;
            $this->used($key);
        } catch (Throwable $e) {
            $this->unusable($e);
        }

        return $result;
    }

    /** An own icon was uploaded again or deleted: its next URL comes from the platform (a new drawing, a new URL). */
    public function forget(string $slug): void
    {
        if (! $this->enabled()) {
            return;
        }
        $slug = trim($slug);
        try {
            $keys = GeneratedIcon::query()->where('icon', $slug)->pluck('request_key')->all();
            GeneratedIcon::query()->where('icon', $slug)->delete();
            foreach ($keys as $key) {
                unset($this->found[(string) $key], $this->uses[(string) $key]);
            }
        } catch (Throwable $e) {
            $this->unusable($e);
        }
    }

    /** Write the uses counted since the last time. Called when a request, a queued job or a command ends. */
    public function flush(): void
    {
        $uses = $this->uses;
        $this->uses = [];
        if ($uses === []) {
            return;
        }
        try {
            foreach ($uses as $key => $times) {
                GeneratedIcon::query()->where('request_key', $key)->increment('uses', $times, ['last_used_at' => now()]);
            }
        } catch (Throwable $e) {
            $this->unusable($e);
        }
    }

    private function used(string $key): void
    {
        if (config('mailchecker.icons.count_uses', true)) {
            $this->uses[$key] = ($this->uses[$key] ?? 0) + 1;
        }
    }

    private function unusable(Throwable $e): void
    {
        Log::warning('mailchecker-tools: the icons table can\'t be used (published and migrated?): '.$e->getMessage());
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sorted(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => is_array($v) ? self::sorted($v) : $v, $value);
    }
}

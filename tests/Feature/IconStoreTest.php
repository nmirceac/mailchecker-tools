<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Models\GeneratedIcon;
use MailcheckerTools\Storage\IconStore;
use MailcheckerTools\Tests\TestCase;

/** mailchecker.icons.store: the icons the app asked for are kept in its own table, with how often they are used. */
class IconStoreTest extends TestCase
{
    private const URL = 'https://icons.weanswer.it/icons/3f/facebook-3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e.png';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 12:00:00');
        config(['mailchecker.icons.store' => true]);
    }

    /** @return array<string, mixed> */
    private function apiIcon(string $url = self::URL): array
    {
        return ['data' => ['url' => $url, 'format' => 'png', 'width' => 40, 'height' => 40, 'bytes' => 1159, 'hash' => '3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e'], 'meta' => ['cached' => false, 'worker' => 'ck1']];
    }

    public function test_an_icon_is_asked_for_once_and_found_in_the_table_from_then_on(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        $first = Mailcheck::icon(' facebook ', ['size' => 40, 'shape' => 'circle', 'colors' => ['#ffffff']]);
        $this->assertFalse($first['cached']);

        $row = GeneratedIcon::query()->sole();
        $this->assertSame(
            ['facebook', ['colors' => ['#ffffff'], 'shape' => 'circle', 'size' => 40], self::URL, 'png', 40, 40, 1159, '3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e'],
            [$row->icon, $row->params, $row->url, $row->format, $row->width, $row->height, $row->bytes, $row->hash],
        );
        $this->assertSame(IconStore::key('facebook', ['shape' => 'circle', 'colors' => ['#ffffff'], 'size' => 40]), $row->request_key, 'the order of the parameters does not matter');

        // Another request of the app: the table answers, whatever the order of the parameters.
        $this->app->forgetScopedInstances();
        $again = Mailcheck::icon('facebook', ['shape' => 'circle', 'colors' => ['#ffffff'], 'size' => 40]);
        $this->assertSame(['url' => self::URL, 'format' => 'png', 'width' => 40, 'height' => 40, 'bytes' => 1159, 'hash' => '3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e', 'cached' => true], $again);
        $this->assertSame(self::URL, Mailcheck::iconUrl('facebook', ['size' => 40, 'shape' => 'circle', 'colors' => ['#ffffff']]));
        Http::assertSentCount(1);
        $this->assertNull(Cache::get('mailchecker-tools:icon:'.$row->request_key), 'the cache is not used while the table is on');

        // Other parameters are another icon.
        Mailcheck::iconUrl('facebook', ['size' => 64]);
        Http::assertSentCount(2);
        $this->assertSame(2, GeneratedIcon::query()->count());
    }

    public function test_uses_are_counted_and_written_when_the_request_ends(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        foreach (range(1, 5) as $n) {
            Mailcheck::iconUrl('facebook', ['size' => 40]);
        }
        $this->assertSame(0, GeneratedIcon::query()->sole()->uses, 'no write per call');

        $this->app->terminate();
        $row = GeneratedIcon::query()->sole();
        $this->assertSame([5, '2026-12-17 12:00:00'], [$row->uses, $row->last_used_at?->toDateTimeString()]);

        // The next request adds to it; nothing used, nothing written.
        $this->app->forgetScopedInstances();
        Carbon::setTestNow('2026-12-18 08:00:00');
        Mailcheck::iconUrl('facebook', ['size' => 40]);
        app(IconStore::class)->flush();
        app(IconStore::class)->flush();
        $this->assertSame([6, '2026-12-18 08:00:00'], [$row->refresh()->uses, $row->last_used_at?->toDateTimeString()]);
        Http::assertSentCount(1);

        config(['mailchecker.icons.count_uses' => false]);
        Mailcheck::iconUrl('facebook', ['size' => 40]);
        app(IconStore::class)->flush();
        $this->assertSame(6, $row->refresh()->uses);
    }

    public function test_an_own_icon_uploaded_again_or_deleted_is_asked_for_again(): void
    {
        Http::fake([
            self::API.'/icons/render' => Http::sequence()->push($this->apiIcon('https://icons.weanswer.it/icons/aa/logo-old.png'))->push($this->apiIcon())->push($this->apiIcon('https://icons.weanswer.it/icons/bb/logo-new.png')),
            self::API.'/icons' => Http::response(['data' => ['slug' => 'logo'], 'meta' => ['created' => false, 'warnings' => []]]),
            self::API.'/icons/logo' => Http::response(null, 204),
        ]);

        $this->assertSame('https://icons.weanswer.it/icons/aa/logo-old.png', Mailcheck::iconUrl('logo', ['size' => 40]));
        Mailcheck::iconUrl('facebook', ['size' => 40]);

        Mailcheck::uploadIcon('logo', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->assertSame(['facebook'], GeneratedIcon::query()->pluck('icon')->all(), 'only that icon\'s rows are forgotten');
        $this->assertSame('https://icons.weanswer.it/icons/bb/logo-new.png', Mailcheck::iconUrl('logo', ['size' => 40]), 'a new drawing has a new URL');

        Mailcheck::deleteIcon('logo');
        $this->assertSame(['facebook'], GeneratedIcon::query()->pluck('icon')->all());
    }

    public function test_without_its_table_the_platform_is_asked_as_before(): void
    {
        Schema::drop('mailchecker_icons');
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        $this->assertSame(self::URL, Mailcheck::iconUrl('facebook'));
        $this->assertSame(self::URL, Mailcheck::iconUrl('facebook'));
        $this->app->terminate();
        Http::assertSentCount(2);
    }

    public function test_switched_off_nothing_is_written(): void
    {
        config(['mailchecker.icons.store' => false]);
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        Mailcheck::iconUrl('facebook');
        Mailcheck::iconUrl('facebook');
        $this->app->terminate();

        Http::assertSentCount(1);   // the cache, as before
        $this->assertSame(0, GeneratedIcon::query()->count());
    }

    public function test_the_fake_fills_the_table_too(): void
    {
        $fake = Mailcheck::fake();

        $url = Mailcheck::iconUrl('facebook', ['size' => 40]);
        $this->assertSame($url, Mailcheck::iconUrl('facebook', ['size' => 40]));
        app(IconStore::class)->flush();

        $row = GeneratedIcon::query()->sole();
        $this->assertSame(['facebook', $url, 2], [$row->icon, $row->url, $row->uses]);
        $fake->assertIconRendered('facebook', 2);   // what the app asked for, from the table or not

        $fake->uploadIcon('facebook', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->assertSame(0, GeneratedIcon::query()->count());
    }

    public function test_a_request_never_seen_goes_to_the_platform_with_its_parameters(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        Mailcheck::icon('facebook', ['size' => 40]);

        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/icons/render' && $r->data() === ['icon' => 'facebook', 'size' => 40]);
    }
}

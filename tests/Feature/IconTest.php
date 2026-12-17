<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Tests\TestCase;

class IconTest extends TestCase
{
    private const URL = 'https://icons.weanswer.it/icons/3f/facebook-3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e.png';

    /** @return array<string, mixed> */
    private function apiIcon(bool $cached = false): array
    {
        return [
            'data' => ['url' => self::URL, 'format' => 'png', 'width' => 40, 'height' => 40, 'bytes' => 1159, 'hash' => '3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e'],
            'meta' => ['cached' => $cached, 'worker' => 'ck1'],
        ];
    }

    public function test_an_icon_posts_its_parameters_and_returns_the_url(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        $icon = app(MailcheckClient::class)->icon(' facebook ', ['shape' => 'circle', 'shape_color' => '#1877f2', 'size' => 40, 'colors' => ['#ffffff']]);

        $this->assertSame(['url' => self::URL, 'format' => 'png', 'width' => 40, 'height' => 40, 'bytes' => 1159, 'hash' => '3f9a1c0e2b7d4a6f8c1e5d3b9a7f2c4e', 'cached' => false], $icon);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/icons/render'
            && $r->data() === ['icon' => 'facebook', 'shape' => 'circle', 'shape_color' => '#1877f2', 'size' => 40, 'colors' => ['#ffffff']]);
    }

    public function test_urls_are_kept_in_the_cache_whatever_the_order_of_the_parameters(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon())]);

        $this->assertSame(self::URL, Mailcheck::iconUrl('facebook', ['size' => 40, 'shape' => 'circle']));
        $this->assertSame(self::URL, Mailcheck::iconUrl('facebook', ['shape' => 'circle', 'size' => 40]));
        Http::assertSentCount(1);

        Mailcheck::iconUrl('facebook', ['shape' => 'square', 'size' => 40]);
        Http::assertSentCount(2);

        $uncached = new MailcheckClient(self::API, 'test-token', iconCacheMinutes: 0);
        $uncached->iconUrl('facebook', ['size' => 40, 'shape' => 'circle']);
        Http::assertSentCount(3);
    }

    public function test_an_unknown_icon_or_a_bad_parameter_throws(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response(['error' => ['message' => 'There is no icon with this slug (see GET /api/v2/icons).', 'status' => 422, 'errors' => ['icon' => ['There is no icon with this slug (see GET /api/v2/icons).']]]], 422)]);

        try {
            Mailcheck::iconUrl('nope');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(['icon' => ['There is no icon with this slug (see GET /api/v2/icons).']], $e->errors);
        }
    }

    public function test_listing_uploading_and_deleting(): void
    {
        Http::fake([
            self::API.'/icons?*' => Http::response(['data' => [['slug' => 'facebook', 'own' => false]], 'meta' => ['total' => 7, 'page' => 2, 'per_page' => 1]]),
            self::API.'/icons/our-logo' => Http::response(null, 204),
            self::API.'/icons' => Http::response(['data' => ['slug' => 'our-logo', 'own' => true], 'meta' => ['created' => true, 'warnings' => ['script']]], 201),
        ]);

        $this->assertSame(['data' => [['slug' => 'facebook', 'own' => false]], 'total' => 7, 'page' => 2, 'per_page' => 1],
            Mailcheck::icons(['search' => 'facebook', 'brand' => true, 'own' => false, 'page' => 2, 'per_page' => 1, 'kind' => null]));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::API.'/icons?search=facebook&brand=1&own=0&page=2&per_page=1');

        $this->assertSame(['data' => ['slug' => 'our-logo', 'own' => true], 'created' => true, 'warnings' => ['script']],
            Mailcheck::uploadIcon('our-logo', '<svg/>', ['mono' => true]));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->data() === ['slug' => 'our-logo', 'svg' => '<svg/>', 'mono' => true]);

        Mailcheck::deleteIcon('our-logo');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::API.'/icons/our-logo');
    }

    public function test_the_fake_draws_lists_and_uploads(): void
    {
        $fake = Mailcheck::fake()->withIcons(['broken' => new MailcheckApiException('Icons cannot be drawn on this worker right now.', 503)]);

        $first = Mailcheck::icon('facebook', ['shape' => 'circle', 'size' => 40]);
        $again = Mailcheck::icon('facebook', ['size' => 40, 'shape' => 'circle']);
        $this->assertSame($first['url'], $again['url']);
        $this->assertMatchesRegularExpression('~^https://icons\.example\.test/icons/[0-9a-f]{2}/facebook-[0-9a-f]{32}\.png$~', $first['url']);
        $this->assertSame([false, true, 40], [$first['cached'], $again['cached'], $first['width']]);
        $this->assertStringEndsWith('.jpg', Mailcheck::iconUrl('x', ['format' => 'jpeg']));

        $fake->assertIconRendered('facebook', 2);
        $fake->assertIconRendered(fn (string $icon, array $options) => ($options['format'] ?? null) === 'jpeg');
        try {
            Mailcheck::iconUrl('nope');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(422, $e->status);
        }
        try {
            Mailcheck::iconUrl('broken');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(503, $e->status);
        }

        $this->assertSame(['created' => true, 'warnings' => []], array_diff_key(Mailcheck::uploadIcon('our-logo', '<svg/>', ['name' => 'Ours']), ['data' => 1]));
        $fake->assertIconUploaded('our-logo');
        $this->assertSame('our-logo', Mailcheck::icons()['data'][0]['slug'], 'own first');
        $this->assertSame(['facebook'], array_column(Mailcheck::icons(['search' => 'face'])['data'], 'slug'));
        $this->assertNotSame('', Mailcheck::iconUrl('our-logo'));
        Mailcheck::deleteIcon('our-logo');
        $this->assertSame(0, Mailcheck::icons(['own' => true])['total']);

        $none = Mailcheck::fake();
        $none->assertNoIconRenders();
    }

    public function test_the_command_prints_the_url(): void
    {
        Http::fake([self::API.'/icons/render' => Http::response($this->apiIcon(cached: true))]);

        $this->artisan('mailchecker:icon', ['icon' => 'facebook', '--shape' => 'circle', '--color' => ['ffffff'], '--size' => 40])
            ->expectsOutputToContain(self::URL)
            ->expectsOutputToContain('png, 40 × 40, 1,159 bytes')
            ->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r->data() === ['icon' => 'facebook', 'size' => 40, 'colors' => ['#ffffff'], 'shape' => 'circle']);
    }
}

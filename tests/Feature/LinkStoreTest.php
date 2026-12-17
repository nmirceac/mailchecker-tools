<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Events\LinkClicksReported;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Models\ShortLink;
use MailcheckerTools\Tests\TestCase;

/**
 * mailchecker.links.store: the short links the app made are kept in its own table, answer for a URL shortened
 * before, and follow the platform's links.clicks webhook events.
 */
class LinkStoreTest extends TestCase
{
    private const URL = 'https://example.com/offer?id=1';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 12:00:00');
        config(['mailchecker.links.store' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function apiLink(array $overrides = []): array
    {
        $code = (string) ($overrides['code'] ?? 'Bc7dFgH');

        return $overrides + [
            'code' => $code, 'short_url' => 'https://rw2.ro/'.$code, 'url' => self::URL, 'reference' => 'sms-42', 'state' => 'active',
            'expires_at' => null, 'created_at' => '2026-12-17T10:00:00Z', 'clicks' => 0, 'human_clicks' => 0, 'qr_clicks' => 0,
            'last_clicked_at' => null, 'qr' => ['svg' => "https://rw2.ro/qr/{$code}.svg", 'png' => "https://rw2.ro/qr/{$code}-300.png"],
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    private function fakeShorten(array $overrides = [], bool $existing = false): void
    {
        Http::fake([self::API.'/links' => Http::response(['data' => $this->apiLink($overrides), 'meta' => ['existing' => $existing, 'worker' => 'ck1']], $existing ? 200 : 201)]);
    }

    public function test_a_link_is_kept_and_answers_for_the_same_url_and_reference_without_a_call(): void
    {
        $this->fakeShorten();

        // The URL as the app writes it; the platform stores it in one form.
        $first = Mailcheck::shorten(' HTTPS://Example.com/offer?id=1 ', 'sms-42');
        $this->assertFalse($first['existing']);

        $row = ShortLink::query()->sole();
        $this->assertSame(
            ['Bc7dFgH', 'https://rw2.ro/Bc7dFgH', self::URL, 'sms-42', 'active', null, false, '2026-12-17 10:00:00', '2026-12-17 12:00:00'],
            [$row->code, $row->short_url, $row->url, $row->reference, $row->state, $row->expires_at, $row->is_unique, $row->made_at?->toDateTimeString(), $row->stats_at?->toDateTimeString()],
        );

        // Asked again as written, and as stored: the table answers with the link as the API shows it.
        $this->assertSame($this->apiLink() + ['existing' => true], Mailcheck::shorten('HTTPS://Example.com/offer?id=1', 'sms-42'));
        $this->assertSame('https://rw2.ro/Bc7dFgH', Mailcheck::shortUrl(self::URL, 'sms-42'));
        Http::assertSentCount(1);

        // Another reference is another link.
        Mailcheck::shortUrl(self::URL, 'sms-43');
        Http::assertSentCount(2);
    }

    public function test_when_the_platform_is_still_asked(): void
    {
        $this->fakeShorten(['expires_at' => '2027-01-31T20:00:00Z']);
        Mailcheck::shorten(self::URL, 'sms-42', '2027-01-31T20:00:00Z');
        $asked = 1;

        // The same end or an earlier one: the link lasts long enough already.
        Mailcheck::shorten(self::URL, 'sms-42', '2027-01-31T20:00:00Z');
        Mailcheck::shorten(self::URL, 'sms-42', '2027-01-15 08:00:00');
        Http::assertSentCount($asked);

        // A later end, or none (never): only the platform makes a link last longer.
        Mailcheck::shorten(self::URL, 'sms-42', '2027-06-30T00:00:00Z');
        Mailcheck::shorten(self::URL, 'sms-42');
        // A link of its own every time.
        Mailcheck::shorten(self::URL, 'sms-42', '2027-01-31T20:00:00Z', unique: true);
        Http::assertSentCount($asked += 3);

        // A unique link is never the answer to another request.
        $this->assertTrue(ShortLink::query()->sole()->is_unique);
        Mailcheck::shorten(self::URL, 'sms-42', '2027-01-15T00:00:00Z');
        Http::assertSentCount(++$asked);

        // A link that no longer redirects: ended, disabled, deleted.
        $row = ShortLink::query()->sole();
        $row->update(['is_unique' => false]);
        Mailcheck::shorten(self::URL, 'sms-42', '2027-01-15T00:00:00Z');
        Http::assertSentCount($asked);
        foreach ([['state' => 'disabled'], ['state' => 'active', 'expires_at' => '2026-12-17 11:00:00'], ['expires_at' => '2027-01-31 20:00:00', 'deleted_at' => now()]] as $change) {
            $row->update($change);
            Mailcheck::shorten(self::URL, 'sms-42', '2026-12-25T00:00:00Z');
            Http::assertSentCount(++$asked);
        }
    }

    public function test_many_urls_ask_only_for_the_ones_not_kept(): void
    {
        $this->fakeShorten(['code' => 'Aaaaaa2', 'url' => 'https://example.com/a', 'reference' => null]);
        Mailcheck::shortUrl('https://example.com/a');

        Http::fake([self::API.'/links/batch' => Http::response(['data' => [
            $this->apiLink(['code' => 'Bbbbbb2', 'url' => 'https://example.com/b', 'reference' => null]) + ['existing' => false],
            $this->apiLink(['code' => 'Cccccc2', 'url' => 'https://example.com/c', 'reference' => 'r-1']) + ['existing' => true],
        ], 'meta' => ['total' => 2, 'created' => 1, 'existing' => 1, 'worker' => 'ck1']])]);

        $links = Mailcheck::shortenMany(['https://example.com/b', 'https://example.com/a', ['url' => 'https://example.com/c', 'reference' => 'r-1']]);

        $this->assertSame([['Bbbbbb2', false], ['Aaaaaa2', true], ['Cccccc2', true]], array_map(fn (array $l) => [$l['code'], $l['existing']], $links), 'in the order given');
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/links/batch'
            && $r->data() === ['items' => [['url' => 'https://example.com/b'], ['url' => 'https://example.com/c', 'reference' => 'r-1']]]);
        $this->assertSame(['Aaaaaa2', 'Bbbbbb2', 'Cccccc2'], ShortLink::query()->orderBy('code')->pluck('code')->all());

        // All kept: no call at all.
        Http::fake(fn () => $this->fail('The platform was asked.'));
        $this->assertCount(3, Mailcheck::shortenMany(['https://example.com/a', 'https://example.com/b', ['url' => 'https://example.com/c', 'reference' => 'r-1']]));
    }

    public function test_an_error_in_a_batch_names_the_position_in_the_list_given(): void
    {
        $this->fakeShorten(['code' => 'Aaaaaa2', 'url' => 'https://example.com/a', 'reference' => null]);
        Mailcheck::shortUrl('https://example.com/a');
        Http::fake([self::API.'/links/batch' => Http::response(['error' => ['message' => 'The items.1.url field must be a valid URL.', 'status' => 422, 'errors' => ['items.1.url' => ['The items.1.url field must be a valid URL.']]]], 422)]);

        try {
            Mailcheck::shortenMany(['https://example.com/a', 'https://example.com/b', 'nonsense']);
            $this->fail('No exception.');
        } catch (MailcheckApiException $e) {
            $this->assertSame(['items.2.url' => ['The items.2.url field must be a valid URL.']], $e->errors);
        }
    }

    public function test_reading_changing_and_deleting_a_link_keep_the_row_up_to_date(): void
    {
        $this->fakeShorten();
        Mailcheck::shortUrl(self::URL, 'sms-42');
        $row = ShortLink::query()->sole();

        Http::fake([
            self::API.'/links/Bc7dFgH?days=30' => Http::response(['data' => $this->apiLink(['clicks' => 9, 'human_clicks' => 7, 'qr_clicks' => 2, 'last_clicked_at' => '2026-12-17T11:30:00Z']) + ['stats' => ['clicks' => 9]]]),
            self::API.'/links?state=disabled' => Http::response(['data' => [$this->apiLink(['state' => 'disabled']), $this->apiLink(['code' => 'Other22', 'url' => 'https://example.com/other', 'reference' => null, 'state' => 'disabled'])], 'meta' => ['total' => 2, 'page' => 1, 'per_page' => 100]]),
            self::API.'/links/Bc7dFgH' => Http::sequence()->push(['data' => $this->apiLink(['url' => 'https://example.com/elsewhere', 'clicks' => 9])])->push(null, 204),
        ]);

        $this->assertSame(9, Mailcheck::link('Bc7dFgH')['stats']['clicks']);
        $this->assertSame([9, 7, 2, '2026-12-17 11:30:00'], [$row->refresh()->clicks, $row->human_clicks, $row->qr_clicks, $row->last_clicked_at?->toDateTimeString()]);

        Mailcheck::links(['state' => 'disabled']);
        $this->assertSame(['disabled', 2], [$row->refresh()->state, ShortLink::query()->count()]);

        // Pointed elsewhere: no longer the answer for the URL it was made for.
        Mailcheck::updateLink('Bc7dFgH', ['url' => 'https://example.com/elsewhere', 'disabled' => false]);
        $this->assertSame(['https://example.com/elsewhere', 'active', null], [$row->refresh()->url, $row->state, $row->request_key]);

        Mailcheck::deleteLink('Bc7dFgH');
        $this->assertSame('deleted', $row->refresh()->state);
        $this->assertNotNull($row->deleted_at);
    }

    public function test_click_statistics_from_the_webhook_update_the_rows_and_fire_an_event(): void
    {
        Event::fake([LinkClicksReported::class]);
        $this->fakeShorten();
        Mailcheck::shortUrl(self::URL, 'sms-42');
        $row = ShortLink::query()->sole();
        Carbon::setTestNow('2026-12-17 13:10:00');

        $report = fn (string $to, array $links) => ['type' => 'links.clicks', 'data' => ['frequency' => 'hourly', 'from' => '2026-12-17T12:09:00Z', 'to' => $to, 'part' => 1, 'parts' => 1, 'links' => $links]];
        $this->postWebhook($report('2026-12-17T13:09:00Z', [
            $this->apiLink(['clicks' => 14, 'human_clicks' => 11, 'qr_clicks' => 2, 'last_clicked_at' => '2026-12-17T12:58:31Z']),
            $this->apiLink(['code' => 'bc7dfgh', 'url' => 'https://example.com/other', 'reference' => null, 'clicks' => 3, 'human_clicks' => 3]),   // made elsewhere; codes differ by case alone
            $this->apiLink(['code' => 'Gone222', 'url' => 'https://example.com/gone', 'reference' => null, 'state' => 'deleted', 'clicks' => 1]),
        ]))->assertOk()->assertJson(['ok' => true, 'result' => '3 links, 3 stored']);

        $this->assertSame(
            [14, 11, 2, '2026-12-17 12:58:31', '2026-12-17 13:09:00', 'active'],
            [$row->refresh()->clicks, $row->human_clicks, $row->qr_clicks, $row->last_clicked_at?->toDateTimeString(), $row->stats_at?->toDateTimeString(), $row->state],
        );
        $this->assertSame(3, ShortLink::query()->count());
        $this->assertSame([3, 'https://example.com/other'], [ShortLink::query()->where('code', 'bc7dfgh')->sole()->clicks, ShortLink::query()->where('code', 'bc7dfgh')->sole()->url]);
        $this->assertNotNull(ShortLink::query()->where('code', 'Gone222')->sole()->deleted_at);
        Event::assertDispatched(fn (LinkClicksReported $e) => count($e->links) === 3 && $e->links[0]['human_clicks'] === 11
            && [$e->from, $e->to, $e->frequency] === ['2026-12-17T12:09:00Z', '2026-12-17T13:09:00Z', 'hourly']);

        // An older report arriving late changes nothing; a newer one does.
        $this->postWebhook($report('2026-12-17T12:09:00Z', [$this->apiLink(['clicks' => 5, 'human_clicks' => 4])]))->assertJson(['result' => '1 links, 0 stored']);
        $this->assertSame(14, $row->refresh()->clicks);
        $this->postWebhook($report('2026-12-17T14:09:00Z', [$this->apiLink(['clicks' => 20, 'human_clicks' => 15, 'qr_clicks' => 2])]))->assertJson(['result' => '1 links, 1 stored']);
        $this->assertSame([20, 15], [$row->refresh()->clicks, $row->human_clicks]);

        // The kept link still answers, with its clicks.
        Http::fake(fn () => $this->fail('The platform was asked.'));
        $this->assertSame([20, 2], [Mailcheck::shorten(self::URL, 'sms-42')['clicks'], Mailcheck::shorten(self::URL, 'sms-42')['qr_clicks']]);
    }

    public function test_switched_off_nothing_is_kept_but_the_event_is_fired(): void
    {
        config(['mailchecker.links.store' => false]);
        Event::fake([LinkClicksReported::class]);
        $this->fakeShorten();

        Mailcheck::shortUrl(self::URL, 'sms-42');
        Mailcheck::shortUrl(self::URL, 'sms-42');
        Http::assertSentCount(2);
        $this->postWebhook(['type' => 'links.clicks', 'data' => ['frequency' => 'daily', 'from' => '2026-12-16T22:09:00Z', 'to' => '2026-12-17T22:09:00Z', 'links' => [$this->apiLink(['clicks' => 2])]]])
            ->assertOk()->assertJson(['result' => '1 links, 0 stored']);

        $this->assertSame(0, ShortLink::query()->count());
        Event::assertDispatched(fn (LinkClicksReported $e) => $e->frequency === 'daily' && $e->links[0]['clicks'] === 2);
    }

    public function test_without_its_table_the_platform_is_asked_as_before(): void
    {
        Schema::drop('mailchecker_links');
        $this->fakeShorten();

        $this->assertSame('https://rw2.ro/Bc7dFgH', Mailcheck::shortUrl(self::URL, 'sms-42'));
        $this->assertSame('https://rw2.ro/Bc7dFgH', Mailcheck::shortUrl(self::URL, 'sms-42'));
        Http::assertSentCount(2);
        $this->postWebhook(['type' => 'links.clicks', 'data' => ['to' => '2026-12-17T13:09:00Z', 'links' => [$this->apiLink()]]])->assertOk();
    }

    public function test_sync_links_copies_every_link_page_by_page(): void
    {
        $page = fn (int $n, array $codes) => Http::response(['data' => array_map(fn (string $code) => $this->apiLink(['code' => $code, 'url' => "https://example.com/{$code}", 'reference' => null, 'clicks' => 3]), $codes), 'meta' => ['total' => 3, 'page' => $n, 'per_page' => 2]]);
        Http::fake([
            self::API.'/links?page=1&per_page=100' => $page(1, ['Aaaaaa2', 'Bbbbbb2']),
            self::API.'/links?page=2&per_page=100' => $page(2, ['Cccccc2']),
        ]);

        $this->artisan('mailchecker:sync-links')->expectsOutputToContain('3 links are up to date')->assertSuccessful();

        $this->assertSame(['Aaaaaa2' => 3, 'Bbbbbb2' => 3, 'Cccccc2' => 3], ShortLink::query()->orderBy('code')->pluck('clicks', 'code')->all());
        Http::assertSentCount(2);

        config(['mailchecker.links.store' => false]);
        $this->artisan('mailchecker:sync-links')->expectsOutputToContain('MAILCHECKER_LINKS_STORE')->assertFailed();
    }

    public function test_setup_switches_the_click_statistics_on(): void
    {
        $settings = fn (string $stats) => ['data' => ['url' => 'http://localhost/mailchecker/webhook', 'secret' => self::SECRET, 'events' => ['check.completed', 'links.clicks', 'webhook.test'], 'link_stats' => $stats]];
        Http::fake([
            self::API.'/webhook' => Http::sequence()->push($settings('off'))->push($settings('daily')),
            self::API.'/webhook/test' => Http::response(['data' => ['ok' => true, 'status' => 200, 'error' => null]]),
        ]);

        $this->artisan('mailchecker:setup', ['--link-stats' => 'daily'])->expectsOutputToContain('Click statistics of short links: daily')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->data() === ['url' => 'http://localhost/mailchecker/webhook', 'rotate_secret' => false, 'link_stats' => 'daily']);
        $this->assertSame('off', Mailcheck::fake()->webhook()['link_stats']);
        $this->assertSame('hourly', Mailcheck::updateWebhook('https://example.com/hook', false, 'hourly')['link_stats']);
        $this->assertSame('hourly', Mailcheck::updateWebhook('https://example.com/hook')['link_stats'], 'left alone when not given');
    }

    public function test_the_fake_fills_the_table_too(): void
    {
        $fake = Mailcheck::fake();

        $url = Mailcheck::shortUrl(self::URL, 'sms-42');
        $this->assertSame($url, Mailcheck::shortUrl(self::URL, 'sms-42'));
        $this->assertEquals(['existing' => true, 'qr_clicks' => 0], array_intersect_key(Mailcheck::shorten(self::URL, 'sms-42'), ['existing' => true, 'qr_clicks' => true]));

        $row = ShortLink::query()->sole();
        $this->assertSame([$url, self::URL, 'sms-42'], [$row->short_url, $row->url, $row->reference]);
        $fake->assertShortened(self::URL, 3);   // what the app asked for, from the table or not

        Mailcheck::shortenMany([self::URL, ['url' => self::URL, 'reference' => 'sms-42'], 'https://example.com/b']);
        $this->assertSame(3, ShortLink::query()->count());

        Mailcheck::deleteLink($row->code);
        $this->assertSame('deleted', $row->refresh()->state);
    }
}

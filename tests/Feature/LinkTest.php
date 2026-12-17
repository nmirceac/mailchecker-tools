<?php

namespace MailcheckerTools\Tests\Feature;

use DateTimeImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Testing\FakeMailcheckClient;
use MailcheckerTools\Tests\TestCase;

class LinkTest extends TestCase
{
    private const SHORT = 'https://rw2.ro/Bc7dFgH';

    private const URL = 'https://example.com/offer?id=1';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function apiLink(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'Bc7dFgH', 'short_url' => self::SHORT, 'url' => self::URL, 'reference' => 'sms-42', 'state' => 'active',
            'expires_at' => '2027-01-31T20:00:00Z', 'created_at' => '2026-12-17T10:00:00Z', 'clicks' => 0, 'human_clicks' => 0,
            'last_clicked_at' => null, 'qr' => ['svg' => 'https://rw2.ro/qr/Bc7dFgH.svg', 'png' => 'https://rw2.ro/qr/Bc7dFgH-300.png'],
        ];
    }

    public function test_shortening_posts_the_link_and_returns_it(): void
    {
        Http::fake([self::API.'/links' => Http::response(['data' => $this->apiLink(), 'meta' => ['existing' => false, 'worker' => 'ck1']], 201)]);

        $link = app(MailcheckClient::class)->shorten(' '.self::URL.' ', 'sms-42', new DateTimeImmutable('2027-01-31 22:00:00', new \DateTimeZone('Africa/Johannesburg')), unique: true);

        $this->assertSame($this->apiLink() + ['existing' => false], $link);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/links'
            && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r->data() === ['url' => self::URL, 'reference' => 'sms-42', 'expires_at' => '2027-01-31T20:00:00Z', 'unique' => true]);
    }

    public function test_the_short_url_of_a_link_the_application_already_had_and_no_local_cache(): void
    {
        Http::fake([self::API.'/links' => Http::response(['data' => $this->apiLink(['reference' => null, 'expires_at' => null, 'clicks' => 4]), 'meta' => ['existing' => true, 'worker' => 'ck2']])]);

        $this->assertSame(self::SHORT, Mailcheck::shortUrl(self::URL));
        Http::assertSent(fn (Request $r) => $r->data() === ['url' => self::URL]);   // what wasn't given is left out

        $this->assertTrue(Mailcheck::shorten(self::URL, expiresAt: '2027-01-31T20:00:00Z')['existing']);
        Http::assertSent(fn (Request $r) => $r->data() === ['url' => self::URL, 'expires_at' => '2027-01-31T20:00:00Z']);
        Http::assertSentCount(2);   // the platform returns the same link: nothing is kept here
    }

    public function test_a_url_that_cannot_be_shortened_throws(): void
    {
        Http::fake([self::API.'/links' => Http::response(['error' => ['message' => 'The url field must be a valid URL.', 'status' => 422, 'errors' => ['url' => ['The url field must be a valid URL.']]]], 422)]);

        try {
            Mailcheck::shortUrl('ftp://example.com/file');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(['url' => ['The url field must be a valid URL.']], $e->errors);
        }
    }

    public function test_many_urls_go_in_one_call_and_come_back_in_order(): void
    {
        Http::fake([self::API.'/links/batch' => Http::response([
            'data' => [$this->apiLink(['existing' => true]), $this->apiLink(['code' => 'Xy3zQrT', 'short_url' => 'https://rw2.ro/Xy3zQrT', 'reference' => '7', 'existing' => false])],
            'meta' => ['total' => 2, 'created' => 1, 'existing' => 1, 'worker' => 'ck1'],
        ])]);

        $links = Mailcheck::shortenMany(['first' => self::URL, ['url' => self::URL, 'reference' => 7, 'expires_at' => '2027-01-31T20:00:00Z', 'unique' => true]]);

        $this->assertSame([self::SHORT, 'https://rw2.ro/Xy3zQrT'], array_column($links, 'short_url'));
        $this->assertSame([true, false], array_column($links, 'existing'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/links/batch' && $r->data() === ['items' => [
            ['url' => self::URL],
            ['url' => self::URL, 'reference' => '7', 'expires_at' => '2027-01-31T20:00:00Z', 'unique' => true],
        ]]);

        $this->assertSame([], Mailcheck::shortenMany([]));
        Http::assertSentCount(1);
    }

    public function test_more_than_a_hundred_are_split_and_errors_keep_the_position_in_the_list(): void
    {
        $sizes = [];
        Http::fake([self::API.'/links/batch' => function (Request $r) use (&$sizes) {
            $sizes[] = count($r->data()['items']);
            if (count($sizes) === 4) {   // the second chunk of the second list, where "nope" is item 50
                return Http::response(['error' => ['message' => 'The items.50.url field must be a valid URL.', 'status' => 422, 'errors' => ['items.50.url' => ['The items.50.url field must be a valid URL.']]]], 422);
            }

            return Http::response(['data' => array_map(fn (array $item) => $this->apiLink(['url' => $item['url'], 'existing' => false]), $r->data()['items']), 'meta' => []]);
        }]);

        $urls = array_map(fn (int $n) => "https://example.com/{$n}", range(0, 149));
        $links = Mailcheck::shortenMany($urls);
        $this->assertSame([100, 50], $sizes);
        $this->assertSame($urls, array_column($links, 'url'));

        try {
            Mailcheck::shortenMany([...$urls, 'nope']);
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(['items.150.url' => ['The items.150.url field must be a valid URL.']], $e->errors);
            $this->assertSame('The items.150.url field must be a valid URL.', $e->getMessage());
            $this->assertSame(422, $e->status);
        }
        $this->assertSame([100, 50, 100, 51], $sizes);
    }

    public function test_listing_reading_changing_and_deleting(): void
    {
        $stats = ['period_days' => 7, 'clicks' => 4, 'human_clicks' => 3, 'unique_visitors' => 2, 'days' => [['day' => '2026-12-17', 'clicks' => 4, 'human_clicks' => 3]], 'sources' => [['name' => 'QR code', 'clicks' => 1]]];
        Http::fake([
            self::API.'/links?*' => Http::response(['data' => [$this->apiLink()], 'meta' => ['total' => 3, 'page' => 2, 'per_page' => 1]]),
            self::API.'/links/Bc7dFgH?*' => Http::response(['data' => $this->apiLink(['clicks' => 4, 'stats' => $stats])]),
            self::API.'/links/Bc7dFgH' => fn (Request $r) => $r->method() === 'DELETE'
                ? Http::response(null, 204)
                : Http::response(['data' => $this->apiLink(['state' => 'disabled', 'expires_at' => null])]),
        ]);

        $this->assertSame(['data' => [$this->apiLink()], 'total' => 3, 'page' => 2, 'per_page' => 1],
            Mailcheck::links(['reference' => 'sms-42', 'state' => 'active', 'search' => null, 'page' => 2, 'per_page' => 1]));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::API.'/links?reference=sms-42&state=active&page=2&per_page=1');

        $link = Mailcheck::link('Bc7dFgH', 7);
        $this->assertSame([4, $stats], [$link['clicks'], $link['stats']]);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::API.'/links/Bc7dFgH?days=7');

        $this->assertSame('disabled', Mailcheck::updateLink('Bc7dFgH', ['disabled' => true, 'expires_at' => null])['state']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->url() === self::API.'/links/Bc7dFgH' && $r->data() === ['disabled' => true, 'expires_at' => null]);
        Mailcheck::updateLink('Bc7dFgH', ['url' => 'https://example.com/new', 'expires_at' => new DateTimeImmutable('2027-03-01 00:00:00 UTC')]);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->data() === ['url' => 'https://example.com/new', 'expires_at' => '2027-03-01T00:00:00Z']);

        Mailcheck::deleteLink('Bc7dFgH');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::API.'/links/Bc7dFgH');
    }

    public function test_a_code_that_is_not_the_applications_throws_404(): void
    {
        Http::fake([self::API.'/links/*' => Http::response(['error' => ['message' => 'The application has no link with this code.', 'status' => 404]], 404)]);

        try {
            Mailcheck::link('nope123');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(404, $e->status);
        }

        try {
            Mailcheck::fake()->link('nope123');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame([404, 'The application has no link with this code.'], [$e->status, $e->getMessage()]);
        }
    }

    public function test_the_fake_shortens_lists_and_changes(): void
    {
        $fake = Mailcheck::fake()->withLinks([
            'https://example.com/down' => new MailcheckApiException('Short links are not set up on this server.', 503),
            'https://example.com/known' => ['code' => 'Bc7dFgH', 'short_url' => self::SHORT, 'clicks' => 4, 'stats' => ['clicks' => 4]],
        ]);

        $first = Mailcheck::shorten(self::URL, 'sms-42', '2027-01-31T22:00:00+02:00');
        $this->assertMatchesRegularExpression('~^https://short\.example\.test/[A-Za-z0-9]{7}$~', $first['short_url']);
        $this->assertSame(FakeMailcheckClient::SHORT_URL."/qr/{$first['code']}.svg", $first['qr']['svg']);
        $this->assertSame([self::URL, 'sms-42', 'active', '2027-01-31T20:00:00Z', 0, false], [$first['url'], $first['reference'], $first['state'], $first['expires_at'], $first['clicks'], $first['existing']]);

        // The same URL and reference: the same link, with the later end date (none: it never ends).
        $again = Mailcheck::shorten(self::URL, 'sms-42', '2027-06-30T00:00:00Z');
        $this->assertSame([$first['code'], true, '2027-06-30T00:00:00Z'], [$again['code'], $again['existing'], $again['expires_at']]);
        $this->assertSame('2027-06-30T00:00:00Z', Mailcheck::shorten(self::URL, 'sms-42', '2027-01-01T00:00:00Z')['expires_at']);
        $this->assertNull(Mailcheck::shorten(self::URL, 'sms-42')['expires_at']);
        $this->assertSame($first['short_url'], Mailcheck::shortUrl(self::URL, 'sms-42'));
        $this->assertSame($first['short_url'], (new FakeMailcheckClient)->shortUrl(self::URL, 'sms-42'), 'the same code in every test');

        // Another reference, or unique: another link.
        $other = Mailcheck::shortUrl(self::URL, 'sms-43');
        $unique = [Mailcheck::shortUrl(self::URL, 'sms-42', unique: true), Mailcheck::shortUrl(self::URL, 'sms-42', unique: true)];
        $this->assertCount(4, array_unique([$first['short_url'], $other, ...$unique]));
        $this->assertSame($first['short_url'], Mailcheck::shortUrl(self::URL, 'sms-42'), 'never a unique one');

        $fake->assertShortened(self::URL, 9);
        $fake->assertShortened(fn (string $url, ?string $reference, array $request) => $reference === 'sms-43' && ! $request['unique']);
        $this->assertSame(self::SHORT, Mailcheck::shortUrl('https://example.com/known'));

        $refused = [
            'ftp://example.com/a' => 'The URL must start with http:// or https://.',
            'not a url' => 'The URL must start with http:// or https://.',
            'https://user:secret@example.com/' => 'The URL must not hold a user name or password.',
            $first['short_url'] => 'The URL points at this service.',
            'https://rw2.ro/Bc7dFgH' => 'The URL points at this service.',
            'https://CK1.weanswer.it/check.php' => 'The URL points at this service.',
        ];
        foreach ($refused as $url => $message) {
            try {
                Mailcheck::shortUrl($url);
                $this->fail("no exception for {$url}");
            } catch (MailcheckApiException $e) {
                $this->assertSame([422, ['url' => [$message]], $message], [$e->status, $e->errors, $e->getMessage()]);
            }
        }
        try {
            Mailcheck::shortUrl('https://example.com/past', expiresAt: '2020-01-01');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(['expires_at'], array_keys($e->errors));
        }
        try {
            Mailcheck::shortUrl('https://example.com/down');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(503, $e->status);
        }

        // Newest first; reference, search and state filter.
        $this->assertSame(5, Mailcheck::links()['total']);
        $this->assertSame('Bc7dFgH', Mailcheck::links()['data'][0]['code']);
        $this->assertSame([$first['code']], array_column(Mailcheck::links(['reference' => 'sms-42', 'per_page' => 1, 'page' => 3])['data'], 'code'));
        $this->assertSame(['Bc7dFgH'], array_column(Mailcheck::links(['search' => 'KNOWN'])['data'], 'code'));

        $read = Mailcheck::link('Bc7dFgH', 7);
        $this->assertSame([4, 7, 4, 0, 7, []], [$read['clicks'], $read['stats']['period_days'], $read['stats']['clicks'], $read['stats']['human_clicks'], count($read['stats']['days']), $read['stats']['countries']]);
        $this->assertSame(now()->utc()->toDateString(), $read['stats']['days'][6]['day']);
        $this->assertArrayNotHasKey('stats', Mailcheck::links(['search' => 'known'])['data'][0]);

        $this->assertSame('disabled', Mailcheck::updateLink('Bc7dFgH', ['disabled' => true])['state']);
        $this->assertSame(['Bc7dFgH'], array_column(Mailcheck::links(['state' => 'disabled'])['data'], 'code'));
        $changed = Mailcheck::updateLink('Bc7dFgH', ['disabled' => false, 'url' => 'https://example.com/new', 'expires_at' => now()->addDay()]);
        $this->assertSame(['active', 'https://example.com/new'], [$changed['state'], $changed['url']]);

        // As for a new link: the URL must be one, the end date in the future (or null), disabled true or false.
        foreach ([['expires_at' => now()->subMinute()], ['expires_at' => '2020-01-01'], ['url' => 'ftp://example.com/a'], ['disabled' => 'yes']] as $changes) {
            try {
                Mailcheck::updateLink('Bc7dFgH', $changes);
                $this->fail('no exception for '.json_encode($changes));
            } catch (MailcheckApiException $e) {
                $this->assertSame([422, array_keys($changes)], [$e->status, array_keys($e->errors)]);
            }
        }
        $this->assertSame($changed, Mailcheck::updateLink('Bc7dFgH', []), 'nothing was changed');

        $this->travel(2)->days();
        $this->assertSame('expired', Mailcheck::link('Bc7dFgH')['state']);
        $this->assertSame('disabled', Mailcheck::updateLink('Bc7dFgH', ['disabled' => true])['state'], 'disabled and expired: disabled');
        $this->assertSame('expired', Mailcheck::updateLink('Bc7dFgH', ['disabled' => false])['state']);
        $this->assertSame('active', Mailcheck::updateLink('Bc7dFgH', ['expires_at' => null])['state']);

        Mailcheck::deleteLink('Bc7dFgH');
        foreach ([fn () => Mailcheck::link('Bc7dFgH'), fn () => Mailcheck::updateLink('Bc7dFgH', ['disabled' => true]), fn () => Mailcheck::deleteLink('Bc7dFgH')] as $call) {
            try {
                $call();
                $this->fail('no exception');
            } catch (MailcheckApiException $e) {
                $this->assertSame(404, $e->status);
            }
        }

        Mailcheck::fake()->assertNothingShortened();
    }

    public function test_the_fake_makes_many_or_none(): void
    {
        $fake = Mailcheck::fake();
        $known = Mailcheck::shortUrl('https://example.com/a', 'r1');

        $links = Mailcheck::shortenMany(['https://example.com/b', ['url' => 'https://example.com/a', 'reference' => 'r1'], ['url' => 'https://example.com/a', 'reference' => 'r1', 'unique' => true]]);
        $this->assertSame([false, true, false], array_column($links, 'existing'));
        $this->assertSame($known, $links[1]['short_url']);
        $this->assertCount(3, $fake->links);

        try {
            Mailcheck::shortenMany(['https://example.com/c', 'nope', ['url' => 'https://example.com/d', 'expires_at' => '2020-01-01']]);
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame([422, ['items.1.url', 'items.2.expires_at']], [$e->status, array_keys($e->errors)]);
        }
        $this->assertCount(3, $fake->links, 'nothing is made unless every item is valid');
        $fake->assertShortened('https://example.com/a', 3);
    }

    public function test_the_command_prints_the_short_url(): void
    {
        Http::fake([self::API.'/links' => Http::response(['data' => $this->apiLink(['clicks' => 4]), 'meta' => ['existing' => true, 'worker' => 'ck1']])]);

        $this->artisan('mailchecker:shorten', ['url' => self::URL, '--reference' => 'sms-42', '--expires' => '2027-01-31T20:00:00Z'])
            ->expectsOutputToContain(self::SHORT)
            ->expectsOutputToContain('2027-01-31T20:00:00Z')
            ->expectsOutputToContain('before (the same link as then), 4 click(s) so far')
            ->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r->data() === ['url' => self::URL, 'reference' => 'sms-42', 'expires_at' => '2027-01-31T20:00:00Z']);
    }

    public function test_the_command_reports_a_refused_url(): void
    {
        Mailcheck::fake();

        $this->artisan('mailchecker:shorten', ['url' => 'ftp://example.com/file', '--unique' => true])
            ->expectsOutputToContain('The URL must start with http:// or https://.')
            ->assertFailed();
    }
}

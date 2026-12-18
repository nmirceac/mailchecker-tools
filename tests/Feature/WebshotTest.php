<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Events\WebshotChanged;
use MailcheckerTools\Events\WebshotCompleted;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Tests\TestCase;

class WebshotTest extends TestCase
{
    private const ID = '01KCRA2N5VJ4Q8X3M7T9W2B6ZD';

    private const IMAGE = 'https://shots.weanswer.it/webshots/01kcra2n5vj4q8x3m7t9w2b6zd-k3m9x2q8w7t4v6b1n5c0z8y3.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        MailcheckClient::$webshotPollMilliseconds = 1;
    }

    /** @param  array<string, mixed>  $with */
    private function apiWebshot(array $with = []): array
    {
        return array_replace([
            'id' => self::ID, 'status' => 'completed', 'source' => 'url', 'url' => 'https://example.com/', 'final_url' => 'https://example.com/',
            'page_status' => 200, 'title' => 'Example Domain', 'partial' => false, 'format' => 'jpeg', 'image_url' => self::IMAGE,
            'width' => 1280, 'height' => 800, 'bytes' => 70648, 'pages' => null, 'thumbnail_url' => null, 'thumbnail_width' => null,
            'thumbnail_height' => null, 'options' => ['format' => 'jpeg', 'width' => 1280, 'height' => 800], 'error' => null,
            'created_at' => '2026-12-18T13:00:00Z', 'taken_at' => '2026-12-18T13:00:02Z', 'expires_at' => '2027-03-18T13:00:02Z',
        ], $with);
    }

    public function test_a_webshot_posts_its_options_and_returns_the_webshot(): void
    {
        Http::fake([self::API.'/webshots' => Http::response(['data' => $this->apiWebshot(), 'meta' => ['reused' => false, 'worker' => 'ck1']])]);

        $webshot = Mailcheck::webshot(' https://example.com/ ', ['full_page' => true, 'thumbnail_width' => 300, 'quality' => null]);

        $this->assertSame('completed', $webshot['status']);
        $this->assertSame(self::IMAGE, $webshot['image_url']);
        $this->assertFalse($webshot['reused']);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/webshots'
            && $r->data() === ['url' => 'https://example.com/', 'full_page' => true, 'thumbnail_width' => 300, 'wait' => 20]);

        $this->assertSame(self::IMAGE, Mailcheck::webshotUrl('https://example.com/'));
    }

    public function test_a_webshot_still_being_taken_is_asked_for_again(): void
    {
        Http::fake([
            self::API.'/webshots' => Http::response(['data' => $this->apiWebshot(['status' => 'pending', 'image_url' => null, 'taken_at' => null]), 'meta' => ['reused' => true, 'worker' => 'ck2']], 202),
            self::API.'/webshots/'.self::ID => Http::sequence()
                ->push(['data' => $this->apiWebshot(['status' => 'pending', 'image_url' => null])])
                ->push(['data' => $this->apiWebshot()]),
        ]);

        $webshot = Mailcheck::webshotOfHtml('<h1>Invoice</h1>', ['format' => 'pdf'], timeout: 30);

        $this->assertSame(['completed', self::IMAGE, true], [$webshot['status'], $webshot['image_url'], $webshot['reused']]);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->data() === ['html' => '<h1>Invoice</h1>', 'format' => 'pdf', 'wait' => 20]);
        Http::assertSentCount(3);
    }

    public function test_a_failed_or_late_webshot_has_no_url(): void
    {
        Http::fake([self::API.'/webshots' => Http::sequence()
            ->push(['data' => $this->apiWebshot(['status' => 'failed', 'image_url' => null, 'error' => ['code' => 'dns', 'message' => 'The page\'s host name (nowhere.example) has no address.']]), 'meta' => ['reused' => false]])
            ->push(['data' => $this->apiWebshot(['status' => 'pending', 'image_url' => null]), 'meta' => ['reused' => false]], 202),
        ]);

        try {
            Mailcheck::webshotUrl('https://nowhere.example/');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame([422, 'The page\'s host name (nowhere.example) has no address.'], [$e->status, $e->getMessage()]);
        }

        try {
            Mailcheck::webshotUrl('https://slow.example/', timeout: 0);
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(504, $e->status);
            $this->assertStringContainsString(self::ID, $e->getMessage());
        }
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && ($r->data()['wait'] ?? null) === 0);
    }

    public function test_list_read_and_delete(): void
    {
        Http::fake([
            self::API.'/webshots/'.self::ID => Http::sequence()->push(['data' => $this->apiWebshot()])->push(null, 204),
            self::API.'/webshots*' => Http::response(['data' => [$this->apiWebshot()], 'meta' => ['total' => 1, 'page' => 1, 'per_page' => 100]]),
        ]);

        $this->assertSame(['data' => [$this->apiWebshot()], 'total' => 1, 'page' => 1, 'per_page' => 100], Mailcheck::webshots(['status' => 'completed', 'search' => '']));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::API.'/webshots?status=completed');
        $this->assertSame(self::IMAGE, Mailcheck::getWebshot(' '.self::ID)['image_url']);
        Mailcheck::deleteWebshot(self::ID);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::API.'/webshots/'.self::ID);
    }

    public function test_the_fake_answers_and_records(): void
    {
        $fake = Mailcheck::fake()->withWebshots(['https://slow.example/' => ['status' => 'failed', 'error' => ['code' => 'timeout', 'message' => 'The page did not answer in time.']]]);

        $webshot = Mailcheck::webshot('https://example.com/', ['format' => 'png', 'scale' => 2, 'thumbnail_width' => 200]);
        $this->assertSame(['completed', 'png', 2560, 1600, 200, 125], [$webshot['status'], $webshot['format'], $webshot['width'], $webshot['height'], $webshot['thumbnail_width'], $webshot['thumbnail_height']]);
        $this->assertStringEndsWith('.png', (string) $webshot['image_url']);
        $this->assertSame($webshot['id'], Mailcheck::getWebshot($webshot['id'])['id']);

        $this->assertSame(1, Mailcheck::webshotOfHtml('<p>x</p>', ['format' => 'pdf'])['pages']);
        $this->assertSame('failed', Mailcheck::webshot('https://slow.example/')['status']);
        try {
            Mailcheck::webshotUrl('https://slow.example/');
            $this->fail('no exception');
        } catch (MailcheckApiException $e) {
            $this->assertSame(422, $e->status);
        }

        $this->assertSame(4, Mailcheck::webshots()['total']);
        Mailcheck::deleteWebshot($webshot['id']);
        $this->assertSame(3, Mailcheck::webshots()['total']);

        $fake->assertWebshotTaken('https://example.com/');
        $fake->assertWebshotTaken('https://slow.example/', 2);
        $fake->assertWebshotTaken(fn (?string $url, array $options) => ($options['format'] ?? null) === 'pdf');
        $this->assertContains('webshot.completed', Mailcheck::webhook()['events']);
    }

    public function test_the_command_prints_the_url(): void
    {
        Mailcheck::fake();

        $this->artisan('mailchecker:webshot', ['url' => 'https://example.com/', '--full-page' => true, '--thumbnail' => 300])
            ->expectsOutputToContain('https://webshots.example/webshots/')
            ->assertSuccessful();

        Mailcheck::fake()->withWebshots(['*' => ['status' => 'failed', 'error' => ['code' => 'blocked', 'message' => 'The page (or one it led to) is not on a public address.']]]);
        $this->artisan('mailchecker:webshot', ['url' => 'https://example.com/'])->expectsOutputToContain('not on a public address')->assertFailed();
    }

    public function test_the_webhook_event_is_announced(): void
    {
        Event::fake([WebshotCompleted::class]);

        $this->postWebhook(['type' => 'webshot.completed', 'data' => $this->apiWebshot()])->assertOk()->assertJson(['result' => 'webshot completed']);

        Event::assertDispatched(WebshotCompleted::class, fn (WebshotCompleted $e) => $e->completed() && $e->webshot['image_url'] === self::IMAGE);
    }

    public function test_a_curl_and_an_email_are_sent_as_they_are(): void
    {
        Http::fake([self::API.'/webshots' => Http::response(['data' => $this->apiWebshot(['source' => 'curl', 'sent' => ['cookies' => ['session'], 'headers' => [], 'login' => false, 'user_agent' => false, 'referer' => false, 'ignored' => []]]), 'meta' => ['reused' => false]])]);
        $curl = "curl 'https://app.example.com/account' -b 'session=made-up'";

        $this->assertSame(['session'], Mailcheck::webshotOfCurl($curl, ['hide_banners' => true])['sent']['cookies']);
        Http::assertSent(fn (Request $r) => $r->data() === ['curl' => $curl, 'hide_banners' => true, 'wait' => 20]);

        $views = [['width' => 375], ['width' => 375, 'color_scheme' => 'dark']];
        Mailcheck::webshotOfEmail("From: a@example.com\r\n\r\nHello", ['email_headers' => true, 'views' => $views]);
        Http::assertSent(fn (Request $r) => $r->data() === ['email' => "From: a@example.com\r\n\r\nHello", 'email_headers' => true, 'views' => $views, 'wait' => 20]);
    }

    public function test_watched_pages(): void
    {
        $watch = ['id' => self::ID, 'name' => 'Pricing', 'url' => 'https://example.com/pricing', 'active' => true, 'changes' => 0];
        Http::fake([
            self::API.'/webshot-watches' => Http::sequence()->push(['data' => $watch], 201)->push(['data' => [$watch]]),
            self::API.'/webshot-watches/'.self::ID => Http::sequence()->push(['data' => $watch + ['history' => []]])->push(['data' => ['active' => false] + $watch])->push(null, 204),
        ]);

        $this->assertSame(self::ID, Mailcheck::watchPage(' https://example.com/pricing ', ['name' => 'Pricing', 'interval_minutes' => 60, 'threshold' => null, 'hide' => ['.clock']])['id']);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'/webshot-watches'
            && $r->data() === ['url' => 'https://example.com/pricing', 'name' => 'Pricing', 'interval_minutes' => 60, 'hide' => ['.clock']]);
        $this->assertSame([$watch], Mailcheck::webshotWatches());
        $this->assertSame([], Mailcheck::getWebshotWatch(self::ID)['history']);
        $this->assertFalse(Mailcheck::updateWebshotWatch(self::ID, ['active' => false])['active']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->url() === self::API.'/webshot-watches/'.self::ID && $r->data() === ['active' => false]);
        Mailcheck::deleteWebshotWatch(self::ID);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::API.'/webshot-watches/'.self::ID);
    }

    public function test_a_changed_page_is_announced(): void
    {
        Event::fake([WebshotChanged::class]);
        $changed = $this->apiWebshot(['difference' => 12.5, 'diff_url' => 'https://shots.weanswer.it/webshots/x-diff.png', 'watch' => self::ID]);

        $this->postWebhook(['type' => 'webshot.changed', 'data' => ['watch' => ['id' => self::ID, 'url' => 'https://example.com/'], 'webshot' => $changed, 'previous' => $this->apiWebshot()]])
            ->assertOk()->assertJson(['result' => 'page changed']);

        Event::assertDispatched(WebshotChanged::class, fn (WebshotChanged $e) => $e->difference() === 12.5 && $e->watch['id'] === self::ID && $e->previous['image_url'] === self::IMAGE);
    }

    public function test_the_fake_takes_curls_emails_and_watches(): void
    {
        $fake = Mailcheck::fake();

        $webshot = Mailcheck::webshotOfCurl("curl 'https://app.example.com/account' -b 'a=1'", ['views' => [['width' => 375, 'color_scheme' => 'dark']]]);
        $this->assertSame(['curl', 'https://app.example.com/account'], [$webshot['source'], $webshot['url']]);
        $this->assertSame([375, 'dark'], [$webshot['views'][0]['window_width'], $webshot['views'][0]['color_scheme']]);
        $this->assertStringEndsWith('-v1.jpg', (string) $webshot['views'][0]['image_url']);
        $fake->assertWebshotTaken('https://app.example.com/account');
        $fake->assertWebshotTaken(fn (?string $url, array $options, array $asked) => $asked['curl'] !== null);

        $email = Mailcheck::webshotOfEmail("From: a@example.com\r\n\r\nHi");
        $this->assertSame(['email', 800, true], [$email['source'], $email['options']['width'], $email['options']['full_page']]);

        $watch = Mailcheck::watchPage('https://example.com/pricing', ['interval_minutes' => 60, 'hide' => ['.clock']]);
        $this->assertSame([60, ['.clock']], [$watch['interval_minutes'], $watch['options']['hide']]);
        $this->assertFalse(Mailcheck::updateWebshotWatch($watch['id'], ['active' => false])['active']);
        $this->assertCount(1, Mailcheck::webshotWatches());
        $fake->assertPageWatched('https://example.com/pricing');
        Mailcheck::deleteWebshotWatch($watch['id']);
        $this->assertSame([], Mailcheck::webshotWatches());
        $this->assertContains('webshot.changed', Mailcheck::webhook()['events']);
    }

    public function test_the_command_takes_a_curl_or_an_email(): void
    {
        $fake = Mailcheck::fake();
        $file = tempnam(sys_get_temp_dir(), 'curl');
        file_put_contents($file, "curl 'https://app.example.com/account' -b 'a=1'");

        $this->artisan('mailchecker:webshot', ['--curl' => $file, '--hide-banners' => true])->expectsOutputToContain('https://webshots.example/webshots/')->assertSuccessful();
        $fake->assertWebshotTaken(fn (?string $url, array $options, array $asked) => $asked['curl'] !== null && $options['hide_banners'] === true);

        file_put_contents($file, "From: a@example.com\r\n\r\nHi");
        $this->artisan('mailchecker:webshot', ['--email' => $file])->assertSuccessful();
        $fake->assertWebshotTaken(fn (?string $url, array $options, array $asked) => $asked['email'] !== null && ! isset($options['width']));
        unlink($file);

        $this->artisan('mailchecker:webshot')->expectsOutputToContain('or --curl or --email')->assertFailed();
    }
}

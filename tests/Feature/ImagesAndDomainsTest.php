<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Events\DomainReported;
use MailcheckerTools\Facades\Mailcheck;
use MailcheckerTools\Tests\TestCase;

class ImagesAndDomainsTest extends TestCase
{
    /** @return array<string, mixed> */
    private function image(string $name, array $with = []): array
    {
        return ['data' => ['url' => "https://icons.weanswer.it/icons/ab/{$name}-ab12.png", 'format' => 'png', 'width' => 64, 'height' => 64, 'bytes' => 900, 'hash' => 'ab12'] + $with, 'meta' => ['cached' => false, 'worker' => 'ck1']];
    }

    public function test_avatars_badges_and_qr_codes_post_their_parameters_and_are_cached(): void
    {
        Http::fake([
            self::API.'/avatars' => Http::response($this->image('avatar-ap', ['initials' => 'AP'])),
            self::API.'/badges' => Http::response($this->image('badge-build')),
            self::API.'/qr-codes' => Http::response($this->image('qr-url', ['short_url' => 'https://rw2.ro/abc'])),
        ]);

        $avatar = Mailcheck::avatar('Ana Popescu', ['shape' => 'squircle']);
        $this->assertSame(['https://icons.weanswer.it/icons/ab/avatar-ap-ab12.png', 'AP', false], [$avatar['url'], $avatar['initials'], $avatar['cached']]);
        Mailcheck::avatar('Ana Popescu', ['shape' => 'squircle']);
        Http::assertSentCount(1);

        Mailcheck::badge('build', 'passing', ['shape' => 'pill']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/badges') && $r['label'] === 'build' && $r['value'] === 'passing' && $r['shape'] === 'pill');

        $qr = Mailcheck::qrCode('https://example.com/landing', ['short_link' => true]);
        $this->assertSame('https://rw2.ro/abc', $qr['short_url']);
        Mailcheck::qrCode('https://example.com/landing', ['short_link' => true]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/qr-codes') && $r['type'] === 'url' && $r['url'] === 'https://example.com/landing');
        $this->assertCount(4, Http::recorded(), 'a short link is never cached');

        Mailcheck::qrCode(['type' => 'wifi', 'ssid' => 'Office', 'password' => 'secret']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/qr-codes') && $r['type'] === 'wifi' && $r['ssid'] === 'Office');
    }

    public function test_a_domain_report(): void
    {
        $report = ['id' => '01kcra2n5vj4q8x3m7t9w2b6zd', 'domain' => 'example.com', 'status' => 'completed', 'findings' => [['key' => 'mail.spf_ok', 'level' => 'ok', 'message' => 'SPF is set (-all).']]];
        Http::fake([
            self::API.'/domain-reports' => Http::response(['data' => $report, 'meta' => ['worker' => 'ck1']]),
            self::API.'/domain-reports/01kcra2n5vj4q8x3m7t9w2b6zd' => Http::response(['data' => $report, 'meta' => ['worker' => 'ck1']]),
        ]);

        $this->assertSame('completed', Mailcheck::domainReport('example.com', webshot: true)['status']);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['domain'] === 'example.com' && $r['webshot'] === true && $r['async'] === false);
        $this->assertSame('example.com', Mailcheck::getDomainReport('01kcra2n5vj4q8x3m7t9w2b6zd')['domain']);
    }

    public function test_the_webhook_announces_a_domain_report(): void
    {
        Event::fake([DomainReported::class]);

        $this->postWebhook(['type' => 'domain.reported', 'data' => ['id' => '01kcra2n5vj4q8x3m7t9w2b6zd', 'domain' => 'example.com', 'status' => 'completed', 'findings' => []]])
            ->assertOk()->assertJson(['result' => 'domain reported']);
        Event::assertDispatched(DomainReported::class, fn (DomainReported $e) => $e->completed() && $e->report['domain'] === 'example.com');
    }

    public function test_the_fake(): void
    {
        $fake = Mailcheck::fake();

        $this->assertSame('AP', Mailcheck::avatar('ana.popescu@example.com')['initials']);
        $this->assertTrue(Mailcheck::avatar('ana.popescu@example.com')['cached']);
        Mailcheck::qrCode(['type' => 'wifi', 'ssid' => 'Office']);
        $fake->assertImageDrawn('avatar');
        $fake->assertImageDrawn('qr', fn (array $body) => $body['ssid'] === 'Office');

        $report = Mailcheck::domainReport('https://Example.com/shop', async: true);
        $this->assertSame(['example.com', 'pending'], [$report['domain'], $report['status']]);
        $fake->assertDomainReported('example.com');
        $this->assertSame(1, Mailcheck::domainReports(['domain' => 'example.com'])['total']);
        $this->assertContains('domain.reported', Mailcheck::webhook()['events']);

        $this->expectException(MailcheckApiException::class);
        Mailcheck::domainReport('localhost');
    }
}

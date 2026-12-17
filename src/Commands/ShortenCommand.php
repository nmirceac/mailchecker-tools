<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;

class ShortenCommand extends Command
{
    protected $signature = 'mailchecker:shorten
        {url : Where the short link goes, e.g. "https://example.com/offer?id=1"}
        {--reference= : Your own id for the link, e.g. sms-42}
        {--expires= : When it stops working, e.g. 2027-01-31T20:00:00Z (default: never)}
        {--unique : Make a new link even when this URL and reference already have one}';

    protected $description = 'Make a short link on the Mail Checker and print its URL';

    public function handle(): int
    {
        try {
            $link = Mailcheck::shorten(
                (string) $this->argument('url'),
                is_string($this->option('reference')) ? $this->option('reference') : null,
                is_string($this->option('expires')) ? $this->option('expires') : null,
                (bool) $this->option('unique'),
            );
        } catch (MailcheckApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $text = fn (string $key, string $default = ''): string => is_scalar($link[$key] ?? null) ? (string) $link[$key] : $default;
        $qr = is_array($link['qr'] ?? null) && is_string($link['qr']['svg'] ?? null) ? $link['qr']['svg'] : '';

        $this->components->twoColumnDetail('Short URL', $text('short_url'));
        $this->components->twoColumnDetail('Goes to', $text('url'));
        if ($text('reference') !== '') {
            $this->components->twoColumnDetail('Reference', $text('reference'));
        }
        $this->components->twoColumnDetail('Expires', $text('expires_at', 'never'));
        if ($qr !== '') {
            $this->components->twoColumnDetail('QR code', $qr);
        }
        $this->components->twoColumnDetail('Made', $link['existing'] ? 'before (the same link as then), '.$text('clicks', '0').' click(s) so far' : 'now');

        return self::SUCCESS;
    }
}

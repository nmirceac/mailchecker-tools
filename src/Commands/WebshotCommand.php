<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;

class WebshotCommand extends Command
{
    protected $signature = 'mailchecker:webshot
        {url : The page, e.g. "https://example.com/"}
        {--format=jpeg : jpeg, png or pdf}
        {--width=1280 : The browser window\'s width}
        {--height=800 : The browser window\'s height}
        {--full-page : The whole page instead of the window}
        {--scale=1 : 2 for a sharp (retina) image}
        {--thumbnail= : Also a thumbnail this many pixels wide}
        {--fresh : A new webshot even if the same page was taken in the last hour}';

    protected $description = 'Take a webshot (an image or PDF of a page) on the Mail Checker and print its URL';

    public function handle(): int
    {
        $format = (string) $this->option('format');
        $options = array_filter([
            'format' => $format,
            'width' => (int) $this->option('width'),
            'height' => (int) $this->option('height'),
            'full_page' => $format !== 'pdf' && $this->option('full-page') ? true : null,
            'scale' => $format !== 'pdf' && (int) $this->option('scale') > 1 ? (int) $this->option('scale') : null,
            'thumbnail_width' => $format !== 'pdf' && is_numeric($this->option('thumbnail')) ? (int) $this->option('thumbnail') : null,
            'max_age' => $this->option('fresh') ? 0 : null,
        ], fn ($v) => $v !== null);

        try {
            $webshot = Mailcheck::webshot((string) $this->argument('url'), $options);
        } catch (MailcheckApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $text = fn (string $key, string $default = ''): string => is_scalar($webshot[$key] ?? null) ? (string) $webshot[$key] : $default;
        $this->components->twoColumnDetail('Webshot', $text('id'));
        $this->components->twoColumnDetail('Status', $text('status').($webshot['reused'] ? ' (taken before)' : ''));
        if ($text('status') === 'failed') {
            $this->components->error(is_array($webshot['error'] ?? null) ? (string) ($webshot['error']['message'] ?? '') : 'The webshot could not be taken.');

            return self::FAILURE;
        }
        if ($text('status') === 'completed') {
            $this->components->twoColumnDetail('File', $text('image_url'));
            if ($text('thumbnail_url') !== '') {
                $this->components->twoColumnDetail('Thumbnail', $text('thumbnail_url'));
            }
            $this->components->twoColumnDetail('Size', $text('format') === 'pdf' ? $text('pages', '?').' page(s)' : $text('width').'×'.$text('height'));
            $this->components->twoColumnDetail('Kept until', $text('expires_at'));
        } else {
            $this->components->warn('Still being taken: ask again with Mailcheck::getWebshot(\''.$text('id').'\').');
        }

        return self::SUCCESS;
    }
}

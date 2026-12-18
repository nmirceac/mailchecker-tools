<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;

class WebshotCommand extends Command
{
    protected $signature = 'mailchecker:webshot
        {url? : The page, e.g. "https://example.com/"}
        {--curl= : A file with a "Copy as cURL (bash)" of a page behind a login, instead of a URL}
        {--email= : A file with an email message (.eml), instead of a URL}
        {--format=jpeg : jpeg, png or pdf}
        {--width=1280 : The browser window\'s width}
        {--height=800 : The browser window\'s height}
        {--full-page : The whole page instead of the window}
        {--scale=1 : 2 for a sharp (retina) image}
        {--thumbnail= : Also a thumbnail this many pixels wide}
        {--selector= : Only the first element matching this CSS selector}
        {--hide=* : A CSS selector of elements to hide (repeat it)}
        {--hide-banners : Hide the usual cookie banners and chat widgets}
        {--dark : Dark mode (the dark styles of the page; an email without any is darkened, as mail apps do)}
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
            'selector' => is_string($this->option('selector')) && $this->option('selector') !== '' ? $this->option('selector') : null,
            'hide' => (array) $this->option('hide') !== [] ? array_values((array) $this->option('hide')) : null,
            'hide_banners' => $this->option('hide-banners') ? true : null,
            'color_scheme' => $this->option('dark') ? 'dark' : null,
        ], fn ($v) => $v !== null);

        foreach (['curl', 'email'] as $file) {
            $path = $this->option($file);
            if (is_string($path) && $path !== '' && ! is_readable($path)) {
                $this->components->error("Cannot read {$path}.");

                return self::FAILURE;
            }
        }
        if (! is_string($this->argument('url')) && ! is_string($this->option('curl')) && ! is_string($this->option('email'))) {
            $this->components->error('Give the page\'s URL, or --curl or --email.');

            return self::FAILURE;
        }

        $curl = is_string($this->option('curl')) && $this->option('curl') !== '' ? (string) file_get_contents($this->option('curl')) : null;
        $email = is_string($this->option('email')) && $this->option('email') !== '' ? (string) file_get_contents($this->option('email')) : null;
        if ($email !== null && $this->option('width') === '1280') {
            unset($options['width']); // an email is 800 wide unless asked otherwise
        }

        try {
            $webshot = match (true) {
                $curl !== null => Mailcheck::webshotOfCurl($curl, $options),
                $email !== null => Mailcheck::webshotOfEmail($email, $options),
                default => Mailcheck::webshot((string) $this->argument('url'), $options),
            };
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

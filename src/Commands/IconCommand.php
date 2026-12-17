<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;

class IconCommand extends Command
{
    protected $signature = 'mailchecker:icon
        {icon : The icon\'s slug, e.g. facebook or mdiAccount}
        {--format= : png (default), svg, jpeg or webp}
        {--size= : Width in pixels (default 64)}
        {--color=* : One per colour slot, e.g. --color=ffffff}
        {--shape= : none, circle, square or rounded}
        {--shape-color= : The shape\'s colour, or transparent}
        {--radius= : Corners of a rounded shape, % of the size}
        {--padding= : Extra space around the glyph, % of the size}
        {--border-width=} {--border-color=} {--border-gap=}
        {--background= : Behind everything (a JPEG gets white)}
        {--trim : Fit the drawing\'s own bounds}
        {--quality= : jpeg and webp}';

    protected $description = 'Draw an icon on the Mail Checker and print its permanent URL';

    public function handle(): int
    {
        $options = array_filter([
            'format' => $this->option('format'),
            'size' => $this->option('size') !== null ? (int) $this->option('size') : null,
            'colors' => array_map(fn (string $c) => '#'.ltrim($c, '#'), (array) $this->option('color')) ?: null,
            'shape' => $this->option('shape'),
            'shape_color' => $this->option('shape-color'),
            'radius' => $this->option('radius') !== null ? (float) $this->option('radius') : null,
            'padding' => $this->option('padding') !== null ? (float) $this->option('padding') : null,
            'border_width' => $this->option('border-width') !== null ? (float) $this->option('border-width') : null,
            'border_color' => $this->option('border-color'),
            'border_gap' => $this->option('border-gap') !== null ? (float) $this->option('border-gap') : null,
            'background' => $this->option('background'),
            'trim' => $this->option('trim') ? true : null,
            'quality' => $this->option('quality') !== null ? (int) $this->option('quality') : null,
        ], fn ($v) => $v !== null && $v !== '');

        try {
            $icon = Mailcheck::icon((string) $this->argument('icon'), $options);
        } catch (MailcheckApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('URL', $icon['url']);
        $this->components->twoColumnDetail('File', "{$icon['format']}, {$icon['width']} × {$icon['height']}".($icon['bytes'] !== null ? ', '.number_format($icon['bytes']).' bytes' : ''));
        $this->components->twoColumnDetail('Made', $icon['cached'] ? 'before (the same URL as then)' : 'now');

        return self::SUCCESS;
    }
}

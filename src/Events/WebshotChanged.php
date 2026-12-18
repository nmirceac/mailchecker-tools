<?php

namespace MailcheckerTools\Events;

/**
 * A watched page changed (webhook event webshot.changed): $watch is as Mailcheck::getWebshotWatch() returns it,
 * $webshot the new picture (with difference: the percent of the picture that changed, and diff_url: what changed, in
 * red) and $previous the picture before, both as Mailcheck::getWebshot() returns them.
 */
class WebshotChanged
{
    /**
     * @param  array<string, mixed>  $watch
     * @param  array<string, mixed>  $webshot
     * @param  array<string, mixed>  $previous
     */
    public function __construct(public array $watch, public array $webshot, public array $previous) {}

    /** The percent of the picture that changed. */
    public function difference(): float
    {
        return (float) ($this->webshot['difference'] ?? 0);
    }
}

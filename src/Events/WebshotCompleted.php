<?php

namespace MailcheckerTools\Events;

/**
 * A webshot the Mail Checker answered as still being taken (202) is done (webhook event webshot.completed):
 * $webshot is as Mailcheck::getWebshot() returns it, with status completed (image_url set) or failed (error set).
 */
class WebshotCompleted
{
    /** @param  array<string, mixed>  $webshot */
    public function __construct(public array $webshot) {}

    public function completed(): bool
    {
        return ($this->webshot['status'] ?? null) === 'completed';
    }
}

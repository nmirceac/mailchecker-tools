<?php

namespace MailcheckerTools\Events;

/**
 * The Mail Checker sent the click statistics of this app's short links (webhook event links.clicks, daily or
 * hourly when switched on): the links clicked between $from and $to, each as the API shows it, with its totals
 * since it was made (clicks, human_clicks, qr_clicks, last_clicked_at, state). With the links table on, the
 * rows are already up to date when this is fired.
 */
class LinkClicksReported
{
    /**
     * @param  list<array<string, mixed>>  $links
     * @param  string|null  $from  UTC, "…Z"
     * @param  string|null  $to  UTC, "…Z": the totals are as of this moment
     * @param  string  $frequency  daily or hourly
     */
    public function __construct(
        public array $links,
        public ?string $from,
        public ?string $to,
        public string $frequency = 'daily',
    ) {}
}

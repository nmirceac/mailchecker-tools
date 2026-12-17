<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Storage\LinkStore;

/**
 * Brings the app's links table in line with the platform: every link the application has, with its state and
 * clicks. For links made before the table was switched on, and as a safety net for webhook events that were
 * missed (a link disabled or deleted on the platform's side, say). Schedule it daily, or run it by hand.
 */
class SyncLinksCommand extends Command
{
    protected $signature = 'mailchecker:sync-links {--state= : Only links in this state (active, expired or disabled)}';

    protected $description = 'Copy the application\'s short links and their clicks into the links table';

    public function handle(MailcheckClient $client, LinkStore $store): int
    {
        if (! $store->enabled()) {
            $this->components->error('The links table is off: publish and run its migration, then set MAILCHECKER_LINKS_STORE=true.');

            return self::FAILURE;
        }

        $kept = 0;
        try {
            for ($page = 1; ; $page++) {
                // links() keeps what it reads in the table.
                $links = $client->links(array_filter(['state' => $this->option('state'), 'page' => $page, 'per_page' => 100]));
                $kept += count($links['data']);
                if ($links['data'] === [] || $page * $links['per_page'] >= $links['total']) {
                    break;
                }
            }
        } catch (MailcheckApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$kept} links are up to date.");

        return self::SUCCESS;
    }
}

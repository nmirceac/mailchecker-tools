<?php

namespace MailcheckerTools;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use MailcheckerTools\Client\MailcheckClient;
use MailcheckerTools\Commands\CheckCommand;
use MailcheckerTools\Commands\ForexCommand;
use MailcheckerTools\Commands\GeoipCommand;
use MailcheckerTools\Commands\IconCommand;
use MailcheckerTools\Commands\PhoneCommand;
use MailcheckerTools\Commands\SetupCommand;
use MailcheckerTools\Commands\ShortenCommand;
use MailcheckerTools\Commands\SyncCommand;
use MailcheckerTools\Commands\SyncLinksCommand;
use MailcheckerTools\Commands\WebshotCommand;
use MailcheckerTools\Http\Controllers\WebhookController;
use MailcheckerTools\Http\Middleware\VerifyWebhookSignature;
use MailcheckerTools\Storage\IconStore;
use MailcheckerTools\Storage\LinkStore;

class MailcheckerToolsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mailchecker.php', 'mailchecker');

        // Not set or empty (also in a config file published before 0.0.6): the WeAnswer workers ck1 and ck2.
        $this->app->singleton(MailcheckClient::class, fn () => new MailcheckClient(
            config('mailchecker.api.hosts') ?: MailcheckClient::DEFAULT_HOSTS,
            config('mailchecker.api.token'),
            (int) config('mailchecker.api.timeout', 10),
            (int) config('mailchecker.api.retries', 2),
            (int) config('mailchecker.geoip.timeout', 10),
            (int) config('mailchecker.geoip.cache_minutes', 1440),
            (int) config('mailchecker.forex.timeout', 10),
            (int) config('mailchecker.forex.cache_minutes', 60),
            spread: (bool) config('mailchecker.api.spread', true),
            connectTimeout: (int) config('mailchecker.api.connect_timeout', 1),
            iconCacheMinutes: (int) config('mailchecker.icons.cache_minutes', 43200),
        ));

        // The app's own tables of icons and links. Scoped: what a request found is not carried into the next one.
        $this->app->scoped(IconStore::class);
        $this->app->scoped(LinkStore::class);
    }

    public function boot(): void
    {
        if (config('mailchecker.webhook.route.enabled', true)) {
            Route::post((string) config('mailchecker.webhook.route.path'), WebhookController::class)
                ->middleware([...(array) config('mailchecker.webhook.route.middleware', []), VerifyWebhookSignature::class])
                ->name((string) config('mailchecker.webhook.route.name'));
        }

        // Icon uses are counted in memory and written when the request, the queued job or the command ends.
        $flush = function (): void {
            if ($this->app->resolved(IconStore::class)) {
                $this->app->make(IconStore::class)->flush();
            }
        };
        $this->app->terminating($flush);
        Event::listen([JobProcessed::class, JobFailed::class, CommandFinished::class], $flush);

        if ($this->app->runningInConsole()) {
            $this->commands([SetupCommand::class, CheckCommand::class, SyncCommand::class, GeoipCommand::class, PhoneCommand::class, ForexCommand::class, IconCommand::class, ShortenCommand::class, SyncLinksCommand::class, WebshotCommand::class]);

            $this->publishes([__DIR__.'/../config/mailchecker.php' => config_path('mailchecker.php')], 'mailchecker-tools-config');
            $this->publishes([__DIR__.'/../stubs/EmailCheck.stub' => app_path('Models/EmailCheck.php')], 'mailchecker-tools-models');
            // The checks table, and the optional tables of icons and of short links (MAILCHECKER_ICONS_STORE,
            // MAILCHECKER_LINKS_STORE): delete the migrations you don't want before migrating.
            $this->publishes([
                __DIR__.'/../database/migrations/create_mailchecker_checks_table.php.stub' => $this->migrationPath('create_mailchecker_checks_table'),
                __DIR__.'/../database/migrations/create_mailchecker_icons_table.php.stub' => $this->migrationPath('create_mailchecker_icons_table', 1),
                __DIR__.'/../database/migrations/create_mailchecker_links_table.php.stub' => $this->migrationPath('create_mailchecker_links_table', 2),
            ], 'mailchecker-tools-migrations');
        }
    }

    /**
     * Publishing twice overwrites the first copy instead of adding a second migration. $order keeps the
     * migrations published together in one order (a second apart).
     */
    private function migrationPath(string $name, int $order = 0): string
    {
        $existing = glob(database_path("migrations/*_{$name}.php")) ?: [];

        return $existing[0] ?? database_path('migrations/'.date('Y_m_d_His', time() + $order)."_{$name}.php");
    }
}

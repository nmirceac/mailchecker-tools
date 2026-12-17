<?php

namespace MailcheckerTools;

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
use MailcheckerTools\Http\Controllers\WebhookController;
use MailcheckerTools\Http\Middleware\VerifyWebhookSignature;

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
    }

    public function boot(): void
    {
        if (config('mailchecker.webhook.route.enabled', true)) {
            Route::post((string) config('mailchecker.webhook.route.path'), WebhookController::class)
                ->middleware([...(array) config('mailchecker.webhook.route.middleware', []), VerifyWebhookSignature::class])
                ->name((string) config('mailchecker.webhook.route.name'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SetupCommand::class, CheckCommand::class, SyncCommand::class, GeoipCommand::class, PhoneCommand::class, ForexCommand::class, IconCommand::class, ShortenCommand::class]);

            $this->publishes([__DIR__.'/../config/mailchecker.php' => config_path('mailchecker.php')], 'mailchecker-tools-config');
            $this->publishes([__DIR__.'/../stubs/EmailCheck.stub' => app_path('Models/EmailCheck.php')], 'mailchecker-tools-models');
            $this->publishes([
                __DIR__.'/../database/migrations/create_mailchecker_checks_table.php.stub' => $this->migrationPath('create_mailchecker_checks_table'),
            ], 'mailchecker-tools-migrations');
        }
    }

    /** Publishing twice overwrites the first copy instead of adding a second migration. */
    private function migrationPath(string $name): string
    {
        $existing = glob(database_path("migrations/*_{$name}.php")) ?: [];

        return $existing[0] ?? database_path('migrations/'.date('Y_m_d_His')."_{$name}.php");
    }
}

<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;

class ForexCommand extends Command
{
    protected $signature = 'mailchecker:forex
        {from : Currency code, e.g. ZAR}
        {to : Currency code, e.g. USD}
        {amount=1 : Amount in the first currency}
        {--date= : The day (Y-m-d, UTC); default today}
        {--month= : A month (YYYY-MM): its average rate instead of a day\'s}
        {--source= : bnr for the National Bank of Romania\'s official rates}';

    protected $description = 'Show an exchange rate, or convert an amount';

    public function handle(): int
    {
        $amount = $this->argument('amount');
        if (! is_numeric($amount)) {
            $this->components->error('The amount must be a number.');

            return self::INVALID;
        }

        $source = is_string($this->option('source')) && $this->option('source') !== '' ? $this->option('source') : null;
        try {
            if (is_string($this->option('month')) && $this->option('month') !== '') {
                $average = Mailcheck::monthlyRate((string) $this->argument('from'), (string) $this->argument('to'), $this->option('month'), $source);
                $converted = (float) $amount * $average['rate'];
                $this->line("  {$amount} {$average['from']} = ".rtrim(rtrim(number_format($converted, 10, '.', ''), '0'), '.')
                    ." {$average['to']} at the {$average['month']} average");
                $this->line("  <fg=gray>the mean of {$average['days']} days".($average['source'] ? ", {$average['source']}" : '').($average['complete'] ? '' : ', so far').'</>');

                return self::SUCCESS;
            }

            $rate = Mailcheck::exchangeRate(
                (string) $this->argument('from'),
                (string) $this->argument('to'),
                is_string($this->option('date')) ? $this->option('date') : null,
                $source,
            );
        } catch (MailcheckApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $converted = (float) $amount * $rate['rate'];
        $this->line("  {$amount} {$rate['from']} = ".rtrim(rtrim(number_format($converted, 10, '.', ''), '0'), '.')." {$rate['to']} on {$rate['date']}");

        $source = match (true) {
            $rate['fetched_at'] === null => 'same currency',
            $rate['stale'] => "stale (today's rates unavailable), fetched {$rate['fetched_at']}",
            $rate['cached'] => 'stored by the Mail Checker'.($rate['source'] ? ' ('.strtoupper($rate['source']).')' : '').", fetched {$rate['fetched_at']}",
            default => 'fetched now',
        };
        $this->line("  <fg=gray>{$source}</>");

        return self::SUCCESS;
    }
}

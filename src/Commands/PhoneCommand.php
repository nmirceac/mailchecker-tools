<?php

namespace MailcheckerTools\Commands;

use Illuminate\Console\Command;
use MailcheckerTools\Client\MailcheckApiException;
use MailcheckerTools\Facades\Mailcheck;

class PhoneCommand extends Command
{
    protected $signature = 'mailchecker:phone
        {number : The number as written, e.g. "082 123 4567" or +27821234567}
        {--country= : ISO code of the country of a number without a country code (default: the application\'s, else ZA)}';

    protected $description = 'Check a phone number: valid, formats, country, type and network';

    public function handle(): int
    {
        try {
            $answer = Mailcheck::phone(
                (string) $this->argument('number'),
                is_string($this->option('country')) ? $this->option('country') : null,
            );
        } catch (MailcheckApiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($answer['data'] as $key => $value) {
            if (is_array($value) && ! array_is_list($value)) {   // country and network: a line per field
                foreach ($value as $field => $item) {
                    $this->components->twoColumnDetail("{$key}.{$field}", $this->format($item));
                }
            } else {
                $this->components->twoColumnDetail((string) $key, $this->format($value));
            }
        }

        $lookup = match ($answer['network_lookup']) {
            'cached' => 'network from the Mail Checker\'s store (porting database, reused for 90 days)',
            'fetched' => 'network looked up now (porting database)',
            'stale' => 'network: an older answer (the porting database could not be reached)',
            'unavailable' => 'network not known (the porting database could not be reached)',
            'skipped' => 'no network lookup (not a valid South African number)',
            default => "network lookup: {$answer['network_lookup']}",
        };
        $this->newLine();
        $this->line("  <fg=gray>default country {$answer['default_country']}; {$lookup}</>");

        return self::SUCCESS;
    }

    private function format(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            is_array($value) && array_is_list($value) => implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : (string) json_encode($v), $value)),
            default => (string) json_encode($value),
        };
    }
}

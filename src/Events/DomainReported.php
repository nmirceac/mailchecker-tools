<?php

namespace MailcheckerTools\Events;

/**
 * A domain report the Mail Checker answered before it was done (async, or its homepage webshot still being taken) is
 * done (webhook event domain.reported): $report is as Mailcheck::getDomainReport() returns it, with status completed
 * or failed.
 */
class DomainReported
{
    /** @param  array<string, mixed>  $report */
    public function __construct(public array $report) {}

    public function completed(): bool
    {
        return ($this->report['status'] ?? null) === 'completed';
    }

    /** @return list<array{key: string, level: string, message: string}> */
    public function findings(): array
    {
        return array_values(array_filter((array) ($this->report['findings'] ?? []), 'is_array'));
    }
}

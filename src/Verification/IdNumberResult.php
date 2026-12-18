<?php

namespace MailcheckerTools\Verification;

/**
 * What an ID number check found: valid or not (and why not), the number as stored (separators removed), a display form,
 * and what its digits say (date of birth, sex, county…).
 */
final class IdNumberResult
{
    /** @param  array<string, mixed>  $data */
    public function __construct(
        public readonly bool $valid,
        public readonly ?string $reason,
        public readonly string $number,
        public readonly ?string $formatted = null,
        public readonly array $data = [],
    ) {}

    public static function invalid(string $reason, string $number): self
    {
        return new self(false, $reason, $number);
    }

    /** @param  array<string, mixed>  $data */
    public static function valid(string $number, array $data, ?string $formatted = null): self
    {
        return new self(true, null, $number, $formatted, $data);
    }
}

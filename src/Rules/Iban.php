<?php

namespace MailcheckerTools\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use MailcheckerTools\Verification\Iban as IbanCheck;

/**
 * An IBAN with its country's length and format and valid check digits, checked here without a call:
 *
 *     'iban' => ['required', new Iban],
 *     'iban' => ['required', new Iban(countries: ['RO'])],   // Romanian accounts only
 */
class Iban implements ValidationRule
{
    /** @param  list<string>|null  $countries */
    public function __construct(private ?array $countries = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $check = is_string($value) ? IbanCheck::check($value) : ['valid' => false, 'country' => null];
        if (! $check['valid']) {
            $fail('The :attribute must be a valid IBAN.');
        } elseif ($this->countries !== null && ! in_array($check['country'], array_map('strtoupper', $this->countries), true)) {
            $fail('The :attribute must be an IBAN of '.implode(', ', $this->countries).'.');
        }
    }
}

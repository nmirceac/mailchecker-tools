<?php

namespace MailcheckerTools\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use MailcheckerTools\Verification\IdNumberTypes;

/**
 * An identification number that is well formed (length, date, check digit), checked here without a call:
 *
 *     'id_number' => ['required', new IdNumber('za_id')],         // South African ID number
 *     'cnp' => ['required', new IdNumber(country: 'RO')],          // the country's number for people: Romanian CNP
 *
 * Types: za_id, za_tax, ro_cnp, ro_cui, bg_egn (the Mail Checker's). Well formed is not issued: nobody is asked.
 */
class IdNumber implements ValidationRule
{
    public function __construct(private ?string $type = null, private ?string $country = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $this->type !== null ? IdNumberTypes::find($this->type) : IdNumberTypes::personalFor((string) ($this->country ?? 'ZA'));
        if ($type === null) {
            throw new InvalidArgumentException('Unknown ID number type or country: '.($this->type ?? $this->country));
        }
        if (! is_string($value) || ! $type->check($value)->valid) {
            $fail("The :attribute must be a valid {$type->label()}.");
        }
    }
}

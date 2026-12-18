<?php

namespace MailcheckerTools\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use MailcheckerTools\Verification\Mrz as MrzParser;

/**
 * A passport's or ID card's machine-readable zone (the 2 or 3 lines of < signs) whose check digits all pass, checked
 * here without a call. With matchingCnp, a Romanian document's CNP must also be valid and match the MRZ.
 *
 *     'mrz' => ['required', new Mrz],
 */
class Mrz implements ValidationRule
{
    public function __construct(private bool $matchingCnp = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $lines = is_string($value) ? MrzParser::find($value) : null;
        $parsed = $lines !== null ? MrzParser::parse($lines) : null;
        if ($parsed === null || ! $parsed['valid']) {
            $fail('The :attribute must be a passport\'s or ID card\'s machine-readable zone with valid check digits.');
        } elseif ($this->matchingCnp && isset($parsed['data']['cnp']) && ! ($parsed['data']['cnp']['valid'] && $parsed['data']['cnp']['matches_mrz'])) {
            $fail('The CNP in the :attribute does not match the document.');
        }
    }
}

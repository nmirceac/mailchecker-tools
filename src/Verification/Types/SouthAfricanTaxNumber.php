<?php

namespace MailcheckerTools\Verification\Types;

use MailcheckerTools\Verification\Digits;
use MailcheckerTools\Verification\IdNumberResult;
use MailcheckerTools\Verification\IdNumberType;

/**
 * South African income tax reference number (SARS), 10 digits starting with 0, 1, 2, 3 or 9, Luhn check digit
 * (python-stdnum za/tin, read 2026-12-18). VAT numbers (starting with 4) are not covered: no published check rule
 * was found.
 */
final class SouthAfricanTaxNumber implements IdNumberType
{
    public function type(): string
    {
        return 'za_tax';
    }

    public function country(): string
    {
        return 'ZA';
    }

    public function label(): string
    {
        return 'South African income tax number';
    }

    public function personal(): bool
    {
        return false;
    }

    public function check(string $number): IdNumberResult
    {
        $digits = Digits::clean($number);
        if (preg_match('/^\d+$/', $digits) !== 1) {
            return IdNumberResult::invalid('not_digits', $digits);
        }
        if (strlen($digits) !== 10) {
            return IdNumberResult::invalid('length', $digits);
        }
        if (! str_contains('01239', $digits[0])) {
            return IdNumberResult::invalid('bad_first_digit', $digits);
        }
        if (! Digits::luhn($digits)) {
            return IdNumberResult::invalid('checksum', $digits);
        }

        return IdNumberResult::valid($digits, [], substr($digits, 0, 4).'/'.substr($digits, 4, 3).'/'.substr($digits, 7, 2).'/'.$digits[9]);
    }
}

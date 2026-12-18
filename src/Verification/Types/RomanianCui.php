<?php

namespace MailcheckerTools\Verification\Types;

use MailcheckerTools\Verification\Digits;
use MailcheckerTools\Verification\IdNumberResult;
use MailcheckerTools\Verification\IdNumberType;

/**
 * Romanian company tax code (CUI / CIF), 2 to 10 digits, not starting with 0; an `RO` in front is the form used for
 * VAT (python-stdnum ro/cui, read 2026-12-18). Check digit: the number padded to 10 digits, its first 9 × 753217532,
 * sum × 10 mod 11, 10 → 0. Whether a company has the number, its name and VAT status come with batch 8 (ANAF).
 */
final class RomanianCui implements IdNumberType
{
    private const WEIGHTS = [7, 5, 3, 2, 1, 7, 5, 3, 2];

    public function type(): string
    {
        return 'ro_cui';
    }

    public function country(): string
    {
        return 'RO';
    }

    public function label(): string
    {
        return 'Romanian company tax code (CUI)';
    }

    public function personal(): bool
    {
        return false;
    }

    public function check(string $number): IdNumberResult
    {
        $digits = Digits::clean($number);
        $prefixed = str_starts_with($digits, 'RO');
        $digits = $prefixed ? substr($digits, 2) : $digits;
        if (preg_match('/^\d+$/', $digits) !== 1) {
            return IdNumberResult::invalid('not_digits', $digits);
        }
        if (strlen($digits) < 2 || strlen($digits) > 10) {
            return IdNumberResult::invalid('length', $digits);
        }
        if ($digits[0] === '0') {
            return IdNumberResult::invalid('bad_first_digit', $digits);
        }
        $padded = str_pad($digits, 10, '0', STR_PAD_LEFT);
        if ((int) $padded[9] !== Digits::weighted($padded, self::WEIGHTS) * 10 % 11 % 10) {
            return IdNumberResult::invalid('checksum', $digits);
        }

        return IdNumberResult::valid($digits, ['ro_prefix' => $prefixed], 'RO'.$digits);
    }
}

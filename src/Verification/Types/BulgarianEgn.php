<?php

namespace MailcheckerTools\Verification\Types;

use MailcheckerTools\Verification\Digits;
use MailcheckerTools\Verification\IdNumberResult;
use MailcheckerTools\Verification\IdNumberType;

/**
 * Bulgarian uniform civil number (EGN), 10 digits: YYMMDD SSS C (python-stdnum bg/egn; Wikipedia, Unique citizenship
 * number; read 2026-12-18).
 *
 *   YYMMDD  date of birth; the month is +20 for 1800–1899 and +40 for 2000–2099
 *   SSS     serial; its last digit is even for men and odd for women
 *   C       first 9 digits × 2,4,8,5,10,9,7,3,6, mod 11; 10 → 0
 */
final class BulgarianEgn implements IdNumberType
{
    private const WEIGHTS = [2, 4, 8, 5, 10, 9, 7, 3, 6];

    public function type(): string
    {
        return 'bg_egn';
    }

    public function country(): string
    {
        return 'BG';
    }

    public function label(): string
    {
        return 'Bulgarian uniform civil number (EGN)';
    }

    public function personal(): bool
    {
        return true;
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
        $year = 1900 + (int) substr($digits, 0, 2);
        $month = (int) substr($digits, 2, 2);
        [$year, $month] = match (true) {
            $month > 40 => [$year + 100, $month - 40],
            $month > 20 => [$year - 100, $month - 20],
            default => [$year, $month],
        };
        $birth = Digits::date($year, $month, (int) substr($digits, 4, 2));
        if ($birth === null || $birth->gt(Digits::today())) {
            return IdNumberResult::invalid('bad_date', $digits);
        }
        if ((int) $digits[9] !== Digits::weighted($digits, self::WEIGHTS) % 11 % 10) {
            return IdNumberResult::invalid('checksum', $digits);
        }

        return IdNumberResult::valid($digits, [
            'date_of_birth' => $birth->toDateString(),
            'age' => Digits::age($birth),
            'sex' => (int) $digits[8] % 2 === 0 ? 'male' : 'female',
        ]);
    }
}

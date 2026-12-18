<?php

namespace MailcheckerTools\Verification\Types;

use MailcheckerTools\Verification\Digits;
use MailcheckerTools\Verification\IdNumberResult;
use MailcheckerTools\Verification\IdNumberType;

/**
 * South African ID number, 13 digits: YYMMDD SSSS C A Z (python-stdnum za/idnr; Wikipedia, National identification
 * number, South Africa; read 2026-12-18).
 *
 *   YYMMDD  date of birth; the century is not written: the latest date that is not in the future
 *   SSSS    0000–4999 female, 5000–9999 male
 *   C       0 SA citizen, 1 permanent resident; 2 is accepted as a refugee (issued by Home Affairs, though the
 *           published rules name 0 and 1 only)
 *   A       not returned: it encoded race under apartheid and is 8 or 9 now, with no meaning
 *   Z       Luhn check digit over the 13 digits
 */
final class SouthAfricanId implements IdNumberType
{
    private const CITIZENSHIP = ['0' => 'citizen', '1' => 'permanent_resident', '2' => 'refugee'];

    public function type(): string
    {
        return 'za_id';
    }

    public function country(): string
    {
        return 'ZA';
    }

    public function label(): string
    {
        return 'South African ID number';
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
        if (strlen($digits) !== 13) {
            return IdNumberResult::invalid('length', $digits);
        }
        $birth = Digits::birthDate(substr($digits, 0, 6));
        if ($birth === null) {
            return IdNumberResult::invalid('bad_date', $digits);
        }
        if (! isset(self::CITIZENSHIP[$digits[10]])) {
            return IdNumberResult::invalid('bad_citizenship', $digits);
        }
        if (! Digits::luhn($digits)) {
            return IdNumberResult::invalid('checksum', $digits);
        }

        return IdNumberResult::valid($digits, [
            'date_of_birth' => $birth->toDateString(),
            'age' => Digits::age($birth),
            'sex' => (int) $digits[6] < 5 ? 'female' : 'male',
            'citizenship' => self::CITIZENSHIP[$digits[10]],
        ], substr($digits, 0, 6).' '.substr($digits, 6, 4).' '.substr($digits, 10, 2).' '.$digits[12]);
    }
}

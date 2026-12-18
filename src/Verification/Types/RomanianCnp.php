<?php

namespace MailcheckerTools\Verification\Types;

use MailcheckerTools\Verification\Digits;
use MailcheckerTools\Verification\IdNumberResult;
use MailcheckerTools\Verification\IdNumberType;

/**
 * Romanian personal numeric code (CNP), 13 digits: S YYMMDD JJ NNN C (python-stdnum ro/cnp, read 2026-12-18).
 *
 *   S       1/2 born 1900–1999, 3/4 1800–1899, 5/6 2000–2099 (odd male, even female); 7/8 foreign residents
 *           (male/female); 9 foreigners (no sex); the century of 7–9 is inferred as for an undated birth year
 *   YYMMDD  date of birth
 *   JJ      the county of birth, or of residence when the CNP was issued; 70 any county; 80–83 not said
 *   NNN     serial number for the county and day (not returned)
 *   C       sum of the first 12 digits × 279146358279, mod 11; 10 → 1
 */
final class RomanianCnp implements IdNumberType
{
    private const WEIGHTS = [2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9];

    public const COUNTIES = [
        '01' => 'Alba', '02' => 'Arad', '03' => 'Argeș', '04' => 'Bacău', '05' => 'Bihor', '06' => 'Bistrița-Năsăud',
        '07' => 'Botoșani', '08' => 'Brașov', '09' => 'Brăila', '10' => 'Buzău', '11' => 'Caraș-Severin', '12' => 'Cluj',
        '13' => 'Constanța', '14' => 'Covasna', '15' => 'Dâmbovița', '16' => 'Dolj', '17' => 'Galați', '18' => 'Gorj',
        '19' => 'Harghita', '20' => 'Hunedoara', '21' => 'Ialomița', '22' => 'Iași', '23' => 'Ilfov', '24' => 'Maramureș',
        '25' => 'Mehedinți', '26' => 'Mureș', '27' => 'Neamț', '28' => 'Olt', '29' => 'Prahova', '30' => 'Satu Mare',
        '31' => 'Sălaj', '32' => 'Sibiu', '33' => 'Suceava', '34' => 'Teleorman', '35' => 'Timiș', '36' => 'Tulcea',
        '37' => 'Vaslui', '38' => 'Vâlcea', '39' => 'Vrancea', '40' => 'București', '41' => 'București, Sector 1',
        '42' => 'București, Sector 2', '43' => 'București, Sector 3', '44' => 'București, Sector 4',
        '45' => 'București, Sector 5', '46' => 'București, Sector 6', '47' => 'București, Sector 7 (former)',
        '48' => 'București, Sector 8 (former)', '51' => 'Călărași', '52' => 'Giurgiu', '70' => 'Any county',
        '80' => null, '81' => null, '82' => null, '83' => null,
    ];

    public function type(): string
    {
        return 'ro_cnp';
    }

    public function country(): string
    {
        return 'RO';
    }

    public function label(): string
    {
        return 'Romanian personal numeric code (CNP)';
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
        $s = (int) $digits[0];
        if ($s === 0) {
            return IdNumberResult::invalid('bad_first_digit', $digits);
        }
        $birth = match (true) {
            $s <= 2 => Digits::date(1900 + (int) substr($digits, 1, 2), (int) substr($digits, 3, 2), (int) substr($digits, 5, 2)),
            $s <= 4 => Digits::date(1800 + (int) substr($digits, 1, 2), (int) substr($digits, 3, 2), (int) substr($digits, 5, 2)),
            $s <= 6 => Digits::date(2000 + (int) substr($digits, 1, 2), (int) substr($digits, 3, 2), (int) substr($digits, 5, 2)),
            default => Digits::birthDate(substr($digits, 1, 6)),
        };
        if ($birth === null || $birth->gt(Digits::today())) {
            return IdNumberResult::invalid('bad_date', $digits);
        }
        $county = substr($digits, 7, 2);
        if (! array_key_exists($county, self::COUNTIES)) {
            return IdNumberResult::invalid('bad_county', $digits);
        }
        $check = Digits::weighted($digits, self::WEIGHTS) % 11;
        if ((int) $digits[12] !== ($check === 10 ? 1 : $check)) {
            return IdNumberResult::invalid('checksum', $digits);
        }

        return IdNumberResult::valid($digits, [
            'date_of_birth' => $birth->toDateString(),
            'age' => Digits::age($birth),
            'sex' => $s === 9 ? null : ($s % 2 === 1 ? 'male' : 'female'),
            'resident' => match (true) {
                $s <= 6 => 'romanian',
                $s <= 8 => 'foreign_resident',
                default => 'foreigner',
            },
            'county' => ['code' => $county, 'name' => self::COUNTIES[$county]],
        ]);
    }

    /** @internal for tests: a valid CNP from its first 12 digits */
    public static function withCheckDigit(string $twelve): string
    {
        $check = Digits::weighted($twelve, self::WEIGHTS) % 11;

        return $twelve.($check === 10 ? 1 : $check);
    }
}

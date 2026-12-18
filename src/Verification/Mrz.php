<?php

namespace MailcheckerTools\Verification;

use Carbon\CarbonImmutable;
use MailcheckerTools\Verification\Types\RomanianCnp;

/**
 * Machine-readable zones (ICAO Doc 9303): TD3 (passports, 2 × 44), TD2 (2 × 36) and TD1 (ID cards, 3 × 30).
 *
 * Fields that must be digits (dates, check digits) or letters (country codes) are first corrected for the usual OCR
 * confusions (O/0, I/1, B/8, S/5, Z/2, G/6), and then the check digits (weights 7, 3, 1; A = 10 … Z = 35, < = 0)
 * decide: a reading whose check digits fail is reported as such, never trusted.
 *
 * A Romanian passport's personal number is the holder's CNP; an older Romanian ID card (TD2) carries the CNP's first
 * digit and last six, which with the date of birth make the whole CNP. Either is checked with the CNP rules and
 * compared with the MRZ's date of birth and sex.
 */
final class Mrz
{
    public const FORMATS = ['TD3' => [2, 44], 'TD2' => [2, 36], 'TD1' => [3, 30]];

    private const TO_DIGIT = ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'G' => '6', 'B' => '8'];

    private const TO_LETTER = ['0' => 'O', '1' => 'I', '2' => 'Z', '5' => 'S', '6' => 'G', '8' => 'B'];

    /**
     * The MRZ lines found in text (as typed, or an OCR's output): the first run of lines that fits a format.
     *
     * @return list<string>|null
     */
    public static function find(string $text): ?array
    {
        $lines = [];
        foreach (preg_split('/\R/', strtoupper($text)) ?: [] as $line) {
            $line = (string) preg_replace('/\s+/', '', strtr($line, ['«' => '<', '‹' => '<']));
            // A second line can hold a single < (a passport's personal number filled with a CNP), so only the run
            // as a whole must look like an MRZ (below).
            if (strlen($line) >= 28 && preg_match('/^[A-Z0-9<]+$/', $line) === 1) {
                $lines[] = $line;
            }
        }
        foreach (self::FORMATS as [$count, $length]) {
            for ($i = 0; $i + $count <= count($lines); $i++) {
                $run = array_slice($lines, $i, $count);
                if (count(array_filter($run, fn (string $l) => abs(strlen($l) - $length) <= 1)) === $count
                    && max(array_map(fn (string $l) => substr_count($l, '<'), $run)) >= 3) {
                    return array_map(fn (string $l) => substr(str_pad($l, $length, '<'), 0, $length), $run);
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return array{format: string, valid: bool, reason: string|null, checks: array<string, bool>, data: array<string, mixed>}
     */
    public static function parse(array $lines): array
    {
        $format = null;
        foreach (self::FORMATS as $name => [$count, $length]) {
            if (count($lines) === $count && count(array_filter($lines, fn ($l) => strlen($l) === $length)) === $count) {
                $format = $name;
            }
        }
        if ($format === null) {
            return ['format' => 'unknown', 'valid' => false, 'reason' => 'format', 'checks' => [], 'data' => []];
        }

        [$fields, $checks] = match ($format) {
            'TD3' => self::td3($lines[0], $lines[1]),
            'TD2' => self::td2($lines[0], $lines[1]),
            default => self::td1($lines[0], $lines[1], $lines[2]),
        };

        $birth = self::date($fields['birth'], true);
        $expiry = self::date($fields['expiry'], false);
        $data = [
            'document_type' => rtrim($fields['type'], '<'),
            'issuing_country' => rtrim($fields['issuer'], '<'),
            'surname' => $fields['surname'],
            'given_names' => $fields['given_names'],
            'document_number' => rtrim($fields['number'], '<'),
            'nationality' => rtrim($fields['nationality'], '<'),
            'date_of_birth' => $birth?->toDateString(),
            'age' => $birth !== null ? Digits::age($birth) : null,
            'sex' => match ($fields['sex']) {
                'M' => 'male',
                'F' => 'female',
                default => null,
            },
            'expiry_date' => $expiry?->toDateString(),
            'expired' => $expiry !== null ? $expiry->lt(Digits::today()) : null,
            'personal_number' => ($p = trim(str_replace('<', ' ', $fields['personal']))) !== '' ? $p : null,
            'optional_data' => ($o = trim(str_replace('<', ' ', $fields['optional']))) !== '' ? $o : null,
        ];
        if ($data['issuing_country'] === 'ROU' && str_starts_with($data['document_type'], 'I')) {
            // A Romanian ID card's number is a series and a number, e.g. "RX123456".
            if (preg_match('/^([A-Z]{2})(\d{6,7})$/', $data['document_number'], $m) === 1) {
                $data['series'] = $m[1];
                $data['series_number'] = $m[2];
            }
        }
        $data += self::romanianCnp($data, $fields['birth']);

        $reason = match (true) {
            in_array(false, $checks, true) => 'checksum',
            $birth === null => 'bad_date',
            $expiry === null => 'bad_date',
            default => null,
        };

        return ['format' => $format, 'valid' => $reason === null, 'reason' => $reason, 'checks' => $checks, 'data' => $data];
    }

    /** A check digit (ICAO 9303 part 3: weights 7, 3, 1). */
    public static function checkDigit(string $value): string
    {
        $sum = 0;
        foreach (str_split($value) as $i => $char) {
            $v = ctype_digit($char) ? (int) $char : (ctype_upper($char) ? ord($char) - 55 : 0);
            $sum += $v * [7, 3, 1][$i % 3];
        }

        return (string) ($sum % 10);
    }

    /** @return array{0: array<string, string>, 1: array<string, bool>} */
    private static function td3(string $l1, string $l2): array
    {
        $l2 = self::digits($l2, [[9, 9], [13, 19], [21, 27], [42, 43]]);
        $l2 = self::letters($l2, [[10, 12]]);
        [$surname, $given] = self::names(substr($l1, 5));
        $personal = substr($l2, 28, 14);

        return [[
            'type' => substr($l1, 0, 2), 'issuer' => self::lettersOnly(substr($l1, 2, 3)), 'surname' => $surname, 'given_names' => $given,
            'number' => substr($l2, 0, 9), 'nationality' => substr($l2, 10, 3), 'birth' => substr($l2, 13, 6), 'sex' => $l2[20],
            'expiry' => substr($l2, 21, 6), 'personal' => $personal, 'optional' => '',
        ], [
            'document_number' => self::checkDigit(substr($l2, 0, 9)) === $l2[9],
            'date_of_birth' => self::checkDigit(substr($l2, 13, 6)) === $l2[19],
            'expiry_date' => self::checkDigit(substr($l2, 21, 6)) === $l2[27],
            'personal_number' => trim($personal, '<') === '' ? in_array($l2[42], ['<', '0'], true) : self::checkDigit($personal) === $l2[42],
            'composite' => self::checkDigit(substr($l2, 0, 10).substr($l2, 13, 7).substr($l2, 21, 22)) === $l2[43],
        ]];
    }

    /** @return array{0: array<string, string>, 1: array<string, bool>} */
    private static function td2(string $l1, string $l2): array
    {
        $l2 = self::digits($l2, [[9, 9], [13, 19], [21, 27], [35, 35]]);
        $l2 = self::letters($l2, [[10, 12]]);
        [$surname, $given] = self::names(substr($l1, 5));

        return [[
            'type' => substr($l1, 0, 2), 'issuer' => self::lettersOnly(substr($l1, 2, 3)), 'surname' => $surname, 'given_names' => $given,
            'number' => substr($l2, 0, 9), 'nationality' => substr($l2, 10, 3), 'birth' => substr($l2, 13, 6), 'sex' => $l2[20],
            'expiry' => substr($l2, 21, 6), 'personal' => '', 'optional' => substr($l2, 28, 7),
        ], [
            'document_number' => self::checkDigit(substr($l2, 0, 9)) === $l2[9],
            'date_of_birth' => self::checkDigit(substr($l2, 13, 6)) === $l2[19],
            'expiry_date' => self::checkDigit(substr($l2, 21, 6)) === $l2[27],
            'composite' => self::checkDigit(substr($l2, 0, 10).substr($l2, 13, 7).substr($l2, 21, 14)) === $l2[35],
        ]];
    }

    /** @return array{0: array<string, string>, 1: array<string, bool>} */
    private static function td1(string $l1, string $l2, string $l3): array
    {
        $l1 = self::digits($l1, [[14, 14]]);
        $l2 = self::digits($l2, [[0, 6], [8, 14], [29, 29]]);
        $l2 = self::letters($l2, [[15, 17]]);
        [$surname, $given] = self::names($l3);

        return [[
            'type' => substr($l1, 0, 2), 'issuer' => self::lettersOnly(substr($l1, 2, 3)), 'surname' => $surname, 'given_names' => $given,
            'number' => substr($l1, 5, 9), 'nationality' => substr($l2, 15, 3), 'birth' => substr($l2, 0, 6), 'sex' => $l2[7],
            'expiry' => substr($l2, 8, 6), 'personal' => '', 'optional' => substr($l1, 15, 15).substr($l2, 18, 11),
        ], [
            'document_number' => self::checkDigit(substr($l1, 5, 9)) === $l1[14],
            'date_of_birth' => self::checkDigit(substr($l2, 0, 6)) === $l2[6],
            'expiry_date' => self::checkDigit(substr($l2, 8, 6)) === $l2[14],
            'composite' => self::checkDigit(substr($l1, 5, 25).substr($l2, 0, 7).substr($l2, 8, 7).substr($l2, 18, 11)) === $l2[29],
        ]];
    }

    /**
     * A Romanian document's CNP, where it is (a passport's personal number), checked and compared with the MRZ.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function romanianCnp(array $data, string $birth): array
    {
        $candidates = array_filter([$data['personal_number'], $data['optional_data']], 'is_string');
        // An older Romanian ID card (TD2) has the CNP's first digit and last six as its optional data: with the
        // MRZ's date of birth, the whole CNP (found on the owner's own card and passport, 2026-12-18).
        if ($data['issuing_country'] === 'ROU' && preg_match('/^(\d)(\d{6})$/', (string) $data['optional_data'], $m) === 1 && preg_match('/^\d{6}$/', $birth) === 1) {
            $candidates = [$m[1].$birth.$m[2]];
        }
        foreach ($candidates as $value) {
            if (preg_match('/\b(\d{13})\b/', $value, $m) !== 1) {
                continue;
            }
            $cnp = (new RomanianCnp)->check($m[1]);

            return ['cnp' => [
                'number' => $m[1],
                'valid' => $cnp->valid,
                'reason' => $cnp->reason,
                'matches_mrz' => $cnp->valid && ($cnp->data['date_of_birth'] ?? null) === $data['date_of_birth'] && ($cnp->data['sex'] ?? null) === $data['sex'],
                'data' => $cnp->data,
            ]];
        }

        return [];
    }

    /** @return array{0: string, 1: string} surname, given names */
    private static function names(string $field): array
    {
        $field = rtrim(self::lettersOnly($field), '<');
        [$surname, $given] = array_pad(explode('<<', $field, 2), 2, '');

        return [trim(str_replace('<', ' ', $surname)), trim((string) preg_replace('/\s+/', ' ', str_replace('<', ' ', $given)))];
    }

    /** @param  list<array{0: int, 1: int}>  $ranges  inclusive positions that must be digits */
    private static function digits(string $line, array $ranges): string
    {
        foreach ($ranges as [$from, $to]) {
            for ($i = $from; $i <= $to && $i < strlen($line); $i++) {
                $line[$i] = self::TO_DIGIT[$line[$i]] ?? $line[$i];
            }
        }

        return $line;
    }

    /** @param  list<array{0: int, 1: int}>  $ranges  inclusive positions that must be letters */
    private static function letters(string $line, array $ranges): string
    {
        foreach ($ranges as [$from, $to]) {
            for ($i = $from; $i <= $to && $i < strlen($line); $i++) {
                $line[$i] = self::TO_LETTER[$line[$i]] ?? $line[$i];
            }
        }

        return $line;
    }

    private static function lettersOnly(string $value): string
    {
        return strtr($value, self::TO_LETTER);
    }

    /** YYMMDD: a date of birth is the latest such date not in the future; an expiry date is in 2000–2099 (or the 1900s for 70 and later). */
    private static function date(string $yymmdd, bool $birth): ?CarbonImmutable
    {
        if (preg_match('/^\d{6}$/', $yymmdd) !== 1) {
            return null;
        }
        if ($birth) {
            return Digits::birthDate($yymmdd);
        }
        $yy = (int) substr($yymmdd, 0, 2);

        return Digits::date(($yy >= 70 ? 1900 : 2000) + $yy, (int) substr($yymmdd, 2, 2), (int) substr($yymmdd, 4, 2));
    }
}

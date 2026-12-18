<?php

namespace MailcheckerTools\Verification;

use Carbon\CarbonImmutable;

/** Helpers the ID number types share: cleaning, check digits, dates of birth. */
final class Digits
{
    /** The number without the separators people type (spaces, dashes, dots, slashes), upper-case. */
    public static function clean(string $number): string
    {
        return strtoupper((string) preg_replace('/[\s\-.\/]+/u', '', trim($number)));
    }

    /** The Luhn check (mod 10) over every digit, the last one being the check digit. */
    public static function luhn(string $digits): bool
    {
        $sum = 0;
        foreach (str_split(strrev($digits)) as $i => $char) {
            $d = (int) $char;
            if ($i % 2 === 1) {
                $d = $d * 2 > 9 ? $d * 2 - 9 : $d * 2;
            }
            $sum += $d;
        }

        return $sum % 10 === 0;
    }

    /**
     * Sum of each digit times its weight.
     *
     * @param  list<int>  $weights
     */
    public static function weighted(string $digits, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $sum += (int) $digits[$i] * $weight;
        }

        return $sum;
    }

    /** A real date, or null. */
    public static function date(int $year, int $month, int $day): ?CarbonImmutable
    {
        return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC') : null;
    }

    /**
     * A date of birth written YYMMDD with no century: the latest one that is not in the future (someone born in
     * 2010 rather than 1910). Null when it is not a date.
     */
    public static function birthDate(string $yymmdd, ?CarbonImmutable $today = null): ?CarbonImmutable
    {
        $today ??= self::today();
        [$yy, $mm, $dd] = [(int) substr($yymmdd, 0, 2), (int) substr($yymmdd, 2, 2), (int) substr($yymmdd, 4, 2)];
        $century = intdiv($today->year, 100) * 100;
        foreach ([$century, $century - 100, $century - 200] as $base) {
            $date = self::date($base + $yy, $mm, $dd);
            if ($date === null && ! checkdate($mm, $dd, 2000)) {
                return null; // not a date in any year (29 February only fails in some)
            }
            if ($date !== null && $date->lte($today)) {
                return $date;
            }
        }

        return null;
    }

    /** Whole years from $birth to today. */
    public static function age(CarbonImmutable $birth, ?CarbonImmutable $today = null): int
    {
        return (int) $birth->diffInYears($today ?? self::today());
    }

    public static function today(): CarbonImmutable
    {
        $now = now((string) config('app.timezone', 'UTC'));

        return CarbonImmutable::create($now->year, $now->month, $now->day, 0, 0, 0, 'UTC');
    }
}

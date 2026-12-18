<?php

namespace MailcheckerTools\Verification;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Working days worked out from a country's public holidays, which a callable gives per year (the client asks the
 * Mail Checker once per country and year, and caches them). A working day is Monday to Friday and not a holiday;
 * the same rules as the Mail Checker's own answers.
 */
final class WorkingDays
{
    /** @var array<string, array<string, true>> "ZA:2026" => dates */
    private array $years = [];

    /** @param  callable(string, int): list<array{date: string}>  $holidays */
    public function __construct(private $holidays) {}

    public function isWorkingDay(string $country, DateTimeInterface|string $date): bool
    {
        $day = self::day($date);

        return (int) $day->format('N') < 6 && ! isset($this->year($country, (int) $day->format('Y'))[$day->format('Y-m-d')]);
    }

    public function add(string $country, DateTimeInterface|string $date, int $days): string
    {
        if (abs($days) > 1000) {
            throw new InvalidArgumentException('At most 1000 working days.');
        }
        $day = self::day($date);
        if ($days === 0) {
            return $this->isWorkingDay($country, $day) ? $day->format('Y-m-d') : $this->add($country, $day, 1);
        }
        $step = $days > 0 ? '+1 day' : '-1 day';
        for ($left = abs($days); $left > 0;) {
            $day = $day->modify($step);
            if ($this->isWorkingDay($country, $day)) {
                $left--;
            }
        }

        return $day->format('Y-m-d');
    }

    public function between(string $country, DateTimeInterface|string $from, DateTimeInterface|string $to): int
    {
        $first = self::day($from);
        $last = self::day($to);
        if ($last < $first) {
            return -$this->between($country, $last, $first);
        }
        $count = 0;
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $count += $this->isWorkingDay($country, $day) ? 1 : 0;
        }

        return $count;
    }

    /** @return array<string, true> */
    private function year(string $country, int $year): array
    {
        $key = strtoupper($country).':'.$year;
        if (! isset($this->years[$key])) {
            $this->years[$key] = [];
            foreach (($this->holidays)(strtoupper($country), $year) as $holiday) {
                $this->years[$key][(string) $holiday['date']] = true;
            }
        }

        return $this->years[$key];
    }

    private static function day(DateTimeInterface|string $date): DateTimeImmutable
    {
        if ($date instanceof DateTimeInterface) {
            return new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC'));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw new InvalidArgumentException('Dates are written YYYY-MM-DD.');
        }

        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}

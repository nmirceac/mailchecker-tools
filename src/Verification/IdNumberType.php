<?php

namespace MailcheckerTools\Verification;

/**
 * One kind of identification number: its format, check digit and what its digits say. Implementations work on the
 * number alone (no database, no outside call), so mailchecker-tools can hold the same rules.
 */
interface IdNumberType
{
    /** e.g. za_id */
    public function type(): string;

    /** ISO 3166 code */
    public function country(): string;

    /** e.g. South African ID number */
    public function label(): string;

    /** Whether this is the country's number for people (the type used when only a country is given). */
    public function personal(): bool;

    public function check(string $number): IdNumberResult;
}

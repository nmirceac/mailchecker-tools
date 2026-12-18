<?php

namespace MailcheckerTools\Verification;

use MailcheckerTools\Verification\Types\BulgarianEgn;
use MailcheckerTools\Verification\Types\RomanianCnp;
use MailcheckerTools\Verification\Types\RomanianCui;
use MailcheckerTools\Verification\Types\SouthAfricanId;
use MailcheckerTools\Verification\Types\SouthAfricanTaxNumber;

/**
 * The ID number types known, each confirmed from a published source (python-stdnum, Wikipedia; 2026-12-18). Left
 * out until a source confirms their rules: South African VAT and company registration numbers, Moldova's IDNP, and
 * the national IDs of Zimbabwe, Botswana and Namibia.
 */
final class IdNumberTypes
{
    /** @var list<class-string<IdNumberType>> */
    private const TYPES = [SouthAfricanId::class, SouthAfricanTaxNumber::class, RomanianCnp::class, RomanianCui::class, BulgarianEgn::class];

    /** @return array<string, IdNumberType> type => implementation */
    public static function all(): array
    {
        $types = [];
        foreach (self::TYPES as $class) {
            $type = new $class;
            $types[$type->type()] = $type;
        }

        return $types;
    }

    public static function find(?string $type): ?IdNumberType
    {
        return $type === null ? null : (self::all()[strtolower($type)] ?? null);
    }

    /** The country's number for people, if one is known. */
    public static function personalFor(string $country): ?IdNumberType
    {
        foreach (self::all() as $type) {
            if ($type->personal() && $type->country() === strtoupper($country)) {
                return $type;
            }
        }

        return null;
    }

    /** @return list<array{value: string, title: string, country: string, personal: bool}> */
    public static function options(): array
    {
        return array_values(array_map(fn (IdNumberType $t) => ['value' => $t->type(), 'title' => $t->label(), 'country' => $t->country(), 'personal' => $t->personal()], self::all()));
    }
}

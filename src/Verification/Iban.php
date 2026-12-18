<?php

namespace MailcheckerTools\Verification;

/**
 * An IBAN checked without a call: the country's length and BBAN format (SWIFT's IBAN registry, release 202609r103,
 * the same the Mail Checker uses) and the mod-97 check digits. The reasons are the Mail Checker's: format,
 * bad_country, length, checksum. Bank names come only from the API (Mailcheck::bankAccount()).
 */
final class Iban
{
    /** @var array<string, array{0: int, 1: string, 2: int, 3: int, 4: int|null, 5: int|null, 6: bool|null, 7: string}> country => [IBAN length, BBAN regex, bank start, bank end, branch start, branch end, SEPA, name] */
    private const COUNTRIES = [
        'AD' => [24, '/^\\d{4}\\d{4}[A-Z0-9]{12}$/', 0, 4, 4, 8, true, 'Andorra'],
        'AE' => [23, '/^\\d{3}\\d{16}$/', 0, 3, null, null, false, 'United Arab Emirates (The)'],
        'AL' => [28, '/^\\d{8}[A-Z0-9]{16}$/', 0, 3, 3, 8, false, 'Albania'],
        'AT' => [20, '/^\\d{5}\\d{11}$/', 0, 5, null, null, true, 'Austria'],
        'AZ' => [28, '/^[A-Z]{4}[A-Z0-9]{20}$/', 0, 4, null, null, false, 'Azerbaijan'],
        'BA' => [20, '/^\\d{3}\\d{3}\\d{8}\\d{2}$/', 0, 3, 3, 6, false, 'Bosnia and Herzegovina'],
        'BE' => [16, '/^\\d{3}\\d{7}\\d{2}$/', 0, 3, null, null, true, 'Belgium'],
        'BG' => [22, '/^[A-Z]{4}\\d{4}\\d{2}[A-Z0-9]{8}$/', 0, 4, 4, 8, true, 'Bulgaria'],
        'BH' => [22, '/^[A-Z]{4}[A-Z0-9]{14}$/', 0, 4, null, null, false, 'Bahrain'],
        'BI' => [27, '/^\\d{5}\\d{5}\\d{11}\\d{2}$/', 0, 5, 5, 10, false, 'Burundi'],
        'BR' => [29, '/^[A-Z0-9]{8}\\d{5}\\d{10}[A-Z0-9]{1}[A-Z0-9]{1}$/', 0, 8, 8, 13, false, 'Brazil'],
        'BY' => [28, '/^[A-Z0-9]{4}\\d{4}[A-Z0-9]{16}$/', 0, 4, null, null, false, 'Belarus'],
        'CH' => [21, '/^\\d{5}[A-Z0-9]{12}$/', 0, 5, null, null, true, 'Switzerland'],
        'CR' => [22, '/^\\d{4}\\d{14}$/', 0, 4, null, null, false, 'Costa Rica'],
        'CY' => [28, '/^\\d{3}\\d{5}[A-Z0-9]{16}$/', 0, 3, 3, 8, true, 'Cyprus'],
        'CZ' => [24, '/^\\d{4}\\d{16}$/', 0, 4, null, null, true, 'Czechia'],
        'DE' => [22, '/^\\d{8}\\d{10}$/', 0, 8, null, null, true, 'Germany'],
        'DJ' => [27, '/^\\d{5}\\d{5}\\d{11}\\d{2}$/', 0, 5, 5, 10, false, 'Djibouti'],
        'DK' => [18, '/^\\d{4}\\d{9}\\d{1}$/', 0, 4, null, null, true, 'Denmark'],
        'DO' => [28, '/^[A-Z0-9]{4}\\d{20}$/', 0, 4, null, null, false, 'Dominican Republic'],
        'EE' => [20, '/^\\d{2}\\d{14}$/', 0, 2, null, null, true, 'Estonia'],
        'EG' => [29, '/^\\d{4}\\d{4}\\d{17}$/', 0, 4, 4, 8, false, 'Egypt'],
        'ES' => [24, '/^\\d{4}\\d{4}\\d{1}\\d{1}\\d{10}$/', 0, 4, 4, 8, true, 'Spain'],
        'FI' => [18, '/^\\d{3}\\d{11}$/', 0, 3, null, null, true, 'Finland'],
        'FK' => [18, '/^[A-Z]{2}\\d{12}$/', 0, 2, null, null, false, 'Falkland Islands (Malvinas)'],
        'FO' => [18, '/^\\d{4}\\d{9}\\d{1}$/', 0, 4, null, null, false, 'Faroe Islands'],
        'FR' => [27, '/^\\d{5}\\d{5}[A-Z0-9]{11}\\d{2}$/', 0, 5, null, null, true, 'France'],
        'GB' => [22, '/^[A-Z]{4}\\d{6}\\d{8}$/', 0, 4, 4, 10, true, 'United Kingdom'],
        'GE' => [22, '/^[A-Z]{2}\\d{16}$/', 0, 2, null, null, false, 'Georgia'],
        'GI' => [23, '/^[A-Z]{4}[A-Z0-9]{15}$/', 0, 4, null, null, true, 'Gibraltar'],
        'GL' => [18, '/^\\d{4}\\d{9}\\d{1}$/', 0, 4, null, null, false, 'Greenland'],
        'GR' => [27, '/^\\d{3}\\d{4}[A-Z0-9]{16}$/', 0, 3, 3, 7, true, 'Greece'],
        'GT' => [28, '/^[A-Z0-9]{4}[A-Z0-9]{20}$/', 0, 4, null, null, false, 'Guatemala'],
        'HN' => [28, '/^[A-Z]{4}\\d{20}$/', 0, 4, null, null, false, 'Honduras'],
        'HR' => [21, '/^\\d{7}\\d{10}$/', 0, 7, null, null, true, 'Croatia'],
        'HU' => [28, '/^\\d{3}\\d{4}\\d{1}\\d{15}\\d{1}$/', 0, 3, 3, 7, true, 'Hungary'],
        'IE' => [22, '/^[A-Z]{4}\\d{6}\\d{8}$/', 0, 4, 4, 10, true, 'Ireland'],
        'IL' => [23, '/^\\d{3}\\d{3}\\d{13}$/', 0, 3, 3, 6, false, 'Israel'],
        'IQ' => [23, '/^[A-Z]{4}\\d{3}\\d{12}$/', 0, 4, 4, 7, false, 'Iraq'],
        'IS' => [26, '/^\\d{4}\\d{2}\\d{6}\\d{10}$/', 0, 2, 2, 4, true, 'Iceland'],
        'IT' => [27, '/^[A-Z]{1}\\d{5}\\d{5}[A-Z0-9]{12}$/', 1, 6, 6, 11, true, 'Italy'],
        'JO' => [30, '/^[A-Z]{4}\\d{4}[A-Z0-9]{18}$/', 0, 4, 4, 8, false, 'Jordan'],
        'KW' => [30, '/^[A-Z]{4}[A-Z0-9]{22}$/', 0, 4, null, null, false, 'Kuwait'],
        'KZ' => [20, '/^\\d{3}[A-Z0-9]{13}$/', 0, 3, null, null, false, 'Kazakhstan'],
        'LB' => [28, '/^\\d{4}[A-Z0-9]{20}$/', 0, 4, null, null, false, 'Lebanon'],
        'LC' => [32, '/^[A-Z]{4}[A-Z0-9]{24}$/', 0, 4, null, null, false, 'Saint Lucia'],
        'LI' => [21, '/^\\d{5}[A-Z0-9]{12}$/', 0, 5, null, null, true, 'Liechtenstein'],
        'LT' => [20, '/^\\d{5}\\d{11}$/', 0, 5, null, null, true, 'Lithuania'],
        'LU' => [20, '/^\\d{3}[A-Z0-9]{13}$/', 0, 3, null, null, true, 'Luxembourg'],
        'LV' => [21, '/^[A-Z]{4}[A-Z0-9]{13}$/', 0, 4, null, null, true, 'Latvia'],
        'LY' => [25, '/^\\d{3}\\d{3}\\d{15}$/', 0, 3, 3, 6, false, 'Libya'],
        'MC' => [27, '/^\\d{5}\\d{5}[A-Z0-9]{11}\\d{2}$/', 0, 5, 5, 10, true, 'Monaco'],
        'MD' => [24, '/^[A-Z0-9]{2}[A-Z0-9]{18}$/', 0, 2, null, null, false, '"Moldova, Republic of"'],
        'ME' => [22, '/^\\d{3}\\d{13}\\d{2}$/', 0, 3, null, null, false, 'Montenegro'],
        'MK' => [19, '/^\\d{3}[A-Z0-9]{10}\\d{2}$/', 0, 3, null, null, false, 'North Macedonia'],
        'MN' => [20, '/^\\d{4}\\d{12}$/', 0, 4, null, null, false, 'Mongolia'],
        'MR' => [27, '/^\\d{5}\\d{5}\\d{11}\\d{2}$/', 0, 5, 5, 10, false, 'Mauritania'],
        'MT' => [31, '/^[A-Z]{4}\\d{5}[A-Z0-9]{18}$/', 0, 4, 4, 9, true, 'Malta'],
        'MU' => [30, '/^[A-Z]{4}\\d{2}\\d{2}\\d{12}\\d{3}[A-Z]{3}$/', 0, 6, 6, 8, false, 'Mauritius'],
        'NI' => [28, '/^[A-Z]{4}\\d{20}$/', 0, 4, null, null, false, 'Nicaragua'],
        'NL' => [18, '/^[A-Z]{4}\\d{10}$/', 0, 4, null, null, true, 'Netherlands (The)'],
        'NO' => [15, '/^\\d{4}\\d{6}\\d{1}$/', 0, 4, null, null, true, 'Norway'],
        'OM' => [23, '/^\\d{3}[A-Z0-9]{16}$/', 0, 3, null, null, false, 'Oman'],
        'PK' => [24, '/^[A-Z]{4}[A-Z0-9]{16}$/', 0, 4, null, null, false, 'Pakistan'],
        'PL' => [28, '/^\\d{8}\\d{16}$/', 0, 8, null, null, true, 'Poland'],
        'PS' => [29, '/^[A-Z]{4}[A-Z0-9]{21}$/', 0, 4, null, null, false, '"Palestine, State of"'],
        'PT' => [25, '/^\\d{4}\\d{4}\\d{11}\\d{2}$/', 0, 4, null, null, true, 'Portugal'],
        'QA' => [29, '/^[A-Z]{4}[A-Z0-9]{21}$/', 0, 4, null, null, false, 'Qatar'],
        'RO' => [24, '/^[A-Z]{4}[A-Z0-9]{16}$/', 0, 4, null, null, true, 'Romania'],
        'RS' => [22, '/^\\d{3}\\d{13}\\d{2}$/', 0, 3, null, null, false, 'Serbia'],
        'RU' => [33, '/^\\d{9}\\d{5}[A-Z0-9]{15}$/', 0, 9, 9, 14, false, 'Russian Federation'],
        'SA' => [24, '/^\\d{2}[A-Z0-9]{18}$/', 0, 2, null, null, false, 'Saudi Arabia'],
        'SC' => [31, '/^[A-Z]{4}\\d{2}\\d{2}\\d{16}[A-Z]{3}$/', 0, 6, 6, 8, false, 'Seychelles'],
        'SD' => [18, '/^\\d{2}\\d{12}$/', 0, 2, null, null, false, 'Sudan'],
        'SE' => [24, '/^\\d{3}\\d{16}\\d{1}$/', 0, 3, null, null, true, 'Sweden'],
        'SI' => [19, '/^\\d{5}\\d{8}\\d{2}$/', 0, 5, null, null, true, 'Slovenia'],
        'SK' => [24, '/^\\d{4}\\d{6}\\d{10}$/', 0, 4, null, null, true, 'Slovakia'],
        'SM' => [27, '/^[A-Z]{1}\\d{5}\\d{5}[A-Z0-9]{12}$/', 1, 6, 6, 11, true, 'San Marino'],
        'SO' => [23, '/^\\d{4}\\d{3}\\d{12}$/', 0, 4, 4, 7, false, 'Somalia'],
        'ST' => [25, '/^\\d{4}\\d{4}\\d{11}\\d{2}$/', 0, 4, 4, 8, false, 'Sao Tome and Principe'],
        'SV' => [28, '/^[A-Z]{4}\\d{20}$/', 0, 4, null, null, false, 'El Salvador'],
        'TL' => [23, '/^\\d{3}\\d{14}\\d{2}$/', 0, 3, null, null, false, 'Timor-Leste'],
        'TN' => [24, '/^\\d{2}\\d{3}\\d{13}\\d{2}$/', 0, 2, 2, 5, false, 'Tunisia'],
        'TR' => [26, '/^\\d{5}\\d{1}[A-Z0-9]{16}$/', 0, 5, null, null, false, 'Turkiye'],
        'UA' => [29, '/^\\d{6}[A-Z0-9]{19}$/', 0, 6, null, null, false, 'Ukraine'],
        'VA' => [22, '/^\\d{3}\\d{15}$/', 0, 3, null, null, true, 'Holy See'],
        'VG' => [24, '/^[A-Z]{4}\\d{16}$/', 0, 4, null, null, false, 'Virgin Islands (British)'],
        'XK' => [20, '/^\\d{4}\\d{10}\\d{2}$/', 0, 2, 2, 4, false, 'Kosovo'],
        'YE' => [30, '/^[A-Z]{4}\\d{4}[A-Z0-9]{18}$/', 0, 4, 4, 8, false, 'Yemen'],
    ];

    /**
     * @return array{valid: bool, reason: string|null, country: string|null, data: array<string, mixed>}
     */
    public static function check(string $value): array
    {
        $iban = strtoupper((string) preg_replace('/[\s\-]+/', '', $value));
        $country = preg_match('/^[A-Z]{2}/', $iban) === 1 ? substr($iban, 0, 2) : null;
        $invalid = fn (string $reason) => ['valid' => false, 'reason' => $reason, 'country' => $country, 'data' => ['iban' => $iban]];
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{1,30}$/', $iban) !== 1) {
            return $invalid('format');
        }
        $rules = self::COUNTRIES[(string) $country] ?? null;
        if ($rules === null) {
            return $invalid('bad_country');
        }
        if (strlen($iban) !== $rules[0]) {
            return $invalid('length');
        }
        $bban = substr($iban, 4);
        if (preg_match($rules[1], $bban) !== 1) {
            return $invalid('format');
        }
        if (self::mod97($bban.substr($iban, 0, 4)) !== 1) {
            return $invalid('checksum');
        }

        return ['valid' => true, 'reason' => null, 'country' => $country, 'data' => [
            'iban' => $iban,
            'print' => trim(chunk_split($iban, 4, ' ')),
            'country_name' => $rules[7],
            'check_digits' => substr($iban, 2, 2),
            'bban' => $bban,
            'bank_code' => substr($bban, $rules[2], $rules[3] - $rules[2]),
            'branch_code' => $rules[4] !== null && $rules[5] !== null ? substr($bban, $rules[4], $rules[5] - $rules[4]) : null,
            'sepa' => $rules[6],
        ]];
    }

    /** @return list<string> */
    public static function countries(): array
    {
        return array_keys(self::COUNTRIES);
    }

    private static function mod97(string $value): int
    {
        $remainder = 0;
        foreach (str_split($value) as $char) {
            $digits = ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
            foreach (str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder;
    }
}

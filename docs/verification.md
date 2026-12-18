# Verification

ID numbers, bank accounts, passports and ID cards, South African driving licences and ID books, public holidays and
working days. Every call needs the token ability `verify:check` (granted to existing tokens). Needs the Mail Checker
release of 2026-12-18 or later.

Nothing here can say whether a number or a document was **issued**, or **who it belongs to**: a valid check digit
means well formed, and a barcode or MRZ that reads shows what the document holds, not that it is genuine.

## ID numbers

```php
Mailcheck::idNumber('800101 5009 087');                  // South African ID number (the default country's)
Mailcheck::idNumber('1630615123457', country: 'RO');      // Romanian CNP
Mailcheck::idNumber('RO18547290', type: 'ro_cui');        // Romanian company tax code
```

| Type | What `data` holds |
|---|---|
| `za_id` South African ID number | `date_of_birth`, `age`, `sex`, `citizenship` (`citizen`, `permanent_resident`, `refugee`) |
| `za_tax` South African income tax number | (validity only) |
| `ro_cnp` Romanian CNP | `date_of_birth`, `age`, `sex`, `resident` (`romanian`, `foreign_resident`, `foreigner`), `county` |
| `ro_cui` Romanian company tax code | `ro_prefix` |
| `bg_egn` Bulgarian EGN | `date_of_birth`, `age`, `sex` |

An invalid number is an answer: `valid` false and a `reason` (`not_digits`, `length`, `bad_date`, `bad_citizenship`,
`bad_first_digit`, `bad_county`, `checksum`).

## Bank accounts

```php
Mailcheck::iban('RO49 AAAA 1B31 0075 9384 0000');
Mailcheck::bankAccount(['branch_code' => '250655', 'account' => '62000000000']);   // South Africa has no IBAN
```

An IBAN is checked against SWIFT's registry (country, length, format, check digits) and split: `bank_code`,
`branch_code`, `bban`, `print`, `sepa`; Romanian banks get `bank` (`name`, `bic`; `TREZ` is the State Treasury). A
South African account gets its `bank` from a universal branch code; the banks' own check digits are not public, so
`cdv_checked` is false. Neither says whether the account exists.

## Passports and ID cards

```php
Mailcheck::mrz("P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<\nL898902C36UTO7408122F1204159ZE184226B<<<<<10");
Mailcheck::mrz(image: storage_path('app/uploads/passport.jpg'), card: true);   // a photo or scan: JPEG, PNG, WebP, PDF
```

`checks` has each check digit; `data` the document type, issuing country, names, document number, nationality, date of
birth, age, sex, expiry and `expired`, personal number. Romanian documents get `cnp` (a passport's, or an older ID
card's rebuilt from its MRZ), checked and compared with the MRZ. From a photo, only a reading whose check digits all
pass is answered; otherwise a `MailcheckApiException` with status 422. `card: true` adds `card_png` (base64): the data
laid out like the document, marked as decoded data.

## South African driving licences and ID books

```php
Mailcheck::drivingLicence(barcode: $base64FromYourScanner);            // the PDF417's raw bytes: the reliable way
Mailcheck::drivingLicence(image: '/path/to/back-of-card.jpg', card: true);
Mailcheck::saIdDocument(image: '/path/to/id-book-barcode-page.pdf');   // the ID book's barcode: the ID number
```

A licence answer has the card's data (names, ID number, licence number, dates, vehicle codes, restrictions, PrDP),
`checks`, `valid`, `expired` and the `portrait` (a PNG data URI); learner's and temporary licences are read too.
A scanner must hand over the barcode's **bytes**, not its text. Photos and scans take a few seconds
(`MailcheckClient::UPLOAD_TIMEOUT`, 45 s, is used for them).

## Holidays and working days

```php
Mailcheck::holidays('ZA', 2026);                         // date, name, local_name, observed, declared
Mailcheck::isWorkingDay('RO', '2026-12-01');             // false: Romania's National Day
Mailcheck::addWorkingDays('ZA', '2026-12-18', 5);        // '2026-12-28'
Mailcheck::nextWorkingDay('ZA', now());
Mailcheck::workingDaysBetween('ZA', '2026-12-18', '2027-01-15');   // both days included
```

South Africa from 1995 and Romania from 2005, with the days their governments declared. A country's year is asked
once and cached (`MAILCHECKER_HOLIDAYS_CACHE_DAYS`, 30); the rest is worked out in your app without a call.

## Validation rules (no call)

```php
use MailcheckerTools\Rules\{IdNumber, Iban, SouthAfricanBankAccount, Mrz};

'id_number' => ['required', new IdNumber('za_id')],
'cnp' => ['required', new IdNumber(country: 'RO')],
'iban' => ['required', new Iban],                     // new Iban(['RO']) for Romanian accounts only
'account' => ['required', new SouthAfricanBankAccount('branch_code')],
'mrz' => ['required', new Mrz(matchingCnp: true)],
```

The rules hold the Mail Checker's own rules and are tested against its cases, so a value they pass, the API passes.

## Testing

`Mailcheck::fake()` works ID numbers, IBANs, South African accounts and MRZ text out with the same rules; licences
answer a made-up card (`withDocuments(['licence' => …])` for your own answer or an exception, also for `mrz` and
`za_id_document` photos), holidays what `withHolidays('ZA', 2026, ['2026-12-25'])` gives (weekends only otherwise).
`assertVerified('id_number', times: 1)`, `assertNothingVerified()`.

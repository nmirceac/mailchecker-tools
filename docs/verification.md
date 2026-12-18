# Verification

ID numbers, bank accounts, passports and ID cards, South African driving licences and ID books, public holidays and
working days.

- Token ability: `verify:check` (granted to every existing token).
- Needs the Mail Checker release of 2026-12-18 or later and mailchecker-tools 0.0.12.
- Every example on this page is made up or published: python-stdnum's documented numbers, SWIFT's example IBANs, ICAO's
  specimen passport (Anna Maria Eriksson of Utopia), and a synthetic licence. None belongs to a real person.

**What these checks can't tell you.** A valid check digit means a number is well formed, not that it was issued or
whose it is. A barcode or machine-readable zone that reads shows what the document holds, not that the document is
genuine: the keys that decode South African licences are public, and an MRZ is easy to print. Compare the portrait,
or the document, with the person where it matters.

**Personal data.** These answers are personal data (POPIA, GDPR): keep them only as long as you need them, and don't
log them. The Mail Checker keeps each verification, in full and with a licence's portrait, for 90 days (its request
log), then deletes it. Photos and scans you send are read and deleted at once, never kept.

| | Method | Endpoint |
|---|---|---|
| [ID numbers](#id-numbers) | `Mailcheck::idNumber()` | `POST /api/v2/id-numbers` |
| [Bank accounts](#bank-accounts) | `Mailcheck::bankAccount()`, `iban()` | `POST /api/v2/bank-accounts` |
| [Passports and ID cards](#passports-and-id-cards) | `Mailcheck::mrz()` | `POST /api/v2/mrz` |
| [South African driving licences](#south-african-driving-licences) | `Mailcheck::drivingLicence()` | `POST /api/v2/driving-licences` |
| [South African ID books](#south-african-id-books) | `Mailcheck::saIdDocument()` | `POST /api/v2/za-id-documents` |
| [Holidays and working days](#holidays-and-working-days) | `Mailcheck::holidays()`, `isWorkingDay()`, … | `GET /api/v2/holidays/…`, `/working-days/…` |
| [Validation rules](#validation-rules-no-call) | `IdNumber`, `Iban`, `SouthAfricanBankAccount`, `Mrz` | none: checked in your app |

## ID numbers

```php
use MailcheckerTools\Facades\Mailcheck;

Mailcheck::idNumber('8001015009087');                     // the default country's number for people
Mailcheck::idNumber('800101 5009 087', type: 'za_id');    // spaces, dashes, dots and slashes are ignored
Mailcheck::idNumber('1630615123457', country: 'RO');      // Romania's: the CNP
Mailcheck::idNumber('RO18547290', type: 'ro_cui');        // a Romanian company's tax code
```

Without `type`, the number for people of `country` is used; without either, of your application's default country (set
on its page in the portal), else South Africa's.

The answer for `8001015009087`:

```json
{
  "number": "8001015009087",
  "valid": true,
  "reason": null,
  "type": "za_id",
  "type_label": "South African ID number",
  "country": "ZA",
  "formatted": "800101 5009 08 7",
  "data": {
    "date_of_birth": "1980-01-01",
    "age": 46,
    "sex": "male",
    "citizenship": "citizen"
  }
}
```

| `type` | Number | What `data` holds |
|---|---|---|
| `za_id` | South African ID number, 13 digits | `date_of_birth` (the century is the latest that isn't in the future), `age`, `sex`, `citizenship`: `citizen`, `permanent_resident` or `refugee` |
| `za_tax` | South African income tax number, 10 digits starting 0, 1, 2, 3 or 9 | nothing: valid or not (`formatted` is `0001/339/05/0`) |
| `ro_cnp` | Romanian CNP, 13 digits | `date_of_birth`, `age`, `sex` (null for foreigners, first digit 9), `resident`: `romanian`, `foreign_resident` or `foreigner`, `county`: `{code, name}` (where the CNP was issued: a county, a Bucharest sector, `70` any county) |
| `ro_cui` | Romanian company tax code (CUI/CIF), 2–10 digits, with or without `RO` | `ro_prefix`: whether it was written with `RO` (the form used for VAT). The company's name and VAT status are not looked up. |
| `bg_egn` | Bulgarian EGN, 10 digits | `date_of_birth`, `age`, `sex` |

A South African ID number doesn't encode a race any more (the digit before the check digit is 8 or 9 for everyone), so
nothing is returned for it.

An invalid number is an answer, not an error: `valid` is false, `data` is empty and `reason` says why.

| `reason` | Meaning |
|---|---|
| `not_digits` | something other than digits (and separators) |
| `length` | too short or too long for the type |
| `bad_date` | the date of birth isn't a real date (or is in the future) |
| `bad_citizenship` | a South African ID's citizenship digit isn't 0, 1 or 2 |
| `bad_first_digit` | a first digit the type doesn't allow (a CNP's 0, a tax number's 4…) |
| `bad_county` | a CNP's county code that doesn't exist |
| `checksum` | the check digit is wrong: usually a typo |

An unknown `type`, or a country without a known number for people, is a `MailcheckApiException` with status 422.

## Bank accounts

```php
Mailcheck::iban('RO49 AAAA 1B31 0075 9384 0000');
Mailcheck::bankAccount(['iban' => 'GB29 NWBK 6016 1331 9268 19']);
Mailcheck::bankAccount(['branch_code' => '250655', 'account' => '62000000000']);   // South Africa has no IBAN
```

### IBANs

Checked against SWIFT's IBAN registry: the country, its length and account format, and the two check digits. The answer
for SWIFT's Romanian example:

```json
{
  "type": "iban",
  "country": "RO",
  "valid": true,
  "reason": null,
  "data": {
    "iban": "RO49AAAA1B31007593840000",
    "print": "RO49 AAAA 1B31 0075 9384 0000",
    "country_name": "Romania",
    "check_digits": "49",
    "bban": "AAAA1B31007593840000",
    "bank_code": "AAAA",
    "branch_code": null,
    "sepa": true,
    "bank": { "code": "AAAA", "name": null, "bic": null }
  }
}
```

- `bank_code` and `branch_code` are cut from the positions the registry gives for the country (`branch_code` is null
  where a country has none: for SWIFT's British example it is `601613`).
- `sepa`: whether the country is in the Single Euro Payments Area.
- `bank`, Romanian IBANs only: the bank's `name` and `bic` for the main banks (BCR, BRD, Banca Transilvania, ING, Raiffeisen,
  UniCredit, CEC, Libra, BNR, and `TREZ`, the State Treasury, whose accounts are public budgets', where taxes are paid).
  An unknown code has `name` and `bic` null. Other countries: null.
- `reason` when not valid: `format` (not an IBAN's shape), `bad_country` (no IBAN in that country), `length`, `checksum`.

### South African accounts

South Africa uses a branch code and an account number:

```json
{
  "type": "za_account",
  "country": "ZA",
  "valid": true,
  "reason": null,
  "data": {
    "branch_code": "250655",
    "account": "62000000000",
    "bank": "FNB",
    "universal_branch_code": true,
    "cdv_checked": false
  }
}
```

- `bank` comes from a bank's universal branch code (ABSA 632005, FNB 250655, Standard Bank 051001, Nedbank 198765,
  Capitec 470010, Investec 580105, African Bank 430000, TymeBank 678910, Discovery Bank 679000, Bidvest Bank 462005,
  Bank Zero 888000). A branch's own code is valid but has `bank` null: ask for the universal code.
- The banks' own check-digit rules (BankservAfrica's CDV) are not public, so the account number is checked for its
  form only (6 to 11 digits): `cdv_checked` is false.
- `reason` when not valid: `bad_branch_code` (not 6 digits), `not_digits`, `length`.

Neither kind of answer says whether the account exists or whose it is: that is between banks (confirmation of payee).
A request with neither an IBAN nor a branch code and account is a 422.

## Passports and ID cards

A passport's photo page, and many ID cards, end in a machine-readable zone (MRZ): two or three lines of capitals, digits
and `<`, with check digits. Send the lines as text, or a photo or scan of the page:

```php
Mailcheck::mrz("P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<\nL898902C36UTO7408122F1204159ZE184226B<<<<<10");
Mailcheck::mrz(image: storage_path('app/uploads/passport.jpg'));           // JPEG, PNG, WebP or PDF, up to 10 MB
Mailcheck::mrz(image: $request->file('passport')->getRealPath(), card: true);
```

The answer for ICAO's specimen (it expired in 2012):

```json
{
  "format": "TD3",
  "document": "passport",
  "valid": true,
  "reason": null,
  "checks": {
    "document_number": true,
    "date_of_birth": true,
    "expiry_date": true,
    "personal_number": true,
    "composite": true
  },
  "source": "text",
  "mrz": [
    "P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<",
    "L898902C36UTO7408122F1204159ZE184226B<<<<<10"
  ],
  "data": {
    "document_type": "P",
    "issuing_country": "UTO",
    "surname": "ERIKSSON",
    "given_names": "ANNA MARIA",
    "document_number": "L898902C3",
    "nationality": "UTO",
    "date_of_birth": "1974-08-12",
    "age": 52,
    "sex": "female",
    "expiry_date": "2012-04-15",
    "expired": true,
    "personal_number": "ZE184226B",
    "optional_data": null
  },
  "reference": "VR-1234"
}
```

- `format`: `TD3` (passports, 2 × 44 characters), `TD2` (2 × 36) or `TD1` (ID cards, 3 × 30). `document`: `passport`,
  `id_card`, `visa` or null.
- `checks`: each check digit (`personal_number` on passports only). `valid` is true when they all pass and the dates are
  real; else `reason` is `checksum` or `bad_date`, and for text that holds no MRZ, `format`.
- Countries are ICAO's three-letter codes (`ROU`, `ZAF`, `D` for Germany).
- A Romanian ID card's number has a series and a number: `data.series` and `data.series_number` too.
- OCR's usual mix-ups (O and 0, I and 1, B and 8…) are corrected where only digits or only letters can be, before the
  check digits decide.

**Romanian documents** also get `data.cnp`: a passport's personal number is the holder's CNP, and an older ID card (TD2)
carries the CNP's first digit and last six, which with the date of birth make the whole CNP. It is checked and compared
with the MRZ's date of birth and sex. For a made-up passport of "SPECIMEN ION":

```
P<ROUSPECIMEN<<ION<<<<<<<<<<<<<<<<<<<<<<<<<<
0512345673ROU6306151M30010191630615123457<46
```

```json
"cnp": {
  "number": "1630615123457",
  "valid": true,
  "reason": null,
  "matches_mrz": true,
  "data": { "date_of_birth": "1963-06-15", "age": 63, "sex": "male", "resident": "romanian", "county": { "code": "12", "name": "Cluj" } }
}
```

`matches_mrz: false` means the CNP is valid but belongs to another birth date or sex than the MRZ says. No check digit
covers the sex, so this is the only check that catches a changed one.

**Photos and scans** are read by OCR on the Mail Checker, best effort, in a few seconds (`source: "image"`). Only a
reading whose check digits all pass is answered. Otherwise the call throws a `MailcheckApiException` with status 422:

- `reason: 'mrz_not_found'`: no MRZ in the image;
- `reason: 'mrz_unreadable'`: one was found but never read reliably.

A worker without the OCR installed answers 503 (`reader_unavailable`), and the package tries the next one. Photograph the
whole MRZ straight on, sharp, without glare, filling the frame; a 300 dpi scan works well. A misread photo says nothing
about the document, so it is never answered as "not valid".

`card: true` adds `card_png` (base64 PNG): the data laid out like the document, clearly marked as decoded data:

![The decoded-document card for ICAO's specimen passport](images/verification-passport-card.png)

## South African driving licences

The back of a South African driving licence has a PDF417 barcode holding the licence's data and the holder's photo.
Send its raw bytes as a scanner reads them, or a photo or scan of it:

```php
// From a barcode scanner app or library (zxing, ML Kit, Dynamsoft…): the bytes, base64 (standard or URL-safe)
$licence = Mailcheck::drivingLicence(barcode: $base64);

// A photo or scan of the back of the card: best effort, a few seconds
$licence = Mailcheck::drivingLicence(image: $request->file('licence')->getRealPath(), card: true);
```

**Use the bytes where you can.** A scanner reads the dense barcode far more reliably than a photo can be read
afterwards, and it must hand over the barcode's **bytes**, not its text: a text rendering corrupts them, and the answer
then says `wrong_length`.

The answer for a synthetic card:

```json
{
  "type": "za_card",
  "valid": true,
  "reason": null,
  "source": "barcode",
  "checks": [],
  "trustworthy": true,
  "expired": false,
  "data": {
    "kind": "card",
    "version": 2,
    "surname": "SAMPLE",
    "initials": "CDE",
    "id_number": "8012310000085",
    "id_type": "02",
    "id_country": "ZA",
    "birth_date": "1980-12-31",
    "sex": "female",
    "gender": "02",
    "licence_number": "0000000002FG",
    "licence_country": "ZA",
    "issue_number": "01",
    "valid_from": "2023-01-15",
    "valid_to": "2028-01-14",
    "vehicle_codes": [
      { "code": "A", "vehicle_restriction": "0", "first_issue": "2001-02-03" },
      { "code": "B", "vehicle_restriction": "0", "first_issue": "2002-03-04" },
      { "code": "C1", "vehicle_restriction": "1", "first_issue": "2003-04-05" },
      { "code": "EC", "vehicle_restriction": "4", "first_issue": "2004-05-06" }
    ],
    "driver_restrictions": "00",
    "prdp_categories": ["D", "G", "P"],
    "prdp_expiry": "2027-01-01"
  },
  "id_number": { "valid": true, "reason": null, "data": { "date_of_birth": "1980-12-31", "age": 45, "sex": "female", "citizenship": "citizen" } },
  "reference": "VR-1235",
  "portrait": "data:image/png;base64,iVBORw0KGgo…"
}
```

- `type`: `za_card` (the card), `za_temporary` (a paper temporary licence) or `za_learner` (a learner's licence).
- `data` for a card: surname and initials; the ID number with its type (`02`: a South African ID) and country; the
  licence number and country; the issue number (how many cards so far); date of birth and sex (`gender`: `01` male, `02`
  female); valid from and to; up to four vehicle codes, each with its first issue date and vehicle restriction code (`0`
  none); driver restrictions, one digit each (`0` none, `1` glasses or contact lenses, `2` an artificial limb); the
  professional driving permit's categories and expiry.
- A temporary licence: `licence_number`, `id_type`, `id_number`, `name`, `vehicle_codes`, `prdp_categories`,
  `prdp_expiry`, `issue_date`, `valid_to` (six months later). A learner's licence: `licence_number`, `id_type`,
  `id_number`, `name`, `birth_date`, `learner_code` (1, 2 or 3), `issue_date`, `valid_to`. Neither has a photo.
- `portrait`: the card's photo, a 200 × 250 greyscale PNG as a data URI. It is coarse (the barcode holds about 600
  bytes of it): enough to compare with the person, no more.
- `id_number`: the ID number checked with the South African rules, as `idNumber()` would.
- `expired`: `valid_to` is before today.
- `checks` lists findings. These make the read untrustworthy (`valid` and `trustworthy` false, `reason` the first):
  `licence_number_format`, `id_number_check_digit`, `id_number_birth_date` (the ID number's date isn't the licence's
  date of birth), `validity_order`. These are notes only: `validity_not_five_years`, `unknown_code`,
  `portrait_unreadable`.
- A barcode that doesn't decode is an answer too (`valid` false, `data` null), with `reason`: `not_a_licence` (another
  barcode, such as a vehicle licence disc), `wrong_length` (a partial or text-mangled read), `unknown_version`,
  `block_check_failed`, `malformed_payload`.
- From a photo or scan: no licence barcode found is a `MailcheckApiException` with status 422 and `reason:
  'barcode_not_found'`. A worker without the barcode reader answers 503 (`reader_unavailable`), and the package tries
  the next worker.

`card: true` adds `card_png`: the data laid out where the card has it, marked as decoded data so it can never pass for a
licence (the synthetic card above):

![The decoded-licence card for a synthetic licence](images/verification-licence-card.png)

## South African ID books

The green ID book (and a certified copy of it) has a barcode of the ID number. Send a photo or scan of that page, or the
barcode's text:

```php
Mailcheck::saIdDocument(image: storage_path('app/uploads/id-book.pdf'));
Mailcheck::saIdDocument(barcode: '8001015009087');
```

```json
{
  "document": "id_book",
  "valid": true,
  "reason": null,
  "source": "image",
  "barcode_format": "Code39",
  "id_number": {
    "number": "8001015009087",
    "formatted": "800101 5009 08 7",
    "data": { "date_of_birth": "1980-01-01", "age": 46, "sex": "male", "citizenship": "citizen" }
  },
  "reference": "VR-1236"
}
```

`valid` and `reason` are the ID number's check. No ID barcode in the image is a 422 with `reason: 'barcode_not_found'`.
A smart ID card's barcode is not read yet.

## Holidays and working days

```php
Mailcheck::holidays('ZA', 2026);                                   // the year's days off: public holidays and bridge days
Mailcheck::isWorkingDay('RO', '2026-12-01');                       // false: Romania's National Day
Mailcheck::addWorkingDays('ZA', '2026-12-18', 5);                  // "2026-12-28": Christmas and the weekend skipped
Mailcheck::addWorkingDays('ZA', '2026-12-18', -2);                 // "2026-12-15": back, over the Day of Reconciliation
Mailcheck::addWorkingDays('ZA', '2026-12-19', 0);                  // "2026-12-21": the day itself if it works, else the next
Mailcheck::nextWorkingDay('ZA', now());
Mailcheck::workingDaysBetween('ZA', '2026-12-18', '2027-01-15');   // 19: both days included (negative when the second is earlier)
```

Dates are `Y-m-d` strings or any `DateTimeInterface` (only its date counts).

- A working day is Monday to Friday and not a public holiday or a bridge day.
- South Africa (from 1995): the Public Holidays Act's days, Good Friday and Family Day from Easter, a holiday on a
  Sunday makes the Monday a holiday too (`observed: true`), and the one-off days the government declared, such as
  election days (`declared: true`).
- Romania (from 2005): the Labour Code's days, each from the year it began (6 and 7 January from 2024, Children's Day
  from 2017…), and Orthodox Good Friday, Easter and Pentecost. A holiday on a weekend is not moved. Names come in
  Romanian too (`local_name`).
- Bridge days (`kind: "bridge"`, `declared: true`): working days the government gave the public sector off, such as
  Romania's "zile libere" between a holiday and a weekend (set by a government decision each January, the hours made up
  later). They are days off in every answer, so `isWorkingDay()` is false on them, though banks work and BNR publishes.
  Public holidays have `kind: "public"`. Answers from before the Mail Checker's 2026-12-18 release have no `kind`.
- A year from 1995 (ZA) or 2005 (RO) to 2099. Other countries, or other years, are a 422.

`holidays()` returns:

```json
[
  { "date": "2026-01-01", "name": "New Year's Day", "local_name": "New Year's Day", "kind": "public", "observed": false, "declared": false },
  { "date": "2026-03-21", "name": "Human Rights Day", "local_name": "Human Rights Day", "kind": "public", "observed": false, "declared": false },
  { "date": "2026-04-03", "name": "Good Friday", "local_name": "Good Friday", "kind": "public", "observed": false, "declared": false }
]
```

A country's year is asked for once and kept in your cache for `MAILCHECKER_HOLIDAYS_CACHE_DAYS` (30): the other methods
work out their answers from it, without a call. A day the government declares during the year reaches you when the
cache expires; clear the key `mailchecker-tools:holidays:{country}:{year}` to have it at once. Romania's bridge days
for a year are usually decided by 15 January.

## Companies and VAT numbers

```php
$answer = Mailcheck::company('RO1590082');                  // ANAF's register: name, address, registration, VAT, inactive…
$answer = Mailcheck::company('1590082', financials: true);   // and the last three filed years of financial statements
Mailcheck::companies(['1590082', '14399840']);               // up to 100 in one call
Mailcheck::vatNumber('DE123456789');                         // VIES: valid, and name and address where the country gives them
Mailcheck::vatNumber('RO1590082', requester: 'RO14399840');  // with VIES's consultation number, proof of the check
```

`company()` returns `cui`, `valid` and `reason` (the CUI's own check: an invalid one is never asked of ANAF), `found`,
`company` and `financials`, `stale` (ANAF couldn't be reached: an answer up to 30 days old) and `fetched_at`.
`company` holds `name`, `address`, `registration_number`, `registration`, `registered_on`, `caen`, `legal_form`,
`organisation`, `ownership`, `tax_office`, `phone`, `postal_code`, `e_invoice_register` (`listed`, `since`: ANAF's RO
e-Factura register of those who opted in early), `vat` (`registered`, `periods`), `vat_on_collection`, `split_vat`,
`inactive` (`active`, `since`, `reactivated_on`, `deregistered_on`), `head_office` and `fiscal_address` (`street`,
`number`, `locality`, `county`, `county_code`, `country`, `details`, `postal_code`). Each year of `financials` has
`year`, `template` (`standard`, or `other` for insurers, banks, non-profits), `caen`, `turnover`, `total_revenue`,
`total_expenses`, `gross_profit`, `gross_loss`, `net_profit`, `net_loss`, `employees`, `fixed_assets`,
`current_assets`, `debts`, `equity` (lei; null where the form has none) and `indicators` (ANAF's own list).

`vatNumber()` returns `vat_number`, `country`, `number`, `valid`, `reason` (`format`, `country`: not a VIES member
state, `not_registered`), `name`, `address`, `consultation_number`, `checked_at`, `stale`. VIES or a member state being
down is a `MailcheckApiException` with status 503 and VIES's `reason` (`MS_UNAVAILABLE`, `MS_MAX_CONCURRENT_REQ`, …).

In tests: `Mailcheck::fake()->withCompanies(['1590082' => ['name' => 'EXEMPLU SA']])->withVatNumbers(['DE123456789' => true])`.

## Validation rules (no call)

These rules hold the Mail Checker's own rules and are tested against its cases, so a value they pass, the API passes too.
They make no call, so they work offline and cost nothing.

```php
use MailcheckerTools\Rules\Iban;
use MailcheckerTools\Rules\IdNumber;
use MailcheckerTools\Rules\Mrz;
use MailcheckerTools\Rules\SouthAfricanBankAccount;

$request->validate([
    'id_number' => ['required', new IdNumber('za_id')],             // a type…
    'cnp' => ['required', new IdNumber(country: 'RO')],              // …or a country's number for people
    'iban' => ['required', new Iban],                                // any country's
    'ro_iban' => ['required', new Iban(['RO'])],                     // only these countries'
    'branch_code' => ['required', 'digits:6'],
    'account' => ['required', new SouthAfricanBankAccount('branch_code')],                       // the field holding the branch code
    'account_universal' => ['required', new SouthAfricanBankAccount('branch_code', universalOnly: true)],
    'mrz' => ['required', new Mrz],                                  // check digits pass
    'mrz_ro' => ['required', new Mrz(matchingCnp: true)],            // and a Romanian CNP in it matches
]);
```

| Rule | Fails with |
|---|---|
| `IdNumber` | "The :attribute must be a valid South African ID number." (the type's name) |
| `Iban` | "The :attribute must be a valid IBAN." / "… must be an IBAN of RO." |
| `SouthAfricanBankAccount` | "The branch code must be 6 digits." / "The :attribute must be a valid South African account number." / "Use your bank's universal branch code." |
| `Mrz` | "The :attribute must be a passport's or ID card's machine-readable zone with valid check digits." / "The CNP in the :attribute does not match the document." |

An unknown type or country in `IdNumber` throws an `InvalidArgumentException` (a mistake in your code, not the user's).

## Errors

Every call can throw a `MailcheckerTools\Client\MailcheckApiException`:

| `status` | `reason` | When |
|---|---|---|
| 422 | null | the request itself: no number, an unknown type or country, a file that is not an image or PDF, over 10 MB (`errors` holds the fields) |
| 422 | `barcode_not_found`, `mrz_not_found`, `mrz_unreadable` | a photo or scan that could not be read |
| 403 | null | the token lacks `verify:check` |
| 503 | `reader_unavailable` | the worker that answered has no barcode reader or OCR (the package has already tried the others) |
| 0, 429, 5xx | null | the Mail Checker could not be reached or was busy (`isRetryable()` is true) |

Calls with a photo or scan wait up to 45 seconds per worker (`MailcheckClient::UPLOAD_TIMEOUT`); other calls use your
usual timeout.

## Testing

`Mailcheck::fake()` answers every call here without the network:

- `idNumber()`, `iban()`, `bankAccount()`, `mrz()` with text, and `saIdDocument()` with a barcode's text are worked out
  with the same rules as the validation rules;
- `drivingLicence()` answers the synthetic card above (`FakeMailcheckClient::licenceAnswer()`), `mrz()` and
  `saIdDocument()` with a photo throw a 422, unless you give your own answers;
- `holidays()` answers what you set (weekends only otherwise).

```php
$fake = Mailcheck::fake()
    ->withHolidays('ZA', 2026, ['2026-12-16', '2026-12-25', '2026-12-26'])
    ->withDocuments([
        'licence' => ['type' => 'za_card', 'valid' => true, /* … */],
        'mrz' => new MailcheckApiException('No machine-readable zone was found.', 422, reason: 'mrz_unreadable'),
    ]);

// … code under test …

$fake->assertVerified('id_number');                       // kinds: id_number, bank_account, licence, mrz, za_id_document, calendar
$fake->assertVerified('id_number', '8001015009087');      // with this input (number, IBAN, MRZ text, file path…)
$fake->assertVerified('licence', times: 2);
$fake->assertNothingVerified();                 // nothing but holiday lookups
```

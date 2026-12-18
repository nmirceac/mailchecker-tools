<?php

namespace MailcheckerTools\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use MailcheckerTools\Rules\Iban;
use MailcheckerTools\Rules\IdNumber;
use MailcheckerTools\Rules\Mrz;
use MailcheckerTools\Rules\SouthAfricanBankAccount;
use MailcheckerTools\Tests\TestCase;
use MailcheckerTools\Verification\Iban as IbanCheck;
use MailcheckerTools\Verification\IdNumberTypes;
use MailcheckerTools\Verification\Mrz as MrzParser;
use MailcheckerTools\Verification\SouthAfricanAccount;

/**
 * The local rules against the Mail Checker's own cases (tests/Fixtures/Verification, copies of the app's: keep them
 * identical), so the rules and the API agree without a call.
 */
class VerificationRulesTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/Verification/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_id_numbers(): void
    {
        $fixture = self::fixture('id-numbers');
        Carbon::setTestNow($fixture['today'].' 10:00:00');
        foreach ($fixture['cases'] as $case) {
            $result = IdNumberTypes::find($case['type'])?->check($case['number']);
            $this->assertNotNull($result);
            $this->assertSame($case['valid'], $result->valid, "{$case['type']} {$case['number']}");
            $this->assertSame($case['reason'] ?? null, $result->reason, "{$case['type']} {$case['number']}");
            foreach ($case['data'] ?? [] as $key => $value) {
                $this->assertSame($value, $result->data[$key] ?? null, "{$case['number']} {$key}");
            }
            $this->assertSame($case['valid'], Validator::make(['n' => $case['number']], ['n' => new IdNumber($case['type'])])->passes());
        }
        $this->assertTrue(Validator::make(['cnp' => '1630615123457'], ['cnp' => new IdNumber(country: 'RO')])->passes());
        $this->assertFalse(Validator::make(['cnp' => '1630615123458'], ['cnp' => new IdNumber(country: 'RO')])->passes());
    }

    public function test_bank_accounts(): void
    {
        foreach (self::fixture('bank-accounts')['cases'] as $case) {
            if (isset($case['iban'])) {
                $check = IbanCheck::check($case['iban']);
                $this->assertSame($case['valid'], Validator::make(['iban' => $case['iban']], ['iban' => new Iban])->passes(), $case['iban']);
            } else {
                $check = SouthAfricanAccount::check($case['branch_code'], $case['account']);
                $this->assertSame($case['valid'], Validator::make($case, ['account' => new SouthAfricanBankAccount('branch_code')])->passes());
            }
            $this->assertSame($case['valid'], $check['valid'], json_encode($case) ?: '');
            $this->assertSame($case['reason'] ?? null, $check['reason'], json_encode($case) ?: '');
            foreach ($case['data'] ?? [] as $key => $value) {
                if ($key !== 'bank' || ! isset($case['iban'])) {   // Romanian bank names come from the API only
                    $this->assertSame($value, $check['data'][$key] ?? null, $key);
                }
            }
        }
        $this->assertFalse(Validator::make(['iban' => 'GB29NWBK60161331926819'], ['iban' => new Iban(['RO'])])->passes());
        $this->assertFalse(Validator::make(['branch_code' => '123456', 'account' => '1234567'], ['account' => new SouthAfricanBankAccount(universalOnly: true)])->passes());
        $this->assertGreaterThanOrEqual(89, count(IbanCheck::countries()));
    }

    public function test_mrz(): void
    {
        $fixture = self::fixture('mrz');
        Carbon::setTestNow($fixture['today'].' 10:00:00');
        foreach ($fixture['cases'] as $case) {
            $lines = MrzParser::find($case['mrz']);
            $this->assertSame($case['format'] === null, $lines === null, $case['name']);
            $this->assertSame($case['valid'], Validator::make(['mrz' => $case['mrz']], ['mrz' => new Mrz])->passes(), $case['name']);
            if ($lines === null) {
                continue;
            }
            $parsed = MrzParser::parse($lines);
            $this->assertSame($case['valid'], $parsed['valid'], $case['name']);
            foreach ($case['data'] ?? [] as $key => $value) {
                $this->assertSame($value, $parsed['data'][$key] ?? null, "{$case['name']}: {$key}");
            }
            foreach ($case['cnp'] ?? [] as $key => $value) {
                $this->assertSame($value, $parsed['data']['cnp'][$key] ?? null, "{$case['name']}: cnp.{$key}");
            }
        }
        $mismatch = "IDROUIONESCU<<MARIA<ELENA<<<<<<<<<<<\nAB123456<4ROU9503157M290315024000190";
        $this->assertTrue(Validator::make(['mrz' => $mismatch], ['mrz' => new Mrz])->passes());
        $this->assertFalse(Validator::make(['mrz' => $mismatch], ['mrz' => new Mrz(matchingCnp: true)])->passes());
    }
}

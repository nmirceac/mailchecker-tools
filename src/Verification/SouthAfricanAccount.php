<?php

namespace MailcheckerTools\Verification;

/**
 * A South African bank account checked without a call, as the Mail Checker does: a 6-digit branch code and a 6 to
 * 11-digit account number; the bank from its universal branch code. The banks' own check-digit rules
 * (BankservAfrica's CDV) are not public, so the account number's check digit is not checked.
 */
final class SouthAfricanAccount
{
    /** @var array<int|string, string> universal branch code => bank */
    public const UNIVERSAL_BRANCH_CODES = [
        '632005' => 'ABSA', '250655' => 'FNB', '051001' => 'Standard Bank', '198765' => 'Nedbank', '470010' => 'Capitec',
        '580105' => 'Investec', '430000' => 'African Bank', '678910' => 'TymeBank', '679000' => 'Discovery Bank',
        '462005' => 'Bidvest Bank', '888000' => 'Bank Zero',
    ];

    /** @return array{valid: bool, reason: string|null, data: array<string, mixed>} */
    public static function check(string $branchCode, string $account): array
    {
        $branchCode = (string) preg_replace('/[\s\-]+/', '', $branchCode);
        $account = (string) preg_replace('/[\s\-]+/', '', $account);
        $reason = match (true) {
            preg_match('/^\d{6}$/', $branchCode) !== 1 => 'bad_branch_code',
            preg_match('/^\d+$/', $account) !== 1 => 'not_digits',
            strlen($account) < 6 || strlen($account) > 11 => 'length',
            default => null,
        };
        $data = ['branch_code' => $branchCode, 'account' => $account];
        if ($reason !== null) {
            return ['valid' => false, 'reason' => $reason, 'data' => $data];
        }
        $bank = self::UNIVERSAL_BRANCH_CODES[$branchCode] ?? null;

        return ['valid' => true, 'reason' => null, 'data' => $data + ['bank' => $bank, 'universal_branch_code' => $bank !== null, 'cdv_checked' => false]];
    }
}

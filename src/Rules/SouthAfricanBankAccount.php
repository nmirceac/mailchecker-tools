<?php

namespace MailcheckerTools\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use MailcheckerTools\Verification\SouthAfricanAccount;

/**
 * A South African account number, with its branch code from another field, checked here without a call (a 6-digit
 * branch code, a 6 to 11-digit account number; the banks' own check digits are not public):
 *
 *     'account' => ['required', new SouthAfricanBankAccount('branch_code')],
 *     'account' => ['required', new SouthAfricanBankAccount('branch_code', universalOnly: true)],  // a bank's universal code
 */
class SouthAfricanBankAccount implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private string $branchCodeField = 'branch_code', private bool $universalOnly = false) {}

    /** @param  array<string, mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $check = SouthAfricanAccount::check((string) data_get($this->data, $this->branchCodeField, ''), is_string($value) ? $value : '');
        if (! $check['valid']) {
            $fail($check['reason'] === 'bad_branch_code' ? 'The branch code must be 6 digits.' : 'The :attribute must be a valid South African account number.');
        } elseif ($this->universalOnly && ! $check['data']['universal_branch_code']) {
            $fail('Use your bank\'s universal branch code.');
        }
    }
}

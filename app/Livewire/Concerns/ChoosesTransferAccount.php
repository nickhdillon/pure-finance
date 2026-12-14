<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\Account;
use App\Enums\AccountType;
use App\Enums\TransactionType;
use Illuminate\Validation\Rule;
use Illuminate\Support\Collection;

/**
 * The "Transfer To" / "Pay To" account for forms whose type can send money to another of the
 * user's accounts. Debt payments may only go to a credit card or loan.
 *
 * Expects the component to have $accounts (with id, name and type), $account_id, $type and
 * $transfer_to.
 */
trait ChoosesTransferAccount
{
    protected function transferToRules(): array
    {
        return [
            'nullable',
            'int',
            'different:account_id',
            Rule::exists('accounts', 'id')
                ->where('user_id', auth()->id())
                ->when(
                    $this->type === TransactionType::DEBT_PAYMENT,
                    fn ($rule) => $rule->whereIn('type', self::debtAccountTypes()),
                ),
            Rule::requiredIf(fn (): bool => (bool) $this->type?->movesToAccount()),
        ];
    }

    protected function transferToMessages(): array
    {
        $paying = $this->type === TransactionType::DEBT_PAYMENT;

        return [
            'transfer_to.required' => $paying
                ? 'Choose the credit card or loan you are paying.'
                : 'Choose the account to transfer to.',
            'transfer_to.exists' => $paying
                ? 'Choose one of your credit cards or loans.'
                : 'The selected account is invalid.',
        ];
    }

    /**
     * Accounts that can receive this transfer or payment.
     */
    public function transferAccounts(): Collection
    {
        // ?? because a form's $account_id may be a typed property that isn't set yet.
        $from = $this->account_id ?? null;

        return $this->accounts
            ->reject(fn (Account $account): bool => $account->id === $from)
            ->when(
                $this->type === TransactionType::DEBT_PAYMENT,
                fn (Collection $accounts): Collection => $accounts->filter(
                    fn (Account $account): bool => $account->type->isDebt()
                ),
            )
            ->values();
    }

    /**
     * Only transfers and debt payments go to another account, and debt payments only to debts.
     * Returns whether a chosen account was cleared.
     */
    protected function clearInvalidTransferTo(): bool
    {
        $keep = match (true) {
            ! $this->type?->movesToAccount() => false,
            $this->type === TransactionType::DEBT_PAYMENT => $this->isDebtAccount($this->transfer_to),
            default => true,
        };

        if ($keep || ! $this->transfer_to) {
            return false;
        }

        $this->transfer_to = null;

        return true;
    }

    protected function isDebtAccount(?int $account_id): bool
    {
        return (bool) $this->accounts->firstWhere('id', $account_id)?->type->isDebt();
    }

    /**
     * @return list<string>
     */
    private static function debtAccountTypes(): array
    {
        return collect(AccountType::cases())
            ->filter(fn (AccountType $type): bool => $type->isDebt())
            ->map(fn (AccountType $type): string => $type->value)
            ->values()
            ->all();
    }
}

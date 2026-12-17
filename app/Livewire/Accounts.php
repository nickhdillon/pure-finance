<?php

declare(strict_types=1);

namespace App\Livewire;

use Livewire\Component;
use App\Models\Account;
use App\Enums\AccountType;
use Livewire\Attributes\On;
use App\Enums\TransactionType;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Database\Eloquent\Builder;

#[On('account-saved'), On('status-changed')]
class Accounts extends Component
{
    public function render(): View
    {
        $today = now('America/Chicago')->toDateString();

        $accounts = auth()
            ->user()
            ->accounts()
            ->withCount('transactions')
            ->withSum([
                // All transactions (available balance)
                'transactions as all_deposits' => function (Builder $query) use ($today): void {
                    $query->whereIn('type', TransactionType::inflows())
                        ->whereDate('date', '<=', $today);
                },
                'transactions as all_debits' => function (Builder $query) use ($today): void {
                    $query->whereIn('type', TransactionType::outflows())
                        ->whereDate('date', '<=', $today);
                },

                // Cleared only
                'transactions as cleared_deposits' => function (Builder $query) use ($today): void {
                    $query->whereIn('type', TransactionType::inflows())
                        ->where('status', true)
                        ->whereDate('date', '<=', $today);
                },
                'transactions as cleared_debits' => function (Builder $query) use ($today): void {
                    $query->whereIn('type', TransactionType::outflows())
                        ->where('status', true)
                        ->whereDate('date', '<=', $today);
                },
            ], 'amount')
            ->orderBy('name')
            ->get()
            ->map(function (Account $account): Account {
                $account->available_balance = $account->balanceFrom(
                    (float) ($account->all_deposits ?? 0),
                    (float) ($account->all_debits ?? 0),
                );

                $account->cleared_balance = $account->balanceFrom(
                    (float) ($account->cleared_deposits ?? 0),
                    (float) ($account->cleared_debits ?? 0),
                );

                return $account;
            });

        $group_definitions = [
            'banking' => [AccountType::CHECKING, AccountType::SAVINGS],
            'debt' => [AccountType::CREDIT_CARD, AccountType::LOAN, AccountType::MORTGAGE],
            'investment' => [AccountType::INVESTMENT],
        ];

        $grouped_accounts = collect($group_definitions)
            ->mapWithKeys(fn(array $types, string $group_name): array => [
                $group_name => $accounts->whereIn('type', $types),
            ])
            ->filter(fn(Collection $group_accounts): bool => $group_accounts->isNotEmpty())
            ->mapWithKeys(fn(Collection $group_accounts, string $group_name): array => [
                $group_name => [
                    'accounts' => $group_accounts,
                    'available_total' => $group_accounts->sum('available_balance'),
                    'cleared_total' => $group_accounts->sum('cleared_balance'),
                ],
            ]);

        return view('livewire.accounts', [
            'grouped_accounts' => $grouped_accounts,
            'net_worth' => $accounts->sum(
                fn (Account $account): float => $account->netWorthFrom($account->available_balance)
            ),
        ]);
    }
}

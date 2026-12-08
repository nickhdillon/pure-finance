<?php

declare(strict_types=1);

namespace App\Livewire;

use Livewire\Component;
use App\Models\Account;
use Livewire\WithPagination;
use App\Enums\TransactionType;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class AccountOverview extends Component
{
    use WithPagination;

    public Account $account;

    public float $cleared_balance;

    public function render(): View
    {
        $today = now('America/Chicago')->toDateString();

        $this->account
            ->loadSum(['transactions as cleared_deposits' => function (Builder $query) use ($today): void {
                $query->whereIn('type', TransactionType::inflows())
                    ->where('status', true)
                    ->whereDate('date', '<=', $today);
            }], 'amount')
            ->loadSum(['transactions as cleared_debits' => function (Builder $query) use ($today): void {
                $query->whereIn('type', TransactionType::outflows())
                    ->where('status', true)
                    ->whereDate('date', '<=', $today);
            }], 'amount');

        $this->account->cleared_balance = $this->account->balanceFrom(
            (float) ($this->account->cleared_deposits ?? 0),
            (float) ($this->account->cleared_debits ?? 0),
        );

        return view('livewire.account-overview');
    }
}

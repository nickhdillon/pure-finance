<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Account;
use App\Models\Transaction;
use App\Enums\TransactionType;

class CreateTransfer
{
    public function handle(Account $transfer_to_account, Transaction $transaction): void
    {
        $attributes = [
            'account_id' => $transfer_to_account->id,
            'category_id' => $transaction->category_id,
            'type' => TransactionType::CREDIT,
            'transfer_to' => $transfer_to_account->id,
            'amount' => $transaction->amountToTransferAccount(),
            'payee' => Account::find($transaction->account_id)->name,
            'date' => $transaction->date,
            'notes' => $transaction->notes ?? null,
            'attachments' => $transaction->attachments ?? null,
            'status' => $transaction->status,
            'is_recurring' => $transaction->is_recurring ?? false,
            'frequency' => $transaction->frequency ?? null,
            'recurring_end' => $transaction->recurring_end ?? null,
            'parent_id' => $transaction->id,
        ];

        $credit = Transaction::query()
            ->where('parent_id', $transaction->id)
            ->whereColumn('account_id', 'transfer_to')
            ->first();

        $credit ? $credit->update($attributes) : Transaction::create($attributes);
    }
}

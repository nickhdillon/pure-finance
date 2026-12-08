<?php

declare(strict_types=1);

use App\Models\Account;
use App\Enums\AccountType;
use Illuminate\Database\Migrations\Migration;

/**
 * Credit card and loan balances used to move the same way as bank accounts, so purchases
 * lowered the amount owed. Recalculate them now that debits add to what is owed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Account::query()
            ->whereIn('type', [AccountType::CREDIT_CARD, AccountType::LOAN])
            ->each(fn (Account $account) => $account->recalculateBalance());
    }

    public function down(): void
    {
        // Balances are derived from transactions; nothing to undo.
    }
};

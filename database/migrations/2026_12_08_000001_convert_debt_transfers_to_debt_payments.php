<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\TransactionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * Transfers into a credit card or loan are debt payments. Both are outflows, so balances
 * don't change; only the type does. The matching credit on the debt account stays a credit.
 */
return new class extends Migration
{
    private const DEBT_ACCOUNT_TYPES = [AccountType::CREDIT_CARD->value, AccountType::LOAN->value];

    public function up(): void
    {
        $this->debtTransfers(TransactionType::TRANSFER)
            ->update(['type' => TransactionType::DEBT_PAYMENT->value]);
    }

    public function down(): void
    {
        $this->debtTransfers(TransactionType::DEBT_PAYMENT)
            ->update(['type' => TransactionType::TRANSFER->value]);
    }

    private function debtTransfers(TransactionType $type): \Illuminate\Database\Query\Builder
    {
        return DB::table('transactions')
            ->where('type', $type->value)
            ->whereIn('transfer_to', DB::table('accounts')
                ->select('id')
                ->whereIn('type', self::DEBT_ACCOUNT_TYPES));
    }
};

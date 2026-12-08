<?php

declare(strict_types=1);

namespace App\Enums;

enum TransactionType: string
{
    case CREDIT = 'credit';
    case DEBIT = 'debit';
    case DEBT_PAYMENT = 'debt_payment';
    case DEPOSIT = 'deposit';
    case TRANSFER = 'transfer';
    case WITHDRAWAL = 'withdrawal';

    public function label(): string
    {
        return match ($this) {
            self::CREDIT => 'Credit',
            self::DEBIT => 'Debit',
            self::DEBT_PAYMENT => 'Debt Payment',
            self::DEPOSIT => 'Deposit',
            self::TRANSFER => 'Transfer',
            self::WITHDRAWAL => 'Withdrawal',
        };
    }

    /**
     * Types that add money to the account they are recorded on.
     *
     * @return list<self>
     */
    public static function inflows(): array
    {
        return [self::CREDIT, self::DEPOSIT];
    }

    /**
     * Types that take money out of the account they are recorded on.
     *
     * @return list<self>
     */
    public static function outflows(): array
    {
        return [self::DEBIT, self::DEBT_PAYMENT, self::TRANSFER, self::WITHDRAWAL];
    }

    public function isOutflow(): bool
    {
        return in_array($this, self::outflows(), true);
    }

    /**
     * Types that send the money to another of the user's accounts, which gets a matching credit.
     */
    public function movesToAccount(): bool
    {
        return in_array($this, [self::DEBT_PAYMENT, self::TRANSFER], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

enum AccountType: string
{
    case CHECKING = 'checking';
    case CREDIT_CARD = 'credit_card';
    case INVESTMENT = 'investment';
    case LOAN = 'loan';
    case MORTGAGE = 'mortgage';
    case SAVINGS = 'savings';

    /**
     * Debt accounts track what is owed, so their balance moves the opposite way:
     * purchases (debits) increase it and payments (credits) pay it down.
     */
    public function isDebt(): bool
    {
        return in_array($this, [self::CREDIT_CARD, self::LOAN, self::MORTGAGE], true);
    }

    /**
     * Debt accounts show what is still owed, not what can be spent.
     */
    public function balanceLabel(): string
    {
        return $this->isDebt() ? 'Remaining' : 'Available';
    }

    public function label(): string
    {
        return match ($this) {
            self::CHECKING => 'Checking',
            self::CREDIT_CARD => 'Credit Card',
            self::INVESTMENT => 'Investment',
            self::LOAN => 'Loan',
            self::MORTGAGE => 'Mortgage',
            self::SAVINGS => 'Savings',
        };
    }
}

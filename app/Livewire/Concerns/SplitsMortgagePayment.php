<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\AccountType;
use App\Enums\TransactionType;
use App\Models\Bill;
use App\Models\Transaction;

/**
 * Splits a debt payment to a mortgage account into principal, interest and, when the lender
 * collects taxes and insurance, escrow. The amount is the payment as entered, and the principal
 * is whatever is left of it after interest and escrow, as lenders apply it: so extra paid goes
 * to the principal.
 *
 * Expects the component to have $accounts (with id and type), $type, $transfer_to and $amount.
 */
trait SplitsMortgagePayment
{
    public ?float $principal = null;

    public ?float $interest = null;

    public ?float $escrow = null;

    protected static function breakdownProperties(): array
    {
        return ['principal', 'interest', 'escrow'];
    }

    public function isMortgagePayment(): bool
    {
        return $this->type === TransactionType::DEBT_PAYMENT
            && $this->accounts->firstWhere('id', $this->transfer_to)?->type === AccountType::MORTGAGE;
    }

    protected function breakdownRules(): array
    {
        $mortgage = $this->isMortgagePayment();

        $part = fn(string $presence): array => $mortgage
            ? [$presence, 'numeric', 'decimal:0,2', 'min:0']
            : ['exclude'];

        return [
            'principal' => $part('required'),
            'interest' => $part('required'),
            'escrow' => $part('nullable'),
        ];
    }

    protected function breakdownMessages(): array
    {
        return [
            'principal.required' => 'Enter the amount so the principal can be worked out.',
            'principal.min' => 'Interest and escrow add up to more than the amount.',
        ];
    }

    protected function fillBreakdown(Bill|Transaction $payment): void
    {
        $this->principal = $payment->principal;
        $this->interest = $payment->interest;
        $this->escrow = $payment->escrow;
    }

    protected function syncPrincipalWithAmount(): void
    {
        if (! $this->isMortgagePayment()) return;

        if (! isset($this->amount)) {
            $this->principal = null;

            return;
        }

        $this->principal = round($this->amount - (float) $this->interest - (float) $this->escrow, 2);
    }

    protected function breakdown(): array
    {
        $mortgage = $this->isMortgagePayment();

        return [
            'principal' => $mortgage ? $this->principal : null,
            'interest' => $mortgage ? $this->interest : null,
            'escrow' => $mortgage ? $this->escrow : null,
        ];
    }

    protected function withBreakdown(array $validated_data): array
    {
        return [...$validated_data, ...$this->breakdown()];
    }
}

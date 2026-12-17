<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Account;
use Carbon\CarbonInterval;
use App\Models\Transaction;
use App\Enums\RecurringFrequency;
use function Illuminate\Support\defer;

class CreateRecurringTransactions
{
	public function __construct(private CreateTransfer $transfer) {}

	public function handle(Transaction $transaction): void
	{
		if ($transaction->is_recurring) {
			defer(function () use ($transaction): void {
				$this->createRecurringTransactions($transaction);
			});
		}
	}

	private function createRecurringTransactions(Transaction $transaction): void
	{
		$start_date = $transaction->date;

		$start_date->add($this->frequencyToInterval($transaction->frequency));

		// Transfers and debt payments repeat into the same account, with a matching credit there each time.
		$transfer_to = $transaction->transfer_to ? Account::find($transaction->transfer_to) : null;

		while (
			$start_date->lte($transaction->recurring_end ?? now()->timezone('America/Chicago')->addYear())
		) {
			$occurrence = Transaction::create([
				'account_id' => $transaction->account->id,
				'transfer_to' => $transfer_to?->id,
				'payee' => $transaction->payee,
				'type' => $transaction->type,
				'amount' => $transaction->amount,
				'principal' => $transaction->principal,
				'interest' => $transaction->interest,
				'escrow' => $transaction->escrow,
				'category_id' => $transaction->category_id,
				'date' => $start_date->copy(),
				'tags' => $transaction->tags,
				'notes' => $transaction->notes,
				'status' => 0,
				'is_recurring' => false,
				'parent_id' => $transaction->id,
			]);

			if ($transfer_to) {
				$this->transfer->handle($transfer_to, $occurrence);
			}

			$start_date->add($this->frequencyToInterval($transaction->frequency));
		}
	}

	private function frequencyToInterval(RecurringFrequency $frequency): CarbonInterval
	{
		return match ($frequency->value) {
			'weekly' => CarbonInterval::week(),
			'bi_weekly' => CarbonInterval::weeks(2),
			'month' => CarbonInterval::month(),
			'quarter' => CarbonInterval::months(3),
			'semi_annual' => CarbonInterval::months(6),
			'year' => CarbonInterval::year()
		};
	}
}

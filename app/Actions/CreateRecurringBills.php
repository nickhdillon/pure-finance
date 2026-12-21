<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\RecurringFrequency;
use App\Models\Bill;
use Carbon\Carbon;
use Carbon\CarbonInterval;

use function Illuminate\Support\defer;

class CreateRecurringBills
{
    /**
     * Generate the rest of the year's bills after $bill, in the same series as $bill.
     */
    public function handle(Bill $bill): void
    {
        if (!self::recurs($bill)) {
            return;
        }

        defer(function () use ($bill): void {
            $this->generate($bill);
        });
    }

    public static function recurs(Bill $bill): bool
    {
        return $bill->frequency !== null && $bill->frequency !== RecurringFrequency::ONE_TIME;
    }

    /**
     * Create the bills after $bill, in the same series, up to $through (the end of the current
     * year by default). Runs right away: the year rollover needs the bills before it redirects.
     */
    public function generate(Bill $bill, ?Carbon $through = null): void
    {
        if (!self::recurs($bill)) {
            return;
        }

        $end = ($through ?? now('America/Chicago')->endOfYear())->toDateString();

        $date = $this->nextDateAfter($bill, $bill->date);

        while ($date->toDateString() <= $end) {
            Bill::create([
                ...self::seriesAttributes($bill),
                'parent_id' => $bill->seriesRootId(),
                'date' => $date,
            ]);

            $date = $this->nextDateAfter($bill, $date);
        }
    }

    /**
     * What every bill in $bill's series shares. Paid status, attachments and sent alerts belong
     * to each bill, so they start fresh.
     */
    public static function seriesAttributes(Bill $bill): array
    {
        return [
            'account_id' => $bill->account_id,
            'transfer_to' => $bill->transfer_to,
            'user_id' => $bill->user_id,
            'rolled_over_from' => $bill->rolled_over_from,
            'name' => $bill->name,
            'type' => $bill->type,
            'category_id' => $bill->category_id,
            'amount' => $bill->amount,
            'principal' => $bill->principal,
            'interest' => $bill->interest,
            'escrow' => $bill->escrow,
            'frequency' => $bill->frequency,
            'notes' => $bill->notes,
            'first_alert' => $bill->first_alert,
            'first_alert_time' => $bill->first_alert_time,
            'second_alert' => $bill->second_alert,
            'second_alert_time' => $bill->second_alert_time,
        ];
    }

    /**
     * The occurrence of $bill's series that follows $date. A monthly-or-longer bill on the last
     * day of a month stays on the last day of the month.
     */
    public function nextDateAfter(Bill $bill, Carbon $date): Carbon
    {
        $frequency = $bill->frequency;

        $recurs_at_end_of_month = in_array($frequency, [
            RecurringFrequency::MONTHLY,
            RecurringFrequency::QUARTERLY,
            RecurringFrequency::SEMI_ANNUALLY,
            RecurringFrequency::YEARLY,
        ], strict: true)
            && $bill->date->isLastOfMonth();

        if ($recurs_at_end_of_month) {
            $months = match ($frequency) {
                RecurringFrequency::MONTHLY => 1,
                RecurringFrequency::QUARTERLY => 3,
                RecurringFrequency::SEMI_ANNUALLY => 6,
                RecurringFrequency::YEARLY => 12,
                default => 0,
            };

            return $date->copy()->addMonthsNoOverflow($months)->endOfMonth();
        }

        return $date->copy()->add($this->frequencyToInterval($frequency));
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

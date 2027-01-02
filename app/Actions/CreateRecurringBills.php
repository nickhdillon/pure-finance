<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\BillFrequency;
use App\Models\Bill;
use Carbon\Carbon;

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
        return $bill->frequency !== null && $bill->frequency !== BillFrequency::ONE_TIME;
    }

    /**
     * Create the bills after $bill, in the same series, up to $through (the end of the current
     * year by default). Runs right away: the year rollover needs the bills before it redirects.
     *
     * $day is the day of the month the series falls on, when $bill's own date can't tell.
     */
    public function generate(Bill $bill, ?Carbon $through = null, ?int $day = null): void
    {
        if (!self::recurs($bill)) {
            return;
        }

        $end = ($through ?? now('America/Chicago')->endOfYear())->toDateString();

        $date = $this->nextDateAfter($bill, $bill->date, $day);

        while ($date->toDateString() <= $end) {
            Bill::create([
                ...self::seriesAttributes($bill),
                'parent_id' => $bill->seriesRootId(),
                'date' => $date,
            ]);

            $date = $this->nextDateAfter($bill, $date, $day);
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
     * The occurrence of $bill's series that follows $date. A monthly-or-longer bill keeps its day
     * of the month, or the last day of months too short to have it: one on the 30th falls on
     * February 28th and is back on the 30th after. One on the last day of a month stays on the
     * last day.
     */
    public function nextDateAfter(Bill $bill, Carbon $date, ?int $day = null): Carbon
    {
        $months = match ($bill->frequency) {
            BillFrequency::MONTHLY => 1,
            BillFrequency::QUARTERLY => 3,
            BillFrequency::SEMI_ANNUALLY => 6,
            BillFrequency::YEARLY => 12,
            default => null,
        };

        if ($months === null) {
            return $date->copy()->addWeeks($bill->frequency === BillFrequency::BI_WEEKLY ? 2 : 1);
        }

        $day ??= self::dayOfMonth($bill->date);
        $next = $date->copy()->addMonthsNoOverflow($months);

        return $next->day(min($day, $next->daysInMonth));
    }

    /**
     * The day of the month $bill's series falls on. November 30th is either the 30th or the last
     * day of the month, so the bill before it decides: August 30th means the 30th.
     */
    public function seriesDay(Bill $bill): int
    {
        $day = self::dayOfMonth($bill->date);

        if ($day === $bill->date->day) {
            return $day;
        }

        $previous = $bill->series()->where('date', '<', $bill->date->toDateString())->orderByDesc('date')->first();
        $previous_day = $previous ? self::dayOfMonth($previous->date) : $day;

        // An earlier day means the series was moved to the end of the month since.
        return $previous_day >= $bill->date->day ? $previous_day : $day;
    }

    /**
     * $date's day of the month, where the last day of any month counts as the 31st.
     */
    private static function dayOfMonth(Carbon $date): int
    {
        return $date->isLastOfMonth() ? 31 : $date->day;
    }
}

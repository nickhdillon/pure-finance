<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Income;
use Carbon\Carbon;

class CreateRecurringIncome
{
    /**
     * Generate the income after $income, in the same series as $income, up to $through (the end
     * of the current year by default).
     *
     * Runs right away rather than deferred: a weekly series is at most 52 rows, and the income
     * list re-renders in the next request, which must already see them.
     */
    public function handle(Income $income, ?Carbon $through = null): void
    {
        if ($income->frequency === null) {
            return;
        }

        $weeks = $income->frequency->weeks();
        $end_of_year = ($through ?? now('America/Chicago')->endOfYear())->toDateString();
        $date = $income->date->copy()->addWeeks($weeks);

        while ($date->toDateString() <= $end_of_year) {
            Income::create([
                ...self::seriesAttributes($income),
                'parent_id' => $income->seriesRootId(),
                'date' => $date->copy(),
            ]);

            $date = $date->copy()->addWeeks($weeks);
        }
    }

    /**
     * What all income in $income's series shares. Received status belongs to each payment.
     */
    public static function seriesAttributes(Income $income): array
    {
        return [
            'user_id' => $income->user_id,
            'rolled_over_from' => $income->rolled_over_from,
            'account_id' => $income->account_id,
            'category_id' => $income->category_id,
            'name' => $income->name,
            'amount' => $income->amount,
            'type' => $income->type,
            'frequency' => $income->frequency,
            'notes' => $income->notes,
        ];
    }
}

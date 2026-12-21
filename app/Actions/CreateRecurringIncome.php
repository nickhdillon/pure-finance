<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Income;

class CreateRecurringIncome
{
    /**
     * Generate the rest of the year's income after $income, in the same series as $income.
     *
     * Runs right away rather than deferred: a weekly series is at most 52 rows, and the income
     * list re-renders in the next request, which must already see them.
     */
    public function handle(Income $income): void
    {
        if ($income->frequency === null) {
            return;
        }

        $weeks = $income->frequency->weeks();
        $end_of_year = now('America/Chicago')->endOfYear()->toDateString();
        $date = $income->date->copy()->addWeeks($weeks);

        while ($date->toDateString() <= $end_of_year) {
            Income::create([
                'user_id' => $income->user_id,
                'parent_id' => $income->seriesRootId(),
                'account_id' => $income->account_id,
                'category_id' => $income->category_id,
                'name' => $income->name,
                'amount' => $income->amount,
                'type' => $income->type,
                'date' => $date->copy(),
                'frequency' => $income->frequency,
                'notes' => $income->notes,
            ]);

            $date = $date->copy()->addWeeks($weeks);
        }
    }
}

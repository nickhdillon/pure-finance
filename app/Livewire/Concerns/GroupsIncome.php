<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\IncomeType;
use App\Models\Income;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Splits a month's income into its expected and unplanned groups, with totals by group and by
 * status, for the income page and the dashboard card.
 */
trait GroupsIncome
{
    /**
     * @param  Collection<int, Income>  $incomes
     */
    protected function incomeBlock(Collection $incomes, Carbon $today): array
    {
        $rows = $incomes->map(fn (Income $income): array => [
            'income' => $income,
            'status' => $income->status,
            'late' => $income->isLate(),
            'details' => collect([
                $income->date->format('D, M j'),
                $income->frequency?->label(),
                $income->account?->name,
            ])->filter()->join(' · '),
        ]);

        $amount = fn (Collection $rows): float => (float) $rows->sum(fn (array $row): float => $row['income']->amount);

        $by_status = $rows->groupBy('status');
        $unplanned = $rows->filter(fn (array $row): bool => $row['income']->type === IncomeType::UNPLANNED);

        return [
            'total' => $amount($rows),
            'received' => $amount($by_status->get('received', collect())),
            'pending' => $amount($by_status->get('pending', collect())),
            'upcoming' => $amount($by_status->get('upcoming', collect())),
            'unplanned' => $amount($unplanned),
            'counts' => [
                'total' => $rows->count(),
                'received' => $by_status->get('received', collect())->count(),
                'pending' => $by_status->get('pending', collect())->count(),
                'upcoming' => $by_status->get('upcoming', collect())->count(),
                'unplanned' => $unplanned->count(),
            ],
            'groups' => collect(IncomeType::cases())
                ->map(fn (IncomeType $type): array => [
                    'type' => $type,
                    'rows' => $type_rows = $rows->filter(fn (array $row): bool => $row['income']->type === $type)->values(),
                    'total' => $amount($type_rows),
                ])
                ->filter(fn (array $group): bool => $group['rows']->isNotEmpty())
                ->values(),
        ];
    }
}

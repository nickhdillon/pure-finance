<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Bill;
use App\Models\Income;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Recurring bills and income are only generated through Dec 31. At the start of a new year this
 * continues last year's series into the new one, each as a new series of its own, so editing
 * "all bills in the series" never reaches back into last year.
 */
class RollOverYear
{
    public function __construct(
        private CreateRecurringBills $recurring_bills,
        private CreateRecurringIncome $recurring_income,
    ) {}

    /**
     * Today, for the rollover. Locally, ROLLOVER_DATE stands in for it, so the new-year prompt
     * can be tried any time of year.
     */
    public static function today(): Carbon
    {
        $override = config('app.rollover_date');

        if ($override && app()->isLocal()) {
            return Carbon::parse($override, 'America/Chicago')->startOfDay();
        }

        return today('America/Chicago');
    }

    /**
     * Whether $user still has to be asked about this year: they haven't rolled over or skipped it,
     * and haven't put it off for this session. The layout checks this before it even loads the
     * prompt, so the rest of the year it costs nothing.
     */
    public static function isDue(User $user): bool
    {
        $year = self::today()->year;

        return ($user->rollover_year ?? 0) < $year && session('rollover_dismissed') !== $year;
    }

    public static function isSimulated(): bool
    {
        return config('app.rollover_date') && app()->isLocal();
    }

    /**
     * The last bill of each of last year's recurring series that hasn't already been continued
     * into $year, with the date it would next fall on in $year.
     *
     * @return Collection<int, array{last: Bill, date: Carbon, active: bool}> keyed by the last bill's id
     */
    public function billCandidates(User $user, int $year): Collection
    {
        $series = $this->lastOfEachSeries(
            $user->bills(),
            fn ($query) => $query->whereNotNull('frequency')->where('frequency', '!=', 'one_time'),
            $year,
        );

        return $series->map(function (Bill $last) use ($year): array {
            $day = $this->recurring_bills->seriesDay($last);

            return $this->candidate(
                $last,
                $year,
                fn (Carbon $date): Carbon => $this->recurring_bills->nextDateAfter($last, $date, $day),
            );
        });
    }

    /**
     * @return Collection<int, array{last: Income, date: Carbon, active: bool}> keyed by the last income's id
     */
    public function incomeCandidates(User $user, int $year): Collection
    {
        $series = $this->lastOfEachSeries($user->incomes(), fn ($query) => $query->whereNotNull('frequency'), $year);

        return $series->map(fn (Income $last): array => $this->candidate(
            $last,
            $year,
            fn (Carbon $date): Carbon => $date->copy()->addWeeks($last->frequency->weeks()),
        ));
    }

    /**
     * Start a new series from $last on $date, generated through the end of $date's year.
     */
    public function rollOverBill(Bill $last, Carbon $date, float $amount): Bill
    {
        $attributes = CreateRecurringBills::seriesAttributes($last);

        // Lenders apply anything beyond interest and escrow to the principal.
        if ($last->hasBreakdown() && $amount !== (float) $last->amount) {
            $attributes['principal'] = round($amount - (float) $last->interest - (float) $last->escrow, 2);
        }

        $bill = Bill::create([...$attributes, 'rolled_over_from' => $last->id, 'amount' => $amount, 'date' => $date]);

        // A bill on the 30th may start the year on February 28th, which shouldn't make it a
        // last-day-of-the-month bill. Any other date, e.g. one picked in the prompt, speaks for itself.
        $day = $this->recurring_bills->seriesDay($last);
        $keeps_day = $date->isLastOfMonth() && $day >= $date->day;

        $this->recurring_bills->generate($bill, $date->copy()->endOfYear(), $keeps_day ? $day : null);

        return $bill;
    }

    public function rollOverIncome(Income $last, Carbon $date, float $amount): Income
    {
        $income = Income::create([
            ...CreateRecurringIncome::seriesAttributes($last),
            'rolled_over_from' => $last->id,
            'amount' => $amount,
            'date' => $date,
        ]);

        $this->recurring_income->handle($income, $date->copy()->endOfYear());

        return $income;
    }

    /**
     * The latest of last year's recurring records in each series, leaving out series that already
     * reach into $year and series that have already been rolled over.
     *
     * Works out which series qualify from ids and dates alone, then loads only the one record of
     * each that's offered.
     */
    private function lastOfEachSeries(HasMany $all, \Closure $recurring, int $year): Collection
    {
        $start = Carbon::create($year, 1, 1)->toDateString();

        $query = $recurring($all->getQuery()->clone());

        // Last year's records and anything later, which tells which series already continue.
        $dates = (clone $query)
            ->where('date', '>=', Carbon::create($year - 1, 1, 1)->toDateString())
            ->orderBy('date')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'date']);

        [$last_year, $later] = $dates->partition(fn (Bill|Income $record): bool => $record->date->toDateString() < $start);

        $continued = $later->map->seriesRootId()->flip();

        // Any record of last year's series may be the one a rollover points at.
        $rolled_over = $all->getQuery()->clone()
            ->whereNotNull('rolled_over_from')
            ->distinct()
            ->pluck('rolled_over_from')
            ->flip();

        $last_ids = $last_year
            ->groupBy(fn (Bill|Income $record): int => $record->seriesRootId())
            ->reject(fn (Collection $series, int $root_id): bool => $continued->has($root_id)
                || $series->contains(fn (Bill|Income $record): bool => $rolled_over->has($record->id)))
            ->map(fn (Collection $series): int => $series->last()->id)
            ->values();

        if ($last_ids->isEmpty()) {
            return collect();
        }

        return (clone $query)
            ->whereKey($last_ids)
            ->with('account:id,name')
            ->get()
            ->sortBy(fn (Bill|Income $record): string => mb_strtolower($record->name))
            ->keyBy('id');
    }

    /**
     * A series that ran to the end of the year picks up where it left off. One that stopped
     * before December is still offered, on its usual cadence, but isn't selected by default.
     */
    private function candidate(Bill|Income $last, int $year, \Closure $next): array
    {
        $date = $next($last->date->copy());
        $active = $date->year >= $year || $last->date->month === 12;

        for ($i = 0; $date->year < $year && $i < 400; $i++) {
            $date = $next($date);
        }

        return ['last' => $last, 'date' => $date, 'active' => $active];
    }
}

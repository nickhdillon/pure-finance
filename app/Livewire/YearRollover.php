<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\RollOverYear;
use Carbon\Carbon;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The first time a user opens the app in a new year, offer to continue last year's recurring
 * bills and income into it: first whether to roll over bills and income at all, then which ones,
 * starting when, and for how much.
 *
 * Both steps render up front and Alpine moves between them, so the switches, checkboxes and
 * Next/Back never wait on the server: it only hears from the modal to roll over, skip or put off.
 */
class YearRollover extends Component
{
    #[Locked]
    public ?int $year = null;

    public bool $show = false;

    public bool $roll_bills = true;

    public bool $roll_income = true;

    /** @var array<int, array{include: bool, date: string, amount: string}> keyed by last year's last bill id */
    public array $bills = [];

    /** @var array<int, array{include: bool, date: string, amount: string}> keyed by last year's last income id */
    public array $incomes = [];

    public function mount(): void
    {
        $user = auth()->user();

        if (! RollOverYear::isDue($user)) {
            return;
        }

        $this->year = RollOverYear::today()->year;

        // Computed, so rendering both steps in this same request reuses these instead of querying again.
        $bills = $this->billCandidates;
        $incomes = $this->incomeCandidates;

        // Nothing recurring last year (e.g. a new user), so there's nothing to ask this year.
        if ($bills->isEmpty() && $incomes->isEmpty()) {
            $user->update(['rollover_year' => $this->year]);

            return;
        }

        $this->bills = $this->options($bills);
        $this->incomes = $this->options($incomes);
        $this->roll_bills = $bills->isNotEmpty();
        $this->roll_income = $incomes->isNotEmpty();
        $this->show = true;
    }

    private function options(Collection $candidates): array
    {
        return $candidates->map(fn (array $candidate): array => [
            'include' => $candidate['active'],
            'date' => $candidate['date']->toDateString(),
            'amount' => number_format((float) $candidate['last']->amount, 2, '.', ''),
        ])->all();
    }

    #[Computed]
    public function billCandidates(): Collection
    {
        return app(RollOverYear::class)->billCandidates(auth()->user(), $this->year);
    }

    #[Computed]
    public function incomeCandidates(): Collection
    {
        return app(RollOverYear::class)->incomeCandidates(auth()->user(), $this->year);
    }

    /**
     * "Remind me later": hide the prompt until the next login. It comes back, since the year still
     * isn't set up. Closing the modal with the X or Escape only hides it until the next page.
     */
    public function later(): void
    {
        session(['rollover_dismissed' => $this->year]);

        $this->show = false;
    }

    /**
     * Don't roll anything over this year, and don't ask again.
     */
    public function skip(): void
    {
        auth()->user()->update(['rollover_year' => $this->year]);

        $this->show = false;

        Flux::toast(text: "You won't be asked to roll over {$this->year} again.");
    }

    public function rollOver(RollOverYear $rollover): void
    {
        $bills = $this->roll_bills ? $this->chosen($this->billCandidates, $this->bills, 'bills') : collect();
        $incomes = $this->roll_income ? $this->chosen($this->incomeCandidates, $this->incomes, 'incomes') : collect();

        DB::transaction(function () use ($rollover, $bills, $incomes): void {
            $bills->each(fn (array $choice) => $rollover->rollOverBill($choice['last'], $choice['date'], $choice['amount']));
            $incomes->each(fn (array $choice) => $rollover->rollOverIncome($choice['last'], $choice['date'], $choice['amount']));

            auth()->user()->update(['rollover_year' => $this->year]);
        });

        $this->show = false;

        $parts = array_filter([
            $bills->isNotEmpty() ? trans_choice('{1} :count bill|[2,*] :count bills', $bills->count()) : null,
            $incomes->isNotEmpty() ? trans_choice('{1} :count income source|[2,*] :count income sources', $incomes->count()) : null,
        ]);

        Flux::toast(
            variant: 'success',
            text: $parts
                ? 'Rolled over '.implode(' and ', $parts)." into {$this->year}"
                : "Nothing rolled over into {$this->year}",
        );

        // Reload the current page so a bills or income list shows the new year's records.
        $this->js('Livewire.navigate(window.location.href)');
    }

    /**
     * The included rows that still match one of last year's series, validated, with the
     * series' last record attached. Rows that aren't candidates (anymore) are ignored.
     *
     * @return Collection<int, array{last: mixed, date: Carbon, amount: float}>
     */
    private function chosen(Collection $candidates, array $options, string $field): Collection
    {
        $chosen = collect($options)
            ->filter(fn (array $option, int|string $id): bool => (bool) ($option['include'] ?? false) && $candidates->has((int) $id));

        $rules = $chosen->keys()->flatMap(fn (int|string $id): array => [
            "{$field}.{$id}.date" => ['required', 'date', "after_or_equal:{$this->year}-01-01", "before_or_equal:{$this->year}-12-31"],
            "{$field}.{$id}.amount" => ['required', 'numeric', 'decimal:0,2', 'min:0'],
        ])->all();

        $messages = [
            "{$field}.*.date.required" => 'Choose a date.',
            "{$field}.*.date.after_or_equal" => "Pick a date in {$this->year}.",
            "{$field}.*.date.before_or_equal" => "Pick a date in {$this->year}.",
            "{$field}.*.amount.*" => 'Enter an amount.',
        ];

        // Livewire refuses to validate against no rules, which is what a section with nothing checked has.
        if ($rules) {
            $this->validate($rules, $messages);
        }

        return $chosen->map(function (array $option, int|string $id) use ($candidates, $field): array {
            $last = $candidates->get((int) $id)['last'];
            $amount = round((float) $option['amount'], 2);

            if ($field === 'bills' && $last->hasBreakdown() && $amount - (float) $last->interest - (float) $last->escrow < 0) {
                throw ValidationException::withMessages([
                    "{$field}.{$id}.amount" => 'Interest and escrow add up to more than this amount.',
                ]);
            }

            return [
                'last' => $last,
                'date' => Carbon::parse($option['date'], 'America/Chicago'),
                'amount' => $amount,
            ];
        })->values();
    }

    public function render(): View
    {
        return view('livewire.year-rollover');
    }
}

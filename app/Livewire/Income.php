<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\GroupsIncome;
use App\Models\Income as IncomeModel;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Income extends Component
{
    use GroupsIncome;

    public array $summaries = [];

    public ?IncomeModel $income = null;

    public ?int $open_income_id = null;

    public string $start_month = '';

    public function mount(): void
    {
        $this->start_month = today('America/Chicago')->format('Y-m');

        if ($this->income) {
            $this->authorize('update', $this->income);

            $this->open_income_id = $this->income->id;
            $this->start_month = $this->income->date->format('Y-m');

            // Held as an id from here on, so deleting this income can't break the page.
            $this->income = null;
        }
    }

    #[On('income-saved')]
    public function refresh(): void
    {
        unset($this->incomes);
    }

    #[Computed]
    public function incomes(): Collection
    {
        return auth()
            ->user()
            ->incomes()
            ->with(['transaction', 'account:id,name'])
            ->orderBy('date')
            ->orderBy('name')
            ->get();
    }

    public function render(): View
    {
        $today = today('America/Chicago');

        $blocks = $this->incomes
            ->groupBy(fn (IncomeModel $income): string => $income->date->format('Y-m'))
            ->map(fn (Collection $incomes): array => $this->incomeBlock($incomes, $today));

        $this->summaries = $blocks->map(fn (array $block): array => Arr::except($block, 'groups'))->all();

        return view('livewire.income', [
            'today' => $today,
            'open_income' => $this->open_income_id ? auth()->user()->incomes()->find($this->open_income_id) : null,
            'blocks' => $blocks,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\GroupsIncome;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class IncomeOverview extends Component
{
    use GroupsIncome;

    #[On('income-saved')]
    public function render(): View
    {
        $today = today('America/Chicago');

        $incomes = auth()
            ->user()
            ->incomes()
            ->with(['transaction', 'account:id,name'])
            ->whereBetween('date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
            ->orderBy('date')
            ->orderBy('name')
            ->get();

        return view('livewire.income-overview', [
            'month' => $today->format('F'),
            'block' => $incomes->isNotEmpty() ? $this->incomeBlock($incomes, $today) : null,
        ]);
    }
}

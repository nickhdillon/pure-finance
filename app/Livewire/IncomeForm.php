<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\CreateRecurringIncome;
use App\Enums\IncomeFrequency;
use App\Enums\IncomeType;
use App\Enums\TransactionType;
use App\Models\Income;
use App\Models\Transaction;
use App\Rules\NotInFuture;
use Carbon\Carbon;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class IncomeForm extends Component
{
    public bool $show_income_form = false;

    public ?Income $income = null;

    public Collection $accounts;

    public array $categories = [];

    public string $name = '';

    public string $amount = '';

    public IncomeType $type = IncomeType::EXPECTED;

    public ?int $account_id = null;

    public ?int $category_id = null;

    public string $date = '';

    public string $frequency = IncomeFrequency::BI_WEEKLY->value;

    public ?string $notes = null;

    public bool $received = false;

    public ?string $received_date = null;

    public string $scope = 'this';

    public bool $sync_url = false;

    public function updatedScope(string $value): void
    {
        if (! in_array($value, ['this', 'future', 'all'], true)) {
            $this->scope = 'this';
        }
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'decimal:0,2', 'numeric', 'gt:0'],
            'type' => ['required', Rule::enum(IncomeType::class)],
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('user_id', auth()->id())],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('user_id', auth()->id())],
            'date' => [
                'bail',
                'required',
                'date',
                // Only when adding income that already came in: expected income is usually ahead.
                ...(! $this->income && $this->received
                    ? [new NotInFuture("Income that was already received can't be dated in the future.")]
                    : []),
            ],
            'frequency' => ['nullable', Rule::enum(IncomeFrequency::class)],
            'notes' => ['nullable', 'string'],
            'received' => ['required', 'boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'account_id.required' => 'Choose the account this income is deposited to.',
            'category_id.required' => 'The category field is required.',
        ];
    }

    public function mount(): void
    {
        $this->getAccounts();
        $this->getCategories();

        $this->date = today('America/Chicago')->toDateString();

        if ($this->income) {
            $this->loadIncome($this->income->id);
        }
    }

    public function getAccounts(): void
    {
        $this->accounts = auth()
            ->user()
            ->accounts()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get();
    }

    #[On('category-saved')]
    public function getCategories(): void
    {
        $this->categories = auth()
            ->user()
            ->categories()
            ->with('children')
            ->select(['id', 'name', 'parent_id'])
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    #[On('set-category')]
    public function setCategory(): void
    {
        $this->category_id = auth()->user()->categories()->latest('id')->value('id');
    }

    #[On('load-income')]
    public function loadIncome(int $income_id): void
    {
        $this->income = auth()->user()->incomes()->with('transaction')->findOrFail($income_id);
        $this->name = $this->income->name;
        $this->amount = number_format($this->income->amount, 2, '.', '');
        $this->type = $this->income->type;
        $this->account_id = $this->income->account_id;
        $this->category_id = $this->income->category_id;
        $this->date = $this->income->date->toDateString();
        $this->frequency = $this->income->frequency->value ?? '';
        $this->notes = $this->income->notes;
        $this->received = $this->income->received || $this->income->transaction_id !== null;
        // Defaults to the expected date, or today for income that comes in early.
        $this->received_date = $this->income->received_date?->toDateString()
            ?? min($this->income->date->toDateString(), today('America/Chicago')->toDateString());
        $this->scope = 'this';

        $this->resetValidation();

        $this->setUrl($this->income);

        $this->show_income_form = true;
    }

    public function resetForm(): void
    {
        $this->reset([
            'income',
            'name',
            'amount',
            'type',
            'account_id',
            'category_id',
            'frequency',
            'notes',
            'received',
            'received_date',
            'scope',
        ]);

        $this->date = today('America/Chicago')->toDateString();

        $this->resetValidation();

        $this->setUrl(null);
    }

    protected function setUrl(?Income $income): void
    {
        if (! $this->sync_url) {
            return;
        }

        $path = parse_url(route('income', $income), PHP_URL_PATH);

        $this->js('history.replaceState(history.state, "", '.json_encode($path, JSON_UNESCAPED_SLASHES).' + location.search)');
    }

    protected function incomeData(): array
    {
        $data = $this->validate();

        $data['frequency'] = $this->type === IncomeType::EXPECTED && filled($data['frequency'])
            ? $data['frequency']
            : null;

        return $data;
    }

    #[Computed]
    public function seriesSummary(): ?array
    {
        if (! $this->income?->isInSeries()) return null;

        $dates = $this->income->series()->orderBy('date')->pluck('date');
        $future = $dates->filter(fn (Carbon $date): bool => $date->gte($this->income->date))->values();

        $describe = fn (Collection $range): string => $range->count() > 1
            ? $range->first()->format('M j').' – '.$range->last()->format('M j').' · '.$range->count().' payments'
            : $range->first()->format('M j').' only';

        return [
            'position' => $dates->count() - $future->count() + 1,
            'total' => $dates->count(),
            'this' => $this->income->date->format('M j').' only',
            'future' => $describe($future),
            'all' => $describe($dates),
        ];
    }

    public function save(CreateRecurringIncome $recurring_action): void
    {
        $data = $this->incomeData();

        // Received status only ever applies to this income, so it doesn't need the question.
        $series_changes = Arr::except($data, ['received']);

        if ($this->income?->isInSeries() && (clone $this->income)->fill($series_changes)->isDirty()) {
            Flux::modal('save-income')->show();

            return;
        }

        $this->submit($recurring_action);
    }

    public function submit(CreateRecurringIncome $recurring_action): void
    {
        $data = $this->incomeData();
        $was_editing = (bool) $this->income;

        if ($was_editing) {
            $this->updateIncome(Arr::except($data, ['received']), $recurring_action);
        } else {
            $income = auth()->user()->incomes()->create([
                ...$data,
                'received_date' => $data['received'] ? $data['date'] : null,
            ]);

            $recurring_action->handle($income);
        }

        $this->finish('Income successfully '.($was_editing ? 'updated' : 'created'));
    }

    protected function updateIncome(array $data, CreateRecurringIncome $recurring_action): void
    {
        // Income that doesn't repeat yet may start to, so treat it like "this and future".
        $scope = $this->income->isInSeries() ? $this->scope : 'future';

        $old_date = $this->income->date;
        $old_frequency = $this->income->frequency;

        $this->income->update($data);

        $schedule_changed = ! $old_date->isSameDay($this->income->date) || $old_frequency !== $this->income->frequency;

        if ($scope === 'this') return;

        $others = fn () => $this->income->series()->whereKeyNot($this->income->id);

        // Date or frequency changes rebuild the income after this one. Earlier income is left as it was.
        if ($schedule_changed) {
            $others()->where('date', '>', $old_date)->unreceived()->delete();

            $recurring_action->handle($this->income);
        }

        // The date always belongs to the individual income.
        $others()
            ->when($scope === 'future', fn ($query) => $query->where('date', '>', $old_date))
            ->update(Arr::except($data, ['date']));
    }

    public function markReceived(bool $create_transaction = true, bool $cleared = false): void
    {
        $this->validate(['received_date' => ['bail', 'required', 'date', new NotInFuture]]);

        if ($create_transaction) {
            $this->validate(Arr::only($this->rules(), ['account_id', 'category_id']));
        }

        DB::transaction(function () use ($create_transaction, $cleared): void {
            $transaction = $create_transaction
                ? Transaction::create([
                    'account_id' => $this->account_id,
                    'category_id' => $this->category_id,
                    'type' => TransactionType::DEPOSIT,
                    'amount' => $this->income->amount,
                    'payee' => $this->income->name,
                    'date' => $this->received_date,
                    'notes' => $this->income->notes,
                    'status' => $cleared,
                ])
                : null;

            $this->income->update([
                'received' => true,
                'received_date' => $this->received_date,
                'transaction_id' => $transaction?->id,
            ]);
        });

        $this->finish('Income marked as received');
    }

    public function markNotReceived(): void
    {
        $transaction = $this->income->transaction;

        $this->income->update([
            'received' => false,
            'received_date' => null,
            'transaction_id' => null,
        ]);

        $transaction?->delete();

        $this->finish('Income marked as not received');
    }

    public function markCleared(): void
    {
        $this->income->transaction?->update(['status' => true]);
        $this->income->update(['received' => true]);

        $this->finish('Deposit marked as cleared');
    }

    public function delete(): void
    {
        if ($this->scope !== 'this' && $this->income->isInSeries()) {
            $this->income->series()
                ->whereKeyNot($this->income->id)
                ->when($this->scope === 'future', fn ($query) => $query->where('date', '>', $this->income->date))
                ->unreceived()
                ->delete();
        }

        // If this income started the series, the next one takes its place so the rest stay linked.
        $next = $this->income->children()->orderBy('date')->first();

        if ($next) {
            $this->income->children()->whereKeyNot($next->id)->update(['parent_id' => $next->id]);
            $next->update(['parent_id' => null]);
        }

        $transaction = $this->income->transaction;

        $this->income->delete();

        $transaction?->delete();

        $this->finish('Income successfully deleted');
    }

    protected function finish(string $message): void
    {
        Flux::toast(variant: 'success', text: $message);

        $this->resetForm();

        $this->show_income_form = false;

        Flux::modals()->close();

        $this->dispatch('income-saved');
    }

    public function render(): View
    {
        return view('livewire.income-form');
    }
}

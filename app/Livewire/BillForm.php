<?php

declare(strict_types=1);

namespace App\Livewire;

use Closure;
use Flux\Flux;
use Carbon\Carbon;
use App\Models\Bill;
use App\Models\Account;
use Livewire\Component;
use App\Enums\BillAlert;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Computed;
use App\Enums\TransactionType;
use Illuminate\Validation\Rule;
use App\Rules\NotInFuture;
use App\Enums\BillFrequency;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Contracts\View\View;
use App\Actions\CreateTransfer;
use App\Actions\CreateRecurringBills;
use App\Livewire\Concerns\ChoosesTransferAccount;
use App\Livewire\Concerns\SplitsMortgagePayment;

class BillForm extends Component
{
    use ChoosesTransferAccount;
    use SplitsMortgagePayment;

    public bool $show_bill_form = false;

    #[Reactive]
    public string $view = 'list';

    public Collection $accounts;

    public ?Bill $bill = null;

    public array $categories = [];

    public array $colors = [];

    public array $transaction_types;

    public Collection $times;

    public int $account_id;

    public ?int $transfer_to = null;

    public string $name = '';

    public TransactionType $type = TransactionType::DEBIT;

    public int $category_id;

    public float $amount;

    public ?Carbon $date = null;

    public ?BillFrequency $frequency = null;

    public ?string $notes = null;

    public bool $paid = false;

    public ?string $paid_date = null;

    public ?array $attachments = [];

    public ?BillAlert $first_alert = null;

    public ?string $first_alert_time = null;

    public ?BillAlert $second_alert = null;

    public ?string $second_alert_time = null;

    /** Which bills in a recurring series a save or delete applies to: this, future or all. */
    public string $scope = 'this';

    public function updatedScope(string $value): void
    {
        if (!in_array($value, ['this', 'future', 'all'], true)) {
            $this->scope = 'this';
        }
    }

    protected function rules(): array
    {
        return [
            'account_id' => ['required', 'int', Rule::exists('accounts', 'id')->where('user_id', auth()->id())],
            'transfer_to' => $this->transferToRules(),
            'name' => ['required', 'string'],
            'type' => ['required', Rule::enum(TransactionType::class)],
            'category_id' => ['required', 'int', Rule::exists('categories', 'id')->where('user_id', auth()->id())],
            'amount' => ['required', 'decimal:0,2', 'numeric'],
            ...$this->breakdownRules(),
            'date' => ['required', 'date'],
            'frequency' => [
                'nullable',
                'required',
                Rule::enum(BillFrequency::class),
            ],
            'notes' => ['nullable', 'string'],
            'paid' => ['required', 'boolean'],
            'attachments' => ['nullable', 'array'],
            'first_alert' => ['nullable', 'required_with:first_alert_time'],
            'first_alert_time' => ['nullable', 'required_with:first_alert'],
            'second_alert' => ['nullable', 'required_with:second_alert_time', $this->validateSecondAlert()],
            'second_alert_time' => ['nullable', 'required_with:second_alert', $this->validateSecondAlert('time')],
        ];
    }

    protected function messages(): array
    {
        return [
            'category_id.required' => 'The category field is required.',
            ...$this->transferToMessages(),
            ...$this->breakdownMessages(),
        ];
    }

    protected function validateSecondAlert(?string $time = null): Closure
    {
        return function ($attribute, $value, $fail) use ($time) {
            if ($value && (!$this->first_alert || !$this->first_alert_time)) {
                $fail('The first alert and time must be selected if adding a second alert' . ($time ? " {$time}." : '.'));
            }
        };
    }

    public function mount(): void
    {
        $this->getAccounts()
            ->getCategories()
            ->getTransactionTypes()
            ->getTimes();

        $this->date = today('America/Chicago');

        if ($this->bill) {
            $this->fillFromBill($this->bill);
        }
    }

    #[On('load-bill')]
    public function loadBill(int $bill_id): void
    {
        $bill = Bill::findOrFail($bill_id);

        $this->authorize('update', $bill);

        $this->fillFromBill($bill);
    }

    protected function fillFromBill(Bill $bill): void
    {
        $this->setUrl($bill);

        $this->bill = $bill;
        $this->account_id = $this->bill->account_id;
        $this->transfer_to = $this->bill->transfer_to;
        $this->name = $this->bill->name;
        $this->type = $this->bill->type;
        $this->category_id = $this->bill->category_id;
        $this->amount = $this->bill->amount;
        $this->fillBreakdown($this->bill);
        $this->date = $this->bill->date;
        $this->frequency = $this->bill->frequency;
        $this->notes = $this->bill->notes;
        // A linked transaction means the bill was paid, even if older data never flipped the flag.
        $this->paid = $this->bill->paid || $this->bill->transaction()->exists();
        // Defaults to the due date, or today for a bill that is paid before it's due.
        $this->paid_date = $this->bill->paid_date?->toDateString()
            ?? min($this->bill->date->toDateString(), today('America/Chicago')->toDateString());
        $this->attachments = $this->bill->attachments;
        $this->first_alert = $this->bill->first_alert;
        $this->first_alert_time = $this->bill->first_alert_time;
        $this->second_alert = $this->bill->second_alert;
        $this->second_alert_time = $this->bill->second_alert_time;

        $this->show_bill_form = true;
    }

    public function resetForm(): void
    {
        $this->reset([
            'bill',
            'account_id',
            'transfer_to',
            'name',
            'category_id',
            'amount',
            ...self::breakdownProperties(),
            'date',
            'frequency',
            'notes',
            'paid',
            'paid_date',
            'attachments',
            'first_alert',
            'first_alert_time',
            'second_alert',
            'second_alert_time',
            'scope',
        ]);

        $this->date = today('America/Chicago');

        $this->setUrl(null);
    }

    /**
     * Keep the address bar on /bills/{id} while a bill is open, so reloading, sharing or coming
     * back to the page reopens it. The query string (e.g. ?view=calendar) is left alone, and
     * history.state is kept so Livewire's back/forward cache still works.
     */
    protected function setUrl(?Bill $bill): void
    {
        $path = parse_url(route('bills', $bill), PHP_URL_PATH);

        $this->js('history.replaceState(history.state, "", '.json_encode($path, JSON_UNESCAPED_SLASHES).' + location.search)');
    }

    public function getAccounts(): self
    {
        $this->accounts = auth()
            ->user()
            ->accounts()
            ->select(['id', 'name', 'type'])
            ->orderBy('name')
            ->get();

        return $this;
    }

    #[On('category-saved')]
    public function getCategories(): self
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

        return $this;
    }

    #[On('set-category')]
    public function setCategory(): self
    {
        $this->category_id = auth()
            ->user()
            ->categories()
            ->with(['children:id,parent_id,name'])
            ->latest('id')
            ->select(['id', 'name'])
            ->first()
            ->id;

        return $this;
    }

    public function getTransactionTypes(): self
    {
        $this->transaction_types = collect(TransactionType::cases())
            ->sortBy('value')
            ->values()
            ->all();

        return $this;
    }

    public function updatedType(): void
    {
        $this->clearInvalidTransferTo();
    }

    public function getTimes(): self
    {
        $this->times = collect(range(0, 23))->map(
            fn(int $hour): string => Carbon::createFromTime($hour, 0)->format('g A')
        );

        return $this;
    }

    #[On('file-uploaded')]
    public function pushToAttachments(array $file): void
    {
        $this->attachments[] = $file;
    }

    #[On('file-deleted')]
    public function deleteAttachment(string $file_id): void
    {
        if ($this->bill) {
            $this->bill->attachments = collect($this->bill->attachments)
                ->reject(fn(array $attachment): bool => $attachment['id'] === $file_id)
                ->values()
                ->all();

            $this->bill->save();
        }

        $this->attachments = collect($this->attachments)
            ->reject(fn (array $attachment): bool => ($attachment['id'] ?? null) === $file_id)
            ->values()
            ->all();
    }

    /**
     * Dates and counts for the header and the "which bills?" choices, or null for a one-time bill.
     */
    #[Computed]
    public function seriesSummary(): ?array
    {
        if (!$this->bill?->isInSeries()) {
            return null;
        }

        $dates = $this->bill->series()->orderBy('date')->pluck('date');
        $future = $dates->filter(fn (Carbon $date): bool => $date->gte($this->bill->date))->values();

        $describe = fn (Collection $range): string => $range->count() > 1
            ? $range->first()->format('M j') . ' – ' . $range->last()->format('M j') . ' · ' . $range->count() . ' bills'
            : $range->first()->format('M j') . ' only';

        return [
            'position' => $dates->count() - $future->count() + 1,
            'total' => $dates->count(),
            'this' => $this->bill->date->format('M j') . ' only',
            'future' => $describe($future),
            'all' => $describe($dates),
        ];
    }

    /**
     * Save straight away, unless a recurring bill changed: then ask which bills to apply it to.
     */
    public function save(CreateRecurringBills $recurring_action): void
    {
        $this->syncPrincipalWithAmount();

        $validated_data = $this->withBreakdown($this->validate());

        // Attachments and paid status only ever apply to this bill, so they don't need the question.
        $series_changes = Arr::except($validated_data, ['attachments', 'paid']);

        if ($this->bill?->isInSeries() && (clone $this->bill)->fill($series_changes)->isDirty()) {
            Flux::modal('save-bill')->show();

            return;
        }

        $this->submit($recurring_action);
    }

    public function changePaidStatus(bool $create_related_transaction = false, bool $cleared = false): void
    {
        if ($this->paid) {
            $this->bill->update(['paid' => false, 'paid_date' => null]);

            $this->bill->transaction?->delete();
        } else {
            $this->validate(['paid_date' => ['bail', 'required', 'date', new NotInFuture]]);

            $this->bill->update(['paid' => true, 'paid_date' => $this->paid_date]);

            if ($create_related_transaction) {
                $this->syncPrincipalWithAmount();

                $transfer_to = $this->type->movesToAccount() ? $this->transfer_to : null;

                $transaction = $this->bill->transaction()->updateOrCreate(
                    ['bill_id' => $this->bill->id],
                    [
                        'account_id' => $this->account_id,
                        'transfer_to' => $transfer_to,
                        'category_id' => $this->category_id,
                        'type' => $this->type,
                        'amount' => $this->amount,
                        ...$this->breakdown(),
                        'payee' => $this->name,
                        'date' => $this->paid_date,
                        'notes' => $this->notes,
                        'attachments' => $this->attachments,
                        'status' => $cleared,
                    ]
                );

                // A debt payment or transfer also credits the account it pays into; a mortgage only its principal.
                if ($transfer_to) {
                    app(CreateTransfer::class)->handle(Account::findOrFail($transfer_to), $transaction);
                }
            }
        }

        Flux::toast(
            variant: 'success',
            text: $this->paid ? 'Bill marked as unpaid' : 'Bill marked as paid',
        );

        Flux::modal('bill-form')->close();

        $this->redirectToBills();
    }

    public function markCleared(): void
    {
        $this->bill->transaction?->update(['status' => true]);
        $this->bill->update(['paid' => true]);

        Flux::toast(variant: 'success', text: 'Bill marked as cleared');

        Flux::modal('bill-form')->close();

        $this->redirectToBills();
    }

    public function submit(CreateRecurringBills $recurring_action): void
    {
        $this->syncPrincipalWithAmount();

        $validated_data = $this->withBreakdown($this->validate());

        if ($this->bill) {
            $this->updateBill($validated_data, $recurring_action);
        } else {
            $recurring_action->handle(auth()->user()->bills()->create($validated_data));
        }

        Flux::toast(
            variant: 'success',
            text: 'Bill successfully ' . ($this->bill ? 'updated' : 'created'),
        );

        Flux::modal('bill-form')->close();

        $this->redirectToBills();
    }

    protected function updateBill(array $validated_data, CreateRecurringBills $recurring_action): void
    {
        // A bill that isn't recurring yet may become recurring, so treat it like "this and future".
        $scope = $this->bill->isInSeries() ? $this->scope : 'future';

        $old_date = $this->bill->date;
        $schedule_changed = !$old_date->isSameDay($this->date) || $this->bill->frequency !== $this->frequency;

        $this->bill->update($validated_data);

        if ($scope === 'this') {
            return;
        }

        $others = fn () => $this->bill->series()->whereKeyNot($this->bill->id);

        // Date or frequency changes rebuild the bills after this one. Earlier bills are left as they were.
        if ($schedule_changed) {
            $others()->where('date', '>', $old_date)->unpaid()->delete();

            $recurring_action->handle($this->bill);
        }

        // Date, paid status and attachments always belong to the individual bill.
        $others()
            ->when($scope === 'future', fn ($query) => $query->where('date', '>', $old_date))
            ->update(Arr::except($validated_data, ['date', 'paid', 'attachments']));
    }

    public function delete(): void
    {
        if ($this->scope !== 'this' && $this->bill->isInSeries()) {
            $this->bill->series()
                ->whereKeyNot($this->bill->id)
                ->when($this->scope === 'future', fn ($query) => $query->where('date', '>', $this->bill->date))
                ->unpaid()
                ->delete();
        }

        // If this bill started the series, the next one takes its place so the rest stay linked.
        $next = $this->bill->children()->orderBy('date')->first();

        if ($next) {
            $this->bill->children()->update(['parent_id' => $next->id]);
            $next->update(['parent_id' => null]);
        }

        $this->bill->delete();

        Flux::toast(
            variant: 'success',
            text: 'Successfully deleted bill',
        );

        $this->redirectToBills();
    }

    protected function redirectToBills(): void
    {
        $this->redirectRoute(
            'bills',
            $this->view === 'calendar'
                ? ['view' => 'calendar']
                : [],
            navigate: true,
        );
    }

    public function render(): View
    {
        return view('livewire.bill-form');
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire;

use Flux\Flux;
use Carbon\Carbon;
use Livewire\Component;
use App\Models\Account;
use App\Models\Transaction;
use Livewire\Attributes\On;
use App\Enums\AccountType;
use App\Enums\TransactionType;
use App\Actions\CreateTransfer;
use Illuminate\Validation\Rule;
use App\Enums\RecurringFrequency;
use Illuminate\Support\Collection;
use Illuminate\Contracts\View\View;
use App\Rules\FrequencyIntervalRule;
use App\Actions\CreateRecurringTransactions;
use App\Livewire\Concerns\ReturnsToPreviousPage;

class TransactionForm extends Component
{
    use ReturnsToPreviousPage;

    public ?Account $account = null;

    public ?Transaction $transaction = null;

    public Collection $accounts;

    public array $categories = [];

    public ?int $account_id = null;

    public ?int $transfer_to = null;

    public string $payee = '';

    public array $transaction_types = [];

    public ?TransactionType $type = null;

    public float $amount;

    public int $category_id;

    public ?Carbon $date = null;

    public array $user_tags = [];

    public array $tags = [];

    public ?string $notes = null;

    public ?array $attachments = [];

    public bool $status = false;

    public bool $is_recurring = false;

    public ?RecurringFrequency $frequency = null;

    public ?Carbon $recurring_end = null;

    public bool $create_another = false;

    protected function rules(): array
    {
        return [
            'account_id' => ['required', 'int', 'different:transfer_to', Rule::exists('accounts', 'id')->where('user_id', auth()->id())],
            'payee' => ['required', 'string'],
            'type' => ['required', Rule::enum(TransactionType::class)],
            'transfer_to' => [
                'nullable',
                'int',
                'different:account_id',
                Rule::exists('accounts', 'id')
                    ->where('user_id', auth()->id())
                    ->when(
                        $this->type === TransactionType::DEBT_PAYMENT,
                        fn ($rule) => $rule->whereIn('type', self::debtAccountTypes()),
                    ),
                Rule::requiredIf(fn(): bool => (bool) $this->type?->movesToAccount()),
            ],
            'amount' => ['required', 'decimal:0,2', 'numeric'],
            'category_id' => ['required', 'int', Rule::exists('categories', 'id')->where('user_id', auth()->id())],
            'date' => ['required', 'date'],
            'tags' => ['nullable', 'array'],
            'notes' => ['nullable', 'string'],
            'attachments' => ['nullable', 'array'],
            'status' => ['required', 'boolean'],
            'is_recurring' => ['required', 'boolean'],
            'frequency' => [
                'nullable',
                'required_if:is_recurring,true',
                Rule::enum(RecurringFrequency::class),
            ],
            'recurring_end' => array_filter([
                'nullable',
                'date',
                $this->is_recurring ?
                    new FrequencyIntervalRule($this->date, $this->recurring_end, $this->frequency) :
                    null,
            ]),
        ];
    }

    protected function messages(): array
    {
        return [
            'account_id.required' => 'The account field is required.',
            'category_id.required' => 'The category field is required.',
            'transfer_to.required' => $this->type === TransactionType::DEBT_PAYMENT
                ? 'Choose the credit card or loan you are paying.'
                : 'Choose the account to transfer to.',
            'transfer_to.exists' => $this->type === TransactionType::DEBT_PAYMENT
                ? 'Choose one of your credit cards or loans.'
                : 'The selected account is invalid.',
        ];
    }

    public function mount(): void
    {
        $this->getAccounts()
            ->getCategories()
            ->getTransactionTypes()
            ->getUserTags();

        $this->date = today('America/Chicago');

        if ($this->account) {
            $this->account_id = $this->account->id;
        }

        if ($this->transaction) {
            $this->account_id = $this->transaction->account->id;
            $this->account = $this->transaction->account;
            $this->payee = $this->transaction->payee;
            $this->type = $this->transaction->type;
            $this->transfer_to = $this->transaction->transfer_to;
            $this->amount = $this->transaction->amount;
            $this->category_id = $this->transaction->category_id;
            $this->date = $this->transaction->date;
            $this->tags = $this->transaction->tags->pluck('name')->toArray();
            $this->notes = $this->transaction->notes;
            $this->status = $this->transaction->status;
            $this->is_recurring = $this->transaction->is_recurring;
            $this->frequency = $this->transaction->frequency;
            $this->recurring_end = $this->transaction->recurring_end;
        }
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

    /**
     * @return list<string>
     */
    private static function debtAccountTypes(): array
    {
        return collect(AccountType::cases())
            ->filter(fn (AccountType $type): bool => $type->isDebt())
            ->map(fn (AccountType $type): string => $type->value)
            ->values()
            ->all();
    }

    private function isDebtAccount(?int $account_id): bool
    {
        return (bool) $this->accounts->firstWhere('id', $account_id)?->type->isDebt();
    }

    /**
     * Accounts that can receive this transfer or payment.
     */
    public function transferAccounts(): Collection
    {
        return $this->accounts
            ->reject(fn (Account $account): bool => $account->id === $this->account_id)
            ->when(
                $this->type === TransactionType::DEBT_PAYMENT,
                fn (Collection $accounts): Collection => $accounts->filter(
                    fn (Account $account): bool => $account->type->isDebt()
                ),
            )
            ->values();
    }

    /**
     * A credit entered by hand on a credit card or loan is usually a payment from another
     * account; recorded there as a debt payment, both balances stay right.
     */
    public function suggestsDebtPayment(): bool
    {
        return $this->type === TransactionType::CREDIT
            && ! $this->transfer_to
            && $this->isDebtAccount($this->account_id);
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

    #[On('tag-saved')]
    public function getUserTags(): self
    {
        $this->user_tags = auth()
            ->user()
            ->tags()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->pluck('name')
            ->toArray();

        return $this;
    }

    #[On('set-tags')]
    public function pushTag(): self
    {
        $tag = auth()
            ->user()
            ->tags()
            ->latest('id')
            ->select(['id', 'name'])
            ->first();

        $this->tags[] = $tag->name;

        return $this;
    }

    /**
     * Only transfers and debt payments go to another account, and debt payments only to debts.
     * An existing transfer keeps its account: it already has a linked transaction there.
     */
    public function updatedType(): void
    {
        if ($this->transaction) {
            return;
        }

        $keep = match (true) {
            ! $this->type?->movesToAccount() => false,
            $this->type === TransactionType::DEBT_PAYMENT => $this->isDebtAccount($this->transfer_to),
            default => true,
        };

        if (! $keep && $this->transfer_to) {
            $this->transfer_to = null;
            $this->payee = '';
        }
    }

    public function updatedTransferTo(): void
    {
        if ($account = auth()->user()->accounts()->find($this->transfer_to)?->name) {
            $this->payee = $account;
        }
    }

    #[On('file-uploaded')]
    public function pushToAttachments(array $file): void
    {
        $this->attachments[] = $file;
    }

    #[On('file-deleted')]
    public function deleteAttachment(string $file_id): void
    {
        if ($this->transaction) {
            $this->transaction->attachments = collect($this->transaction->attachments)
                ->reject(fn(array $attachment): bool => $attachment['id'] === $file_id)
                ->values()
                ->all();

            $this->transaction->save();
        }
    }

    public function delete(Transaction $transaction): void
    {
        $this->authorize('delete', $transaction);

        $transaction->delete();

        Flux::toast(
            variant: 'success',
            text: 'Successfully deleted transaction',
        );

        Flux::modals()->close();

        $this->redirectToPreviousPage();
    }

    public function submit(
        CreateTransfer $transfer_action,
        CreateRecurringTransactions $recurring_action
    ): void {
        $validated_data = $this->validate();

        if ($this->transaction) {
            $validated_data['attachments'] = [
                ...$this->transaction->attachments ?? [],
                ...$this->attachments ?? [],
            ];
        } else {
            $validated_data['attachments'] = $this->attachments;
        }

        $current_tags = auth()->user()->tags()->whereIn('name', $this->tags)->pluck('id')->toArray();

        if ($this->transaction) {
            $this->transaction->tags()->sync($current_tags);

            $this->transaction->update($validated_data);
        } else {
            $new_transaction = auth()->user()->transactions()->create($validated_data);

            $new_transaction->tags()->sync($current_tags);
        }

        if ($this->transfer_to) {
            $transfer_action->handle(Account::find($this->transfer_to), $this->transaction ?: $new_transaction);
        }

        if (
            (! $this->transaction || $this->transaction->children->count() === 0)
            && $this->frequency !== RecurringFrequency::ONE_TIME
        ) {
            $recurring_action->handle($this->transaction ?: $new_transaction);
        }

        Flux::toast(
            variant: 'success',
            text: 'Transaction successfully ' . ($this->transaction ? 'updated' : 'created'),
        );

        if ($this->create_another) {
            $this->reset([
                'account_id',
                'transfer_to',
                'payee',
                'type',
                'amount',
                'category_id',
                'date',
                'tags',
                'notes',
                'attachments',
                'status',
                'is_recurring',
                'frequency',
                'recurring_end',
                'create_another'
            ]);

            $this->resetValidation();

            $this->account_id = $this->account?->id;

            $this->date = today('America/Chicago');

            return;
        }

        if ($this->transaction) {
            $this->redirectToPreviousPage();

            return;
        }

        $this->redirectRoute(
            name: 'account-overview',
            parameters: $this->account ?? Account::find($this->account_id),
            navigate: true
        );
    }

    protected function fallbackUrl(): string
    {
        // mount() sets the account when editing, so this still works after a delete.
        return $this->account
            ? route('account-overview', $this->account)
            : route('transactions');
    }

    public function render(): View
    {
        return view('livewire.transaction-form');
    }
}

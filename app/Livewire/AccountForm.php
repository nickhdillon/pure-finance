<?php

declare(strict_types=1);

namespace App\Livewire;

use Flux\Flux;
use Livewire\Component;
use App\Models\Account;
use App\Enums\AccountType;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\View\View;

class AccountForm extends Component
{
    public ?Account $account = null;

    public string $name;

    public AccountType $type;

    public ?float $initial_balance = null;

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'initial_balance' => [
                'nullable',
                'decimal:0,2',
                'numeric',
                Rule::when(isset($this->type) && $this->type->isDebt(), ['min:0']),
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'initial_balance.min' => 'Enter the amount owed as a positive number.',
        ];
    }

    public function mount(): void
    {
        if ($this->account) {
            $this->name = $this->account->name;
            $this->type = $this->account->type;
            $this->initial_balance = $this->account->initial_balance;
        }
    }

    public function submit(): void
    {
        $validated_data = $this->validate();

        $this->account
            ? $this->account->update($validated_data)
            : auth()->user()->accounts()->create($validated_data);

        if (! $this->account) $this->reset();

        Flux::toast(
            variant: 'success',
            text: 'Account successfully ' . ($this->account ? 'updated' : 'created'),
        );

        Flux::modals()->close();

        $this->dispatch('account-saved');
    }

    public function delete(): void
    {
        $this->account?->delete();

        Flux::toast(
            variant: 'success',
            text: 'Account successfully deleted',
        );

        $this->redirectRoute('accounts', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.account-form');
    }
}

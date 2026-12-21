@use('App\Enums\TransactionType', 'TransactionType')
@use('App\Enums\RecurringFrequency', 'RecurringFrequency')

<div class="space-y-4 max-w-4xl mx-auto" x-data="{ type: $wire.entangle('type').live }">
    <flux:heading size="xl">
        {{ $transaction ? 'Edit' : 'New' }} Transaction
    </flux:heading>

    @if ($transaction?->bill)
        <a
            href="{{ route('bills', $transaction->bill) }}"
            wire:navigate
            class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5"
        >
            <span class="flex items-center gap-2 min-w-0">
                <flux:icon.document-text variant="mini" class="shrink-0 text-zinc-400" />

                <span class="truncate text-zinc-700 dark:text-zinc-200">
                    Linked bill · {{ $transaction->bill->name }} · {{ $transaction->bill->date->format('M j') }}
                </span>
            </span>

            <span class="flex items-center gap-1 shrink-0 font-medium text-zinc-800 dark:text-white">
                View
                
                <flux:icon.arrow-up-right variant="micro" />
            </span>
        </a>
    @endif

    @if ($transaction?->income)
        <a
            href="{{ route('income', $transaction->income) }}"
            wire:navigate
            class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5"
        >
            <span class="flex items-center gap-2 min-w-0">
                <flux:icon.banknotes variant="mini" class="shrink-0 text-zinc-400" />

                <span class="truncate text-zinc-700 dark:text-zinc-200">
                    Linked income · {{ $transaction->income->name }} · {{ $transaction->income->date->format('M j') }}
                </span>
            </span>

            <span class="flex items-center gap-1 shrink-0 font-medium text-zinc-800 dark:text-white">
                View

                <flux:icon.arrow-up-right variant="micro" />
            </span>
        </a>
    @endif

    <fieldset @disabled($type === TransactionType::CREDIT && $transfer_to)>
        <form wire:submit='submit' class="space-y-5">
            <x-card>
                <x-slot:content>
                    <div class="p-5 grid items-start grid-cols-1 sm:grid-cols-2 gap-5">
                        <div class="space-y-5">
                            @if (!$account && !$transaction)
                                <flux:field>
                                    <flux:label>Account</flux:label>

                                    <flux:select variant="listbox" placeholder="Select an account" wire:model.live='account_id' clearable>
                                        @foreach ($accounts as $account)
                                            <flux:select.option value="{{ $account->id }}">
                                                {{ $account->name }}
                                            </flux:select.option>
                                        @endforeach
                                    </flux:select>

                                    <flux:error name="account_id" />
                                </flux:field>
                            @endif

                            <flux:field>
                                <flux:label>Type</flux:label>

                                <flux:select variant="listbox" placeholder="Select a type" x-model='type' clearable>
                                    @foreach ($transaction_types as $transaction_type)
                                        <flux:select.option value="{{ $transaction_type->value }}">
                                            {{ $transaction_type->label() }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:error name="type" />

                                @if ($this->suggestsDebtPayment())
                                    <flux:description>
                                        Paying this off from one of your accounts? Record it on that account as a
                                        <strong>Debt Payment</strong> instead, so both balances update.
                                    </flux:description>
                                @endif
                            </flux:field>

                            <div x-cloak x-show="type === 'transfer' || type === 'debt_payment'">
                                <flux:field>
                                    <flux:label>
                                        <span x-text="type === 'debt_payment' ? 'Pay To' : 'Transfer To'">
                                            {{ $type === TransactionType::DEBT_PAYMENT ? 'Pay To' : 'Transfer To' }}
                                        </span>
                                    </flux:label>

                                    <div wire:key="transfer-to-{{ $type?->value }}">
                                        <flux:select
                                            variant="listbox"
                                            :placeholder="$type === TransactionType::DEBT_PAYMENT ? 'Select a credit card or loan' : 'Select an account'"
                                            wire:model.live='transfer_to'
                                            clearable
                                        >
                                            @foreach ($this->transferAccounts() as $transfer_account)
                                                <flux:select.option value="{{ $transfer_account->id }}">
                                                    {{ $transfer_account->name }}
                                                </flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </div>

                                    @if ($type === TransactionType::DEBT_PAYMENT && $this->transferAccounts()->isEmpty())
                                        <flux:description>Add a credit card or loan account to record payments to it.</flux:description>
                                    @endif

                                    <flux:error name="transfer_to" />
                                </flux:field>
                            </div>

                            {{-- Paying a mortgage splits the amount into its parts. --}}
                            @if ($this->isMortgagePayment())
                                <x-mortgage-breakdown />
                            @endif

                            <x-categories :$categories :disabled="$type === TransactionType::CREDIT && $transfer_to" />

                            <x-tags :$user_tags :disabled="$type === TransactionType::CREDIT && $transfer_to" />
                        </div>

                        <div class="space-y-5">
                            <flux:field>
                                <flux:label>Payee</flux:label>

                                <flux:input type="text" wire:model='payee' required :disabled="isset($transfer_to)" />

                                <flux:error name="payee" />
                            </flux:field>

                            <flux:field>
                                <flux:label
                                    @class([
                                        'opacity-50' => $type === TransactionType::CREDIT && $transfer_to
                                    ])>
                                    Amount
                                </flux:label>

                                <flux:input icon="currency-dollar" icon-variant="outline" type="number" inputmode="decimal" placeholder="100.00" step="0.01" wire:model='amount' required />

                                <flux:error name="amount" />
                            </flux:field>

                            <flux:field>
                                <flux:label>Date</flux:label>

                                <flux:date-picker wire:model='date' clearable with-today />

                                <flux:error name="date" />
                            </flux:field>

                            <div class="flex items-center gap-4 justify-between w-full sm:w-[90%] md:w-[80%] lg:w-[70%] xl:w-[60%]">
                                <flux:field>
                                    <flux:label>Status</flux:label>

                                    <div class="flex items-center gap-1.5">
                                        <flux:switch wire:model='status' class="bg-amber-500! data-checked:bg-emerald-500!" />

                                        <button type="button" class="text-sm text-zinc-500 dark:text-zinc-400 italic"
                                            x-text="$wire.status ? 'Cleared' : 'Pending'"
                                            x-on:click="$wire.status = !$wire.status"
                                        />
                                    </div>

                                    <flux:error name="status" />
                                </flux:field>

                                <flux:field>
                                    <flux:label>Mark as recurring</flux:label>

                                    <div class="flex items-center gap-1.5">
                                        <flux:switch wire:model='is_recurring' class="bg-amber-500! data-checked:bg-emerald-500!" />

                                        <button type="button" class="text-sm text-zinc-500 dark:text-zinc-400 italic"
                                            x-text="$wire.is_recurring ? 'Yes' : 'No'"
                                            x-on:click="$wire.is_recurring = !$wire.is_recurring"
                                        />
                                    </div>

                                    <flux:error name="is_recurring" />
                                </flux:field>
                            </div>
                        </div>

                        <flux:field class="sm:col-span-2">
                            <flux:label
                                @class([
                                    'opacity-50' => $type === TransactionType::CREDIT && $transfer_to
                                ])>
                                Notes
                            </flux:label>

                            <flux:textarea wire:model='notes' rows="5" resize="none" />

                            <flux:error name="notes" />
                        </flux:field>
                    </div>
                </x-slot:content>
            </x-card>

            <div x-cloak x-show="$wire.is_recurring" x-collapse>
                <x-card heading="Recurring Details">
                    <x-slot:content>
                        <div class="p-5 gap-5 grid grid-cols-1 sm:grid-cols-2 items-center">
                            <flux:field>
                                <flux:label>Frequency</flux:label>

                                <flux:select variant="listbox" placeholder="Select a frequency..." clearable wire:model='frequency'>
                                    @foreach (RecurringFrequency::cases() as $frequency)
                                        <flux:select.option value="{{ $frequency->value }}">
                                            {{ $frequency->value !== 'one_time' ? 'Every' : '' }}
                                            {{ $frequency->label() }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:error name="frequency" />
                            </flux:field>

                            <flux:field>
                                <flux:label>End Date</flux:label>

                                <flux:date-picker wire:model='recurring_end' clearable with-today />

                                <flux:error name="recurring_end" />
                            </flux:field>
                        </div>
                    </x-slot:content>
                </x-card>
            </div>
            
            <div x-cloak>
                <x-card heading="Attachments" class="inset-shadow-lg!" no-content-border>                 
                    <x-slot:content>
                        <livewire:file-uploader :files="$transaction?->attachments"
                            :disabled="($type === TransactionType::CREDIT) && $transfer_to" />
                    </x-slot:content>
                </x-card>
            </div>
                
            <div class="flex items-center justify-between col-start-2">
                @if ($transaction)
                    <div>
                        <flux:modal.trigger name="delete-transaction-{{ $transaction->id }}">
                            <flux:button variant="danger" size="sm">
                                Delete
                            </flux:button>
                        </flux:modal.trigger>

                        <flux:modal name="delete-transaction-{{ $transaction->id }}" class="min-w-[22rem]">
                            <div class="space-y-6 text-left">
                                <div class="space-y-4!">
                                    <flux:heading size="lg" class="font-semibold -mt-1.5!">
                                        Delete Transaction?
                                    </flux:heading>

                                    <flux:subheading>
                                        Are you sure you want to delete this transaction?
                                    </flux:subheading>
                                </div>

                                <div class="flex gap-2">
                                    <flux:spacer />

                                    <flux:modal.close>
                                        <flux:button variant="ghost" size="sm">
                                            Cancel
                                        </flux:button>
                                    </flux:modal.close>

                                    <flux:button type="button" wire:click="delete({{ $transaction->id }})" variant="danger" size="sm">
                                        Confirm
                                    </flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </div>
                @endif

                @if (!$transaction)
                    <flux:field variant="inline">
                        <flux:checkbox wire:model.boolean="create_another" />

                        <flux:label>Create another</flux:label>

                        <flux:error name="create_another" />
                    </flux:field>
                @endif

                <div class="space-x-1 ml-auto text-sm text-white">
                    <flux:button href="{{ $this->returnUrl }}" wire:navigate variant="outline" class="!px-4" size="sm">
                        Cancel
                    </flux:button>
                    
                    <flux:button variant="primary" class="!px-4" size="sm" type="submit">
                        Submit
                    </flux:button>
                </div>
            </div>
        </form>
    </fieldset>
</div>
@use('App\Enums\IncomeFrequency', 'IncomeFrequency')
@use('App\Enums\IncomeType', 'IncomeType')

@php
    $summary = $this->seriesSummary;
    $status = $income?->status;
@endphp

<div x-on:set-income-date.window="$wire.date = $event.detail.date">
    <flux:modal
        wire:model.self="show_income_form"
        name="income-form"
        flyout
        variant="floating"
        class="p-0! w-[400px]! max-w-[calc(100vw-1rem)]!"
        x-on:close="if (! $el.open) $wire.resetForm()"
    >
        <div class="flex flex-col min-h-[calc(100dvh-1rem)]">
            {{-- Status and actions --}}
            <header class="px-6 pt-6 pb-4 space-y-3 border-b border-zinc-100 dark:border-white/10">
                <flux:text class="text-sm">{{ $income ? 'Edit income' : 'New income' }}</flux:text>

                @if ($income)
                    <div class="flex items-baseline justify-between gap-3">
                        <flux:heading size="lg" class="truncate">{{ $income->name }}</flux:heading>

                        <flux:heading size="lg" class="tabular-nums shrink-0 text-emerald-600! dark:text-emerald-400!">
                            +{{ Number::currency($income->amount) }}
                        </flux:heading>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <flux:badge
                            size="sm"
                            :color="match ($income->statusLabel()) { 'Received' => 'emerald', 'Pending' => 'amber', 'Late' => 'red', default => 'zinc' }"
                        >
                            {{ $income->statusLabel() }}
                        </flux:badge>

                        @if ($income->type === IncomeType::UNPLANNED)
                            <flux:badge size="sm" :color="IncomeType::UNPLANNED->color()">Unplanned</flux:badge>
                        @endif

                        @if ($summary)
                            @if ($income->frequency)
                                <flux:badge size="sm" icon="arrow-path">{{ $income->frequency->label() }}</flux:badge>
                            @endif

                            <flux:badge size="sm">
                                {{ $income->date->format('M j') }} · {{ $summary['position'] }} of {{ $summary['total'] }}
                            </flux:badge>
                        @else
                            <flux:badge size="sm">One time · {{ $income->date->format('M j') }}</flux:badge>
                        @endif

                        @if ($income->received_date && $status !== 'upcoming')
                            <flux:badge size="sm" icon="check">Received {{ $income->received_date->format('M j') }}</flux:badge>
                        @endif
                    </div>

                    @if ($income->transaction)
                        <a
                            href="{{ route('edit-transaction', $income->transaction) }}"
                            wire:navigate
                            class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <flux:icon.banknotes variant="mini" class="shrink-0 text-zinc-400" />

                                <span class="truncate text-zinc-700 dark:text-zinc-200">
                                    Linked deposit · {{ $income->transaction->date->format('M j') }}
                                    · {{ $income->transaction->status ? 'Cleared' : 'Pending' }}
                                </span>
                            </span>

                            <span class="flex items-center gap-1 shrink-0 font-medium text-zinc-800 dark:text-white">
                                View

                                <flux:icon.arrow-up-right variant="micro" />
                            </span>
                        </a>
                    @endif

                    <div x-data="{ confirming: null, create: true, cleared: false }" wire:key="income-actions-{{ $income->id }}">
                        <div x-show="confirming === null" class="flex gap-2">
                            @if ($status === 'pending')
                                <flux:button
                                    size="sm"
                                    icon="check"
                                    class="flex-1 text-emerald-700! dark:text-emerald-400! border-emerald-600!"
                                    wire:click="markCleared"
                                >
                                    Mark as cleared
                                </flux:button>
                            @endif

                            @if ($status !== 'upcoming')
                                <flux:button size="sm" class="flex-1" x-on:click="confirming = 'not-received'">
                                    Mark as not received
                                </flux:button>
                            @else
                                <flux:button
                                    size="sm"
                                    icon="check"
                                    class="flex-1 text-emerald-700! dark:text-emerald-400! border-emerald-600!"
                                    x-on:click="confirming = 'received'"
                                >
                                    Mark as received
                                </flux:button>
                            @endif

                            <flux:modal.trigger name="delete-income">
                                <flux:button size="sm" square icon="trash" aria-label="Delete income" class="text-red-600! dark:text-red-400!" />
                            </flux:modal.trigger>
                        </div>

                        <div
                            x-show="confirming === 'received'"
                            x-cloak
                            role="group"
                            aria-label="Mark as received"
                            x-data="{
                                expected: @js($income->date->toDateString()),
                                get daysOff() {
                                    if (! this.$wire.received_date) return 0;

                                    return Math.round((Date.parse(this.$wire.received_date) - Date.parse(this.expected)) / 86400000);
                                },
                                get timing() {
                                    const days = Math.abs(this.daysOff);
                                    const label = days + ' ' + (days === 1 ? 'day' : 'days');

                                    if (this.daysOff > 0) return label + ' late';
                                    if (this.daysOff < 0) return label + ' early';

                                    return 'On the expected date';
                                },
                            }"
                            class="rounded-lg border border-zinc-200 divide-y divide-zinc-200 dark:border-white/10 dark:divide-white/10"
                        >
                            <div class="flex items-center justify-between gap-2 px-3 py-2">
                                <flux:heading>Mark as received</flux:heading>

                                <flux:button variant="subtle" size="sm" x-on:click="confirming = null">Cancel</flux:button>
                            </div>

                            {{-- When it came in --}}
                            <div class="p-3 space-y-2">
                                <flux:field>
                                    <flux:label>Received on</flux:label>

                                    <flux:date-picker wire:model="received_date" :max="today('America/Chicago')->toDateString()" with-today size="sm" />

                                    <flux:error name="received_date" />
                                </flux:field>

                                {{-- Only expected income has a date it can be early or late for. --}}
                                @if ($income->type === IncomeType::EXPECTED)
                                    <flux:text class="text-xs">
                                        Expected {{ $income->date->format('M j, Y') }} ·
                                        <span
                                            x-text="timing"
                                            x-bind:class="daysOff > 0 ? 'text-amber-600 dark:text-amber-400' : ''"
                                        ></span>
                                    </flux:text>
                                @endif
                            </div>

                            {{-- Matching transaction --}}
                            <div class="p-3">
                                <flux:checkbox
                                    x-model="create"
                                    label="Create a matching transaction"
                                    description="A deposit on the received date, into this income's account."
                                />

                                <flux:field x-show="create" class="pl-6.5 pt-3">
                                    <flux:label>Status</flux:label>

                                    <div class="flex items-center gap-1.5">
                                        <flux:switch x-model="cleared" class="bg-amber-500! data-checked:bg-emerald-500!" />

                                        <button type="button" class="text-sm text-zinc-500 dark:text-zinc-400 italic"
                                            x-text="cleared ? 'Cleared' : 'Pending'"
                                            x-on:click="cleared = ! cleared"
                                        ></button>
                                    </div>
                                </flux:field>

                                <flux:error name="account_id" class="pl-6.5" />
                                <flux:error name="category_id" class="pl-6.5" />
                            </div>

                            <div class="p-3">
                                <flux:button
                                    size="sm"
                                    variant="primary"
                                    color="emerald"
                                    icon="check"
                                    class="w-full"
                                    x-on:click="$wire.markReceived(create, create && cleared)"
                                >
                                    Mark as received
                                </flux:button>
                            </div>
                        </div>

                        <div
                            x-show="confirming === 'not-received'"
                            x-cloak
                            role="group"
                            aria-label="Mark as not received"
                            class="rounded-lg border border-zinc-200 divide-y divide-zinc-200 dark:border-white/10 dark:divide-white/10"
                        >
                            <div class="flex items-center justify-between gap-2 px-3 py-2">
                                <flux:heading>Mark as not received</flux:heading>

                                <flux:button variant="subtle" size="sm" x-on:click="confirming = null">Cancel</flux:button>
                            </div>

                            <div class="p-3 space-y-2">
                                <flux:text>
                                    This income will show as not received again{{ $income->received_date ? ', and its ' . $income->received_date->format('M j') . ' received date will be cleared' : '' }}.
                                </flux:text>

                                @if ($income->transaction)
                                    <div class="flex items-start gap-2 text-sm text-red-600 dark:text-red-400">
                                        <flux:icon.exclamation-triangle variant="mini" class="shrink-0 mt-0.5 fill-red-500 dark:fill-red-400" />

                                        <span>
                                            The {{ Number::currency($income->transaction->amount) }} deposit from
                                            {{ $income->transaction->date->format('M j') }} will be deleted.
                                        </span>
                                    </div>
                                @else
                                    <flux:text class="text-xs">No transaction is linked to it.</flux:text>
                                @endif
                            </div>

                            <div class="p-3">
                                <flux:button
                                    size="sm"
                                    :variant="$income->transaction ? 'danger' : 'primary'"
                                    class="w-full"
                                    wire:click="markNotReceived"
                                >
                                    {{ $income->transaction ? 'Unmark & delete deposit' : 'Mark as not received' }}
                                </flux:button>
                            </div>
                        </div>
                    </div>
                @endif
            </header>

            <form wire:submit="save" class="flex-1 flex flex-col">
                <div class="flex-1 px-6 py-5 space-y-6">
                    {{-- Details --}}
                    <section class="space-y-4">
                        <flux:heading level="2" class="text-xs! uppercase tracking-wide text-zinc-500! dark:text-zinc-400!">
                            Details
                        </flux:heading>

                        <flux:field>
                            <flux:label>Source</flux:label>

                            <flux:input wire:model="name" placeholder="Paycheck, bonus, freelance work..." />

                            <flux:error name="name" />
                        </flux:field>

                        <div class="grid grid-cols-2 gap-3">
                            <flux:field>
                                <flux:label>Amount</flux:label>

                                <flux:input
                                    wire:model="amount"
                                    icon="currency-dollar"
                                    icon-variant="outline"
                                    type="number"
                                    inputmode="decimal"
                                    step="0.01"
                                    min="0.01"
                                    placeholder="0.00"
                                />

                                <flux:error name="amount" />
                            </flux:field>

                            <flux:field>
                                <flux:label>Type</flux:label>

                                <flux:select variant="listbox" wire:model="type">
                                    @foreach (IncomeType::cases() as $income_type)
                                        <flux:select.option value="{{ $income_type->value }}">
                                            {{ $income_type->label() }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:error name="type" />
                            </flux:field>
                        </div>

                        <flux:field>
                            <flux:label>Deposit to</flux:label>

                            <flux:select variant="listbox" placeholder="Select an account" wire:model="account_id" clearable>
                                @foreach ($accounts as $account)
                                    <flux:select.option value="{{ $account->id }}">{{ $account->name }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:error name="account_id" />
                        </flux:field>

                        <x-categories :$categories />
                    </section>

                    {{-- Schedule --}}
                    <section class="space-y-4">
                        <flux:heading level="2" class="text-xs! uppercase tracking-wide text-zinc-500! dark:text-zinc-400!">
                            Schedule
                        </flux:heading>

                        <div class="grid gap-3" x-bind:class="$wire.type === 'expected' ? 'grid-cols-2' : 'grid-cols-1'">
                            <flux:field>
                                <flux:label>
                                    <span x-text="$wire.type === 'expected' ? 'Expected on' : 'Received on'">
                                        {{ $type === IncomeType::EXPECTED ? 'Expected on' : 'Received on' }}
                                    </span>
                                </flux:label>

                                <flux:date-picker wire:model="date" with-today />

                                <flux:error name="date" />
                            </flux:field>

                            <flux:field x-show="$wire.type === 'expected'">
                                <flux:label>Repeats</flux:label>

                                <flux:select variant="listbox" wire:model="frequency">
                                    @foreach (IncomeFrequency::cases() as $frequency_option)
                                        <flux:select.option value="{{ $frequency_option->value }}">
                                            {{ $frequency_option->label() }}
                                        </flux:select.option>
                                    @endforeach

                                    <flux:select.option value="">Never</flux:select.option>
                                </flux:select>

                                <flux:error name="frequency" />
                            </flux:field>
                        </div>

                        <flux:text class="text-xs" x-show="$wire.type === 'expected' && $wire.frequency !== ''">
                            Repeating income is added through December 31.
                            @if ($summary)
                                Changing the date or how often it repeats rebuilds the income after this one that hasn't been received.
                            @endif
                        </flux:text>
                    </section>

                    <section class="space-y-4">
                        <flux:field>
                            <flux:label>
                                Notes <span class="ml-1 font-normal text-zinc-500">(optional)</span>
                            </flux:label>

                            <flux:textarea wire:model="notes" rows="3" resize="none" />

                            <flux:error name="notes" />
                        </flux:field>

                        @if (! $income)
                            <flux:field variant="inline">
                                <flux:checkbox wire:model="received" />

                                <flux:label>Already received</flux:label>

                                <flux:description class="-mt-1!">I already logged the deposit for this income, so no transaction is created.</flux:description>

                                <flux:error name="received" />
                            </flux:field>
                        @endif
                    </section>
                </div>

                {{-- Always-visible save bar --}}
                <footer class="sticky bottom-0 flex justify-end gap-2 px-6 py-4 border-t border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-800 rounded-b-xl">
                    <flux:modal.close>
                        <flux:button size="sm" variant="ghost">Cancel</flux:button>
                    </flux:modal.close>

                    <flux:button size="sm" type="submit" variant="primary">Save</flux:button>
                </footer>
            </form>
        </div>

        @if ($summary)
            <x-series-scope-modal
                name="save-income"
                heading="Save changes to {{ $income->name }}"
                description="This income repeats. Which payments should get these changes?"
                action="submit"
                confirm="Save"
                :$summary
                noun="payment"
                plural="payments"
                kept="Payments already received elsewhere in the series are kept."
                event="income-submitted"
            />

            <x-series-scope-modal
                name="delete-income"
                heading="Delete {{ $income->name }}?"
                description="This income repeats. Which payments should be deleted?"
                action="delete"
                confirm="Delete"
                :$summary
                danger
                noun="payment"
                plural="payments"
                kept="Payments already received elsewhere in the series are kept."
                event="income-submitted"
                :warning="$income->transaction ? 'The ' . Number::currency($income->transaction->amount) . ' deposit linked to this payment will be deleted too.' : null"
            />
        @elseif ($income)
            <flux:modal name="delete-income" class="w-full max-w-sm">
                <div class="space-y-4">
                    <div>
                        <flux:heading size="lg">Delete {{ $income->name }}?</flux:heading>

                        <flux:text class="mt-2">
                            This can't be undone.{{ $income->transaction ? ' Its linked deposit will be deleted too.' : '' }}
                        </flux:text>
                    </div>

                    <div class="flex gap-2">
                        <flux:spacer />

                        <flux:modal.close>
                            <flux:button size="sm" variant="ghost">Cancel</flux:button>
                        </flux:modal.close>

                        <flux:button size="sm" wire:click="delete" variant="danger">Delete</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endif
    </flux:modal>
</div>

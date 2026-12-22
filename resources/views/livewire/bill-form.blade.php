@use('App\Enums\BillAlert', 'BillAlert')
@use('App\Enums\BillFrequency', 'BillFrequency')
@use('App\Enums\TransactionType', 'TransactionType')

@php
    $summary = $this->seriesSummary;

    $extras = collect([
        $notes ? '1 note' : null,
        count($attachments ?? []) ? count($attachments) . ' ' . str('file')->plural(count($attachments)) : null,
        ($alert_count = collect([$first_alert, $second_alert])->filter()->count())
            ? $alert_count . ' ' . str('alert')->plural($alert_count)
            : null,
    ])
    ->filter()
    ->join(' · ') ?: 'None added';

    $extras_have_errors = $errors->hasAny(['notes', 'first_alert', 'first_alert_time', 'second_alert', 'second_alert_time']);
@endphp

<div x-on:set-default-date.window="$wire.date = $event.detail.date">
    <flux:modal
        wire:model.self="show_bill_form"
        name="bill-form"
        flyout
        variant="floating"
        class="p-0! w-[400px]! max-w-[calc(100vw-1rem)]!"
        x-on:close="if (! $el.open) $wire.resetForm()"
    >
        <div class="flex flex-col min-h-[calc(100dvh-1rem)]">
            {{-- Status and actions --}}
            <header class="px-6 pt-6 pb-4 space-y-3 border-b border-zinc-100 dark:border-white/10">
                <flux:text class="text-sm">{{ $bill ? 'Edit bill' : 'New bill' }}</flux:text>

                @if ($bill)
                    <div class="flex items-baseline justify-between gap-3">
                        <flux:heading size="lg" class="truncate">{{ $bill->name }}</flux:heading>

                        <flux:heading size="lg" class="tabular-nums shrink-0">
                            {{ Number::currency($bill->amount) }}
                        </flux:heading>
                    </div>

                    @if ($bill->hasBreakdown())
                        <flux:text class="-mt-2 text-xs tabular-nums">
                            Principal {{ Number::currency($bill->principal) }}
                            · Interest {{ Number::currency($bill->interest) }}
                            @if ($bill->hasEscrow())
                                · Escrow {{ Number::currency($bill->escrow) }}
                            @endif
                        </flux:text>
                    @endif

                    <div class="flex flex-wrap gap-1.5">
                        <flux:badge
                            size="sm"
                            :color="match ($bill->color_state) { 'cleared' => 'emerald', 'pending' => 'amber', default => 'zinc' }"
                        >
                            {{ Str::title($bill->color_state) }}
                        </flux:badge>

                        @if ($summary)
                            <flux:badge size="sm" icon="arrow-path">
                                Every {{ Str::lower($bill->frequency->label()) }}
                            </flux:badge>

                            <flux:badge size="sm">
                                {{ $bill->date->format('M j') }} · {{ $summary['position'] }} of {{ $summary['total'] }}
                            </flux:badge>
                        @else
                            <flux:badge size="sm">One time · {{ $bill->date->format('M j') }}</flux:badge>
                        @endif

                        @if ($bill->paid_date && $bill->color_state !== 'unpaid')
                            <flux:badge size="sm" icon="check">Paid {{ $bill->paid_date->format('M j') }}</flux:badge>
                        @endif
                    </div>

                    @if ($bill->transaction)
                        <a
                            href="{{ route('edit-transaction', $bill->transaction) }}"
                            wire:navigate
                            class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 text-sm hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <flux:icon.banknotes variant="mini" class="shrink-0 text-zinc-400" />

                                <span class="truncate text-zinc-700 dark:text-zinc-200">
                                    Linked transaction · {{ $bill->transaction->date->format('M j') }}
                                    · {{ $bill->transaction->status ? 'Cleared' : 'Pending' }}
                                </span>
                            </span>

                            <span class="flex items-center gap-1 shrink-0 font-medium text-zinc-800 dark:text-white">
                                View

                                <flux:icon.arrow-up-right variant="micro" />
                            </span>
                        </a>
                    @endif

                    <div x-data="{ confirming: null, create: true, cleared: false }" wire:key="bill-actions-{{ $bill->id }}">
                        <div x-show="confirming === null" class="flex gap-2">
                            @if ($bill->color_state === 'pending')
                                <flux:button
                                    size="sm"
                                    icon="check"
                                    class="flex-1 text-emerald-700! dark:text-emerald-400! border-emerald-600!"
                                    wire:click="markCleared"
                                >
                                    Mark as cleared
                                </flux:button>
                            @endif

                            @if ($bill->color_state !== 'unpaid')
                                <flux:button size="sm" class="flex-1" x-on:click="confirming = 'unpaid'">
                                    Mark as unpaid
                                </flux:button>
                            @else
                                <flux:button
                                    size="sm"
                                    icon="check"
                                    class="flex-1 text-emerald-700! dark:text-emerald-400! border-emerald-600!"
                                    x-on:click="confirming = 'paid'"
                                >
                                    Mark as paid
                                </flux:button>
                            @endif

                            <flux:modal.trigger name="delete-bill">
                                <flux:button size="sm" square icon="trash" aria-label="Delete bill" class="text-red-600! dark:text-red-400!" />
                            </flux:modal.trigger>
                        </div>

                        <div
                            x-show="confirming === 'paid'"
                            x-cloak
                            role="group"
                            aria-label="Mark as paid"
                            x-data="{
                                due: @js($bill->date->toDateString()),
                                get daysOff() {
                                    if (! this.$wire.paid_date) return 0;

                                    return Math.round((Date.parse(this.$wire.paid_date) - Date.parse(this.due)) / 86400000);
                                },
                                get timing() {
                                    const days = Math.abs(this.daysOff);
                                    const label = days + ' ' + (days === 1 ? 'day' : 'days');

                                    if (this.daysOff > 0) return label + ' late';
                                    if (this.daysOff < 0) return label + ' early';

                                    return 'On the due date';
                                },
                            }"
                            class="rounded-lg border border-zinc-200 divide-y divide-zinc-200 dark:border-white/10 dark:divide-white/10"
                        >
                            <div class="flex items-center justify-between gap-2 px-3 py-2">
                                <flux:heading>Mark as paid</flux:heading>

                                <flux:button variant="subtle" size="sm" x-on:click="confirming = null">Cancel</flux:button>
                            </div>

                            {{-- When it was paid --}}
                            <div class="p-3 space-y-2">
                                <flux:field>
                                    <flux:label>Paid on</flux:label>

                                    <flux:date-picker wire:model="paid_date" :max="today('America/Chicago')->toDateString()" with-today size="sm" />

                                    <flux:error name="paid_date" />
                                </flux:field>

                                <flux:text class="text-xs">
                                    Due {{ $bill->date->format('M j, Y') }} ·
                                    <span
                                        x-text="timing"
                                        x-bind:class="daysOff > 0 ? 'text-amber-600 dark:text-amber-400' : ''"
                                    ></span>
                                </flux:text>
                            </div>

                            {{-- Matching transaction --}}
                            <div class="p-3">
                                <flux:checkbox
                                    x-model="create"
                                    label="Create a matching transaction"
                                    description="Logged on the paid date, from this bill's account."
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
                            </div>

                            <div class="p-3">
                                <flux:button
                                    size="sm"
                                    variant="primary"
                                    color="emerald"
                                    icon="check"
                                    class="w-full"
                                    x-on:click="$wire.changePaidStatus(create, create && cleared)"
                                >
                                    Mark as paid
                                </flux:button>
                            </div>
                        </div>

                        <div
                            x-show="confirming === 'unpaid'"
                            x-cloak
                            role="group"
                            aria-label="Mark as unpaid"
                            class="rounded-lg border border-zinc-200 divide-y divide-zinc-200 dark:border-white/10 dark:divide-white/10"
                        >
                            <div class="flex items-center justify-between gap-2 px-3 py-2">
                                <flux:heading>Mark as unpaid</flux:heading>

                                <flux:button variant="subtle" size="sm" x-on:click="confirming = null">Cancel</flux:button>
                            </div>

                            {{-- What changes --}}
                            <div class="p-3 space-y-2">
                                <flux:text>
                                    This bill will show as unpaid again{{ $bill->paid_date ? ', and its ' . $bill->paid_date->format('M j') . ' payment date will be cleared' : '' }}.
                                </flux:text>

                                @if ($bill->transaction)
                                    <div class="flex items-start gap-2 text-sm text-red-600 dark:text-red-400">
                                        <flux:icon.exclamation-triangle variant="mini" class="shrink-0 mt-0.5 fill-red-500 dark:fill-red-400" />

                                        <span>
                                            The {{ Number::currency($bill->transaction->amount) }} transaction from
                                            {{ $bill->transaction->date->format('M j') }} will be deleted.
                                        </span>
                                    </div>
                                @else
                                    <flux:text class="text-xs">No transaction is linked to it.</flux:text>
                                @endif
                            </div>

                            <div class="p-3">
                                <flux:button
                                    size="sm"
                                    :variant="$bill->transaction ? 'danger' : 'primary'"
                                    class="w-full"
                                    wire:click="changePaidStatus"
                                >
                                    {{ $bill->transaction ? 'Unpay & delete transaction' : 'Mark as unpaid' }}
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
                            <flux:label>Name</flux:label>

                            <flux:input type="text" wire:model='name' />

                            <flux:error name="name" />
                        </flux:field>

                        <div class="grid grid-cols-2 gap-3">
                            <flux:field>
                                <flux:label>Amount</flux:label>

                                <flux:input
                                    icon="currency-dollar"
                                    icon-variant="outline"
                                    type="number"
                                    inputmode="decimal"
                                    placeholder="100.00"
                                    step="0.01"
                                    wire:model='amount'
                                    required
                                />

                                <flux:error name="amount" />
                            </flux:field>

                            <flux:field>
                                <flux:label>Type</flux:label>

                                <flux:select variant="listbox" placeholder="Select a type" wire:model.live='type'>
                                    @foreach ($transaction_types as $transaction_type)
                                        <flux:select.option value="{{ $transaction_type->value }}">
                                            {{ $transaction_type->label() }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:error name="type" />
                            </flux:field>
                        </div>

                        {{-- Labels follow the type in the browser, so they change as soon as the type does. --}}
                        <flux:field>
                            <flux:label>
                                <span x-text="{ debt_payment: 'Pay From', transfer: 'Transfer From' }[$wire.type] ?? 'Account'">
                                    {{ match ($type) {
                                        TransactionType::DEBT_PAYMENT => 'Pay From',
                                        TransactionType::TRANSFER => 'Transfer From',
                                        default => 'Account',
                                    } }}
                                </span>
                            </flux:label>

                            <flux:select variant="listbox" placeholder="Select an account" wire:model='account_id' clearable>
                                @foreach ($accounts as $account)
                                    <flux:select.option value="{{ $account->id }}">
                                        {{ $account->name }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:error name="account_id" />
                        </flux:field>

                        <div x-cloak x-show="$wire.type === 'debt_payment' || $wire.type === 'transfer'">
                            <flux:field>
                                <flux:label>
                                    <span x-text="$wire.type === 'debt_payment' ? 'Pay To' : 'Transfer To'">
                                        {{ $type === TransactionType::DEBT_PAYMENT ? 'Pay To' : 'Transfer To' }}
                                    </span>
                                </flux:label>

                                {{-- Keyed by type so the listbox rebuilds when debt payments narrow the accounts. --}}
                                <div wire:key="bill-transfer-to-{{ $type->value }}">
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

                                <flux:error name="transfer_to" />
                            </flux:field>
                        </div>

                        {{-- Paying a mortgage splits the amount into its parts. --}}
                        @if ($this->isMortgagePayment())
                            <x-mortgage-breakdown />
                        @endif

                        <x-categories :$categories />
                    </section>

                    {{-- Schedule --}}
                    <section class="space-y-4">
                        <flux:heading level="2" class="text-xs! uppercase tracking-wide text-zinc-500! dark:text-zinc-400!">
                            Schedule
                        </flux:heading>

                        <div class="grid grid-cols-2 gap-3">
                            <flux:field>
                                <flux:label>Date</flux:label>

                                <flux:date-picker wire:model='date' with-today />

                                <flux:error name="date" />
                            </flux:field>

                            <flux:field>
                                <flux:label>Repeats</flux:label>

                                <flux:select variant="listbox" placeholder="Select..." wire:model='frequency'>
                                    @foreach (BillFrequency::cases() as $frequency_option)
                                        <flux:select.option value="{{ $frequency_option->value }}">
                                            {{ $frequency_option === BillFrequency::ONE_TIME ? 'Never' : 'Every ' . $frequency_option->label() }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:error name="frequency" />
                            </flux:field>
                        </div>

                        @if ($summary)
                            <flux:text class="text-xs">
                                Changing the date or how often it repeats rebuilds the unpaid bills after this one.
                            </flux:text>
                        @endif
                    </section>

                    {{-- Notes, files and alerts --}}
                    <flux:accordion>
                        <flux:accordion.item :expanded="$extras_have_errors">
                            <flux:accordion.heading>
                                <span class="flex flex-col items-start gap-1 text-left">
                                    <span class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                                        Notes, files &amp; alerts
                                    </span>

                                    <span class="text-sm font-normal text-zinc-600 dark:text-zinc-300">{{ $extras }}</span>
                                </span>
                            </flux:accordion.heading>

                            <flux:accordion.content>
                                <div class="space-y-4 pt-2">
                                    <flux:field>
                                        <flux:label>Notes</flux:label>

                                        <flux:textarea wire:model='notes' rows="4" resize="none" />

                                        <flux:error name="notes" />
                                    </flux:field>

                                    <flux:field>
                                        <flux:label>Attachments</flux:label>

                                        <livewire:file-uploader
                                            :files="$bill?->attachments"
                                            :wire:key="'file-uploader-' . ($bill?->id ?? 'new')"
                                            flyout="true"
                                        />
                                    </flux:field>

                                    <flux:field>
                                        <flux:label>Alerts</flux:label>

                                        @if (is_null(auth()->user()->phone_numbers))
                                            <flux:text class="-mt-1.5 text-red-500">
                                                You must add at least one phone number to your profile to receive alerts
                                            </flux:text>
                                        @endif

                                        <div class="flex flex-col gap-1.5 w-full min-w-0">
                                            <div class="rounded-[8px] shadow-xs border border-zinc-200 bg-white dark:bg-white/10 flex min-w-0 w-full divide-x dark:border-white/10 divide-zinc-200 dark:divide-white/10">
                                                <div class="w-[60%] min-w-0">
                                                    <flux:select
                                                        variant="listbox"
                                                        placeholder="First alert..."
                                                        clearable class="borderless-select"
                                                        wire:model='first_alert'
                                                    >
                                                        @foreach (BillAlert::cases() as $alert)
                                                            <flux:select.option value="{{ $alert->value }}">
                                                                {{ $alert->label() }}
                                                            </flux:select.option>
                                                        @endforeach
                                                    </flux:select>
                                                </div>

                                                <div class="w-[40%] min-w-0">
                                                    <flux:select
                                                        variant="listbox"
                                                        placeholder="At"
                                                        clearable class="borderless-select"
                                                        wire:model='first_alert_time'
                                                    >
                                                        @foreach ($times as $time)
                                                            <flux:select.option value="{{ $time }}">
                                                                {{ $time }}
                                                            </flux:select.option>
                                                        @endforeach
                                                    </flux:select>
                                                </div>
                                            </div>

                                            <div class="rounded-[8px] shadow-xs border border-zinc-200 bg-white dark:bg-white/10 flex min-w-0 w-full divide-x dark:border-white/10 divide-zinc-200 dark:divide-white/10">
                                                <div class="w-[60%] min-w-0">
                                                    <flux:select
                                                        variant="listbox"
                                                        placeholder="Second alert..."
                                                        clearable
                                                        class="borderless-select"
                                                        wire:model='second_alert'
                                                    >
                                                        @foreach (BillAlert::cases() as $alert)
                                                            <flux:select.option value="{{ $alert->value }}">
                                                                {{ $alert->label() }}
                                                            </flux:select.option>
                                                        @endforeach
                                                    </flux:select>
                                                </div>

                                                <div class="w-[40%] min-w-0">
                                                    <flux:select
                                                        variant="listbox"
                                                        placeholder="At"
                                                        clearable
                                                        class="borderless-select"
                                                        wire:model='second_alert_time'
                                                    >
                                                        @foreach ($times as $time)
                                                            <flux:select.option value="{{ $time }}">
                                                                {{ $time }}
                                                            </flux:select.option>
                                                        @endforeach
                                                    </flux:select>
                                                </div>
                                            </div>
                                        </div>

                                        <flux:error name="first_alert" />
                                        <flux:error name="first_alert_time" />
                                        <flux:error name="second_alert" />
                                        <flux:error name="second_alert_time" />
                                    </flux:field>
                                </div>
                            </flux:accordion.content>
                        </flux:accordion.item>
                    </flux:accordion>
                </div>

                {{-- Always-visible save bar --}}
                <footer class="sticky bottom-0 flex justify-end gap-2 px-6 py-4 border-t border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-800 rounded-b-xl">
                    <flux:modal.close>
                        <flux:button size="sm" variant="ghost">Cancel</flux:button>
                    </flux:modal.close>

                    <flux:button size="sm" type="submit" variant="primary" x-on:click="$dispatch('bill-submitted')">
                        Save
                    </flux:button>
                </footer>
            </form>
        </div>

        @if ($summary)
            <x-series-scope-modal
                name="save-bill"
                heading="Save changes to {{ $bill->name }}"
                description="This bill repeats. Which bills should get these changes?"
                action="submit"
                confirm="Save"
                :$summary
            />

            <x-series-scope-modal
                name="delete-bill"
                heading="Delete {{ $bill->name }}?"
                description="This bill repeats. Which bills should be deleted?"
                action="delete"
                confirm="Delete"
                :$summary
                danger
                :warning="$bill->transaction ? 'The ' . Number::currency($bill->transaction->amount) . ' transaction linked to this bill will be deleted too.' : null"
            />
        @elseif ($bill)
            <flux:modal name="delete-bill" class="w-full max-w-sm">
                <div class="space-y-4">
                    <div>
                        <flux:heading size="lg">Delete {{ $bill->name }}?</flux:heading>

                        <flux:text class="mt-2">
                            This can't be undone.{{ $bill->transaction ? ' Its linked transaction will be deleted too.' : '' }}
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

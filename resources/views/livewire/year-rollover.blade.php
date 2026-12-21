@use('App\Actions\RollOverYear', 'RollOverYear')

<div>
    @if ($show)
        <flux:modal
            wire:model.self="show"
            name="year-rollover"
            :dismissible="false"
            class="p-0! md:w-3xl! max-w-[calc(100vw-2rem)]! max-h-[calc(100dvh-2rem)]!"
        >
            <div
                class="flex flex-col max-h-[calc(100dvh-2rem)]"
                x-data="{
                    step: 'ask',

                    get count() {
                        const chosen = (rows, on) => on ? Object.values(rows ?? {}).filter((row) => row.include).length : 0

                        return chosen(this.$wire.bills, this.$wire.roll_bills) + chosen(this.$wire.incomes, this.$wire.roll_income)
                    },
                }"
            >
                <div class="shrink-0 ps-6 pe-14 py-4 border-b border-zinc-200 dark:border-white/10">
                    @if (RollOverYear::isSimulated())
                        <flux:badge size="sm" color="amber" icon="beaker" class="mb-2">
                            Testing as of {{ RollOverYear::today()->format('M j, Y') }} (ROLLOVER_DATE)
                        </flux:badge>
                    @endif

                    <div x-show="step === 'ask'">
                        <flux:heading size="lg">Welcome to {{ $year }}</flux:heading>

                        <flux:text class="mt-1 text-sm">Roll over your recurring bills and income from {{ $year - 1 }}?</flux:text>
                    </div>

                    <div x-show="step === 'choose'" x-cloak>
                        <flux:heading size="lg">Choose what to roll over</flux:heading>

                        <flux:text class="mt-1 text-sm">
                            Each starts a new series through Dec 31, {{ $year }}. Your {{ $year - 1 }} records aren't changed.
                        </flux:text>
                    </div>
                </div>

                <div x-show="step === 'ask'" class="min-h-0 space-y-2 overflow-y-auto overscroll-contain px-6 py-4">
                    @if (count($bills))
                        <div
                            class="flex items-center gap-3 rounded-lg border border-zinc-200 dark:border-white/10 px-4 py-3 cursor-pointer select-none transition-colors hover:bg-zinc-50 dark:hover:bg-white/5"
                            x-on:click="if (! $event.target.closest('[data-flux-control]')) $wire.$set('roll_bills', ! $wire.roll_bills, false)"
                        >
                            <flux:icon.calendar-days class="shrink-0 text-zinc-400" />

                            <div class="flex-1 min-w-0">
                                <flux:heading>Roll over bills</flux:heading>

                                <flux:text class="text-sm">
                                    {{ trans_choice('{1} :count recurring bill|[2,*] :count recurring bills', count($bills)) }} from {{ $year - 1 }}
                                </flux:text>
                            </div>

                            <flux:switch wire:model="roll_bills" aria-label="Roll over bills" />
                        </div>
                    @endif

                    @if (count($incomes))
                        <div
                            class="flex items-center gap-3 rounded-lg border border-zinc-200 dark:border-white/10 px-4 py-3 cursor-pointer select-none transition-colors hover:bg-zinc-50 dark:hover:bg-white/5"
                            x-on:click="if (! $event.target.closest('[data-flux-control]')) $wire.$set('roll_income', ! $wire.roll_income, false)"
                        >
                            <flux:icon.banknotes class="shrink-0 text-zinc-400" />

                            <div class="flex-1 min-w-0">
                                <flux:heading>Roll over income</flux:heading>

                                <flux:text class="text-sm">
                                    {{ trans_choice('{1} :count recurring income source|[2,*] :count recurring income sources', count($incomes)) }} from {{ $year - 1 }}
                                </flux:text>
                            </div>

                            <flux:switch wire:model="roll_income" aria-label="Roll over income" />
                        </div>
                    @endif
                </div>

                <div x-show="step === 'choose'" x-cloak class="min-h-0 flex-1 space-y-6 overflow-y-auto overscroll-contain px-6 py-4">
                    @if (count($bills))
                        <div x-show="$wire.roll_bills">
                            <x-year-rollover-list heading="Bills" field="bills" noun="bill" plural="bills" :candidates="$this->billCandidates" :$year />
                        </div>
                    @endif

                    @if (count($incomes))
                        <div x-show="$wire.roll_income">
                            <x-year-rollover-list heading="Income" field="incomes" noun="payment" plural="payments" :candidates="$this->incomeCandidates" :$year />
                        </div>
                    @endif
                </div>

                <div class="shrink-0 px-6 py-4 border-t border-zinc-200 dark:border-white/10 flex flex-wrap items-center gap-2">
                    <flux:button size="sm" variant="outline" wire:click="skip">Skip {{ $year }}</flux:button>

                    <flux:button size="sm" variant="outline" wire:click="later">Remind me later</flux:button>

                    <flux:spacer />

                    <flux:button
                        size="sm"
                        variant="primary"
                        x-show="step === 'ask'"
                        x-on:click="step = 'choose'"
                        x-bind:disabled="! $wire.roll_bills && ! $wire.roll_income"
                    >
                        Next
                    </flux:button>

                    <flux:button size="sm" variant="ghost" icon="arrow-left" x-show="step === 'choose'" x-cloak x-on:click="step = 'ask'">
                        Back
                    </flux:button>

                    <flux:button
                        size="sm"
                        variant="primary"
                        x-show="step === 'choose'"
                        x-cloak
                        wire:click="rollOver"
                        x-bind:disabled="count === 0"
                    >
                        <span x-text="count === 1 ? 'Roll over 1 item' : `Roll over ${count} items`">Roll over</span>
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>

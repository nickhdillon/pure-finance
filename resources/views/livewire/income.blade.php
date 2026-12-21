<div x-data="incomeMonths(@js($today->toDateString()), @js($start_month))" class="space-y-4 w-full">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">
            Income
        </flux:heading>

        <flux:button
            icon="plus"
            variant="primary"
            size="sm"
            x-on:click="$dispatch('set-income-date', { date: defaultDate }); $flux.modal('income-form').show()"
        >
            Add
        </flux:button>
    </div>

    <section aria-label="Monthly income overview" class="grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3">
        <flux:card class="p-3 space-y-0.25">
            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Monthly total</p>
            <p class="text-lg font-semibold text-zinc-900 dark:text-white" x-text="money(summary.total)"></p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400" x-text="countLabel(summary.counts.total)"></p>
        </flux:card>

        {{-- With unplanned income this month, pending folds into Received so Unplanned can take its card. --}}
        <flux:card class="border-emerald-200! bg-emerald-50/50! p-3 dark:border-emerald-400/20! dark:bg-emerald-400/10! space-y-0.25">
            <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Received</p>
            <p
                class="text-lg font-semibold text-emerald-700 dark:text-emerald-200"
                x-text="money(hasUnplanned ? summary.received + summary.pending : summary.received)"
            ></p>
            <p
                class="text-xs text-emerald-700/75 dark:text-emerald-300/75"
                x-text="hasUnplanned && summary.pending
                    ? 'incl. ' + money(summary.pending) + ' pending'
                    : countLabel(hasUnplanned ? summary.counts.received + summary.counts.pending : summary.counts.received)"
            ></p>
        </flux:card>

        <flux:card x-show="! hasUnplanned" class="border-amber-200! bg-amber-50/50! p-3 dark:border-amber-400/20! dark:bg-amber-400/10! space-y-0.25">
            <p class="text-xs font-medium text-amber-700 dark:text-amber-300">Pending</p>
            <p class="text-lg font-semibold text-amber-700 dark:text-amber-200" x-text="money(summary.pending)"></p>
            <p class="text-xs text-amber-700/75 dark:text-amber-300/75" x-text="countLabel(summary.counts.pending)"></p>
        </flux:card>

        <flux:card x-show="hasUnplanned" x-cloak class="border-blue-200! bg-blue-50/50! p-3 dark:border-blue-400/20! dark:bg-blue-400/10! space-y-0.25">
            <p class="text-xs font-medium text-blue-700 dark:text-blue-300">Unplanned</p>
            <p class="text-lg font-semibold text-blue-700 dark:text-blue-200" x-text="money(summary.unplanned)"></p>
            <p class="text-xs text-blue-700/75 dark:text-blue-300/75" x-text="countLabel(summary.counts.unplanned)"></p>
        </flux:card>

        <flux:card class="p-3 space-y-0.25">
            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Upcoming</p>
            <p class="text-lg font-semibold text-zinc-900 dark:text-white" x-text="money(summary.upcoming)"></p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400" x-text="countLabel(summary.counts.upcoming)"></p>
        </flux:card>
    </section>

    <x-card>
        <x-slot:heading>
            <flux:heading class="text-xl">
                <p x-text="monthLabel" aria-live="polite"></p>
            </flux:heading>
        </x-slot:heading>

        <x-slot:button>
            <flux:button.group>
                <flux:button x-on:click="changeMonth(-1)" class="h-7! sm:h-8! px-1.5! sm:px-2!" variant="outline" size="sm" aria-label="Previous month">
                    <flux:icon.chevron-left icon-variant="outline" class="h-[14px] w-[14px] stroke-2" />
                </flux:button>

                <flux:button size="sm" x-on:click="goToToday" class="h-7! sm:h-8! px-2! sm:px-4!">
                    <span class="hidden sm:block">Today</span>
                    <flux:icon.calendar icon-variant="outline" class="sm:hidden h-4 w-4 stroke-2" />
                </flux:button>

                <flux:button x-on:click="changeMonth(1)" class="h-7! sm:h-8! px-1.5! sm:px-2!" variant="outline" size="sm" aria-label="Next month">
                    <flux:icon.chevron-right icon-variant="outline" class="h-[14px] w-[14px] stroke-2" />
                </flux:button>
            </flux:button.group>
        </x-slot:button>

        <x-slot:content>
            {{-- No divide-y here: hidden months would still pick up dividers. --}}
            <div>
                {{-- Each month is rendered once; switching months only changes which one shows. --}}
                @foreach ($blocks as $month => $block)
                    <x-income-groups
                        :$block
                        wire:key="income-month-{{ $month }}"
                        x-show="month === '{{ $month }}'"
                    />
                @endforeach

                <div
                    x-cloak
                    x-show="! $wire.summaries[month]"
                    class="p-8 text-center text-sm text-zinc-500 dark:text-zinc-400"
                >
                    No income this month
                </div>
            </div>
        </x-slot:content>
    </x-card>

    <livewire:income-form :income="$open_income" sync-url />
</div>

@script
    <script>
        Alpine.data('incomeMonths', (today, startMonth) => ({
            today,
            todayMonth: today.substring(0, 7),
            month: startMonth,

            changeMonth(offset) {
                const [year, month] = this.month.split('-').map(Number);
                const date = new Date(year, month - 1 + offset, 1);

                this.month = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
            },

            goToToday() {
                this.month = this.todayMonth;
            },

            get monthLabel() {
                const [year, month] = this.month.split('-').map(Number);

                return new Date(year, month - 1, 1).toLocaleDateString('default', { month: 'long', year: 'numeric' });
            },

            get summary() {
                return this.$wire.summaries[this.month] ?? {
                    total: 0, received: 0, pending: 0, upcoming: 0, unplanned: 0,
                    counts: { total: 0, received: 0, pending: 0, upcoming: 0, unplanned: 0 },
                };
            },

            get hasUnplanned() {
                return this.summary.counts.unplanned > 0;
            },

            countLabel(count) {
                return `${count} ${count === 1 ? 'payment' : 'payments'}`;
            },

            money(amount) {
                return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(amount);
            },

            // New income defaults to today, or the 1st of whichever month is showing.
            get defaultDate() {
                return this.month === this.todayMonth ? this.today : `${this.month}-01`;
            },
        }));
    </script>
@endscript

@props([
    'heading',
    'field',
    'candidates',
    'year',
    'noun',
    'plural',
])

@php
    // How often each series repeats, so the collapsed overview can count the year's occurrences.
    $cadences = $candidates->map(fn (array $candidate): array => match ($candidate['last']->frequency->value) {
        'weekly' => ['weeks' => 1],
        'bi_weekly' => ['weeks' => 2],
        'month' => ['months' => 1],
        'quarter' => ['months' => 3],
        'semi_annual' => ['months' => 6],
        'year' => ['months' => 12],
    });
@endphp

<section
    class="space-y-2"
    x-data="{
        open: true,
        cadences: @js($cadences),
        year: @js($year),
        noun: @js($noun),
        plural: @js($plural),

        // Occurrences from the chosen first date through Dec 31, as the rollover generates them.
        occurrences(date, cadence) {
            const [y, m, d] = (date ?? '').split('-').map(Number)

            if (y !== this.year || ! cadence) return 0

            if (cadence.months) return Math.floor((12 - m) / cadence.months) + 1

            const days = (Date.UTC(this.year, 11, 31) - Date.UTC(y, m - 1, d)) / 86400000

            return Math.floor(days / (7 * cadence.weeks)) + 1
        },

        get overview() {
            const rows = Object.entries(this.$wire.{{ $field }} ?? {})
            const selected = rows.filter(([id, row]) => row.include)

            if (! selected.length) return `None of ${rows.length} selected`

            let count = 0
            let total = 0

            for (const [id, row] of selected) {
                const times = this.occurrences(row.date, this.cadences[id])

                count += times
                total += times * (parseFloat(row.amount) || 0)
            }

            const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(total)

            return `${selected.length} of ${rows.length} selected · ${count} ${count === 1 ? this.noun : this.plural} · ${money} in ${this.year}`
        },

        get allSelected() {
            const rows = Object.values(this.$wire.{{ $field }} ?? {})

            return rows.length > 0 && rows.every((row) => row.include)
        },

        // Checks or unchecks every row in the browser, as clicking a row does, without a request.
        selectAll(include) {
            for (const id of Object.keys(this.$wire.{{ $field }} ?? {})) {
                this.$wire.$set(`{{ $field }}.${id}.include`, include, false)
            }
        },
    }"
>
    {{-- A row with an error is easy to miss in a collapsed section, so open it. --}}
    @if ($errors->has($field.'.*'))
        <span hidden x-init="open = true"></span>
    @endif

    <div class="flex items-center gap-2">
        <button
            type="button"
            class="group flex items-center gap-1.5 -ml-1 rounded-md px-1 py-0.5 hover:bg-zinc-100 dark:hover:bg-white/10"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open"
            aria-controls="rollover-{{ $field }}-rows"
        >
            <flux:icon.chevron-down variant="micro" class="text-zinc-400 transition-transform" x-bind:class="open || '-rotate-90'" />

            <flux:heading>{{ $heading }}</flux:heading>

            <span class="sr-only" x-text="open ? 'Collapse' : 'Expand'"></span>
        </button>

        <flux:button
            size="xs"
            variant="outline"
            x-on:click="selectAll(! allSelected)"
            x-bind:aria-label="allSelected ? 'Unselect all {{ mb_strtolower($heading) }}' : 'Select all {{ mb_strtolower($heading) }}'"
        >
            <span x-text="allSelected ? 'Unselect all' : 'Select all'">Select all</span>
        </flux:button>

        <flux:spacer />

        <flux:text class="hidden sm:block text-xs" x-show="open">Starts on · Amount</flux:text>
    </div>

    <button
        type="button"
        x-show="! open"
        x-cloak
        class="w-full rounded-lg border border-dashed border-zinc-300 dark:border-white/15 px-3 py-2.5 text-left text-sm text-zinc-600 dark:text-zinc-300 tabular-nums hover:bg-zinc-50 dark:hover:bg-white/5"
        x-on:click="open = true"
        x-text="overview"
    ></button>

    <div id="rollover-{{ $field }}-rows" x-show="open" x-collapse class="space-y-2">
        @foreach ($candidates as $id => $candidate)
            @php
                $last = $candidate['last'];
                $is_bill = $last instanceof \App\Models\Bill;
                $repeats = $is_bill ? 'Every '.mb_strtolower($last->frequency->label()) : $last->frequency->label();
            @endphp

            <div
                wire:key="rollover-{{ $field }}-{{ $id }}"
                class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_10rem_8rem] lg:grid-cols-[minmax(0,1fr)_12rem_10rem] items-start gap-x-3 gap-y-2 rounded-lg border border-zinc-200 dark:border-white/10 px-3 py-3 cursor-pointer transition-colors hover:bg-zinc-50 dark:hover:bg-white/5"
                {{-- Clicking anywhere on the card toggles it, except on the checkbox itself or the date and amount of an included row. A left-out row's fields ignore the pointer, so clicking them includes the row. --}}
                x-on:click="if (! $event.target.closest('[data-flux-control], [data-rollover-field]')) $wire.$set('{{ $field }}.{{ $id }}.include', ! $wire.{{ $field }}[{{ $id }}]?.include, false)"
            >
                <div class="min-w-0">
                    {{-- The checkbox shares the name's row so they're centered on each other; the lines below are indented to the name (checkbox 1.125rem + gap 0.75rem). --}}
                    <div class="flex items-center gap-3 min-w-0">
                        <flux:checkbox wire:model="{{ $field }}.{{ $id }}.include" :aria-label="'Roll over '.$last->name" class="mt-0!" />

                        <span class="truncate text-sm font-medium text-zinc-800 dark:text-white select-none">{{ $last->name }}</span>

                        @unless ($candidate['active'])
                            <flux:badge size="sm" color="zinc" class="-ml-1">Ended</flux:badge>
                        @endunless
                    </div>

                    <flux:text class="text-xs pl-[1.875rem]">
                        {{ $repeats }} · Last {{ $last->date->format('M j, Y') }}
                        @if ($last->account)
                            · {{ $last->account->name }}
                        @endif
                    </flux:text>

                    @if ($is_bill && $last->hasBreakdown())
                        <flux:text class="text-xs pl-[1.875rem]">Mortgage payment: a new amount changes only the principal.</flux:text>
                    @endif
                </div>

                <div
                    data-rollover-field
                    class="pl-[1.875rem] sm:pl-0 transition-opacity cursor-auto"
                    x-bind:class="$wire.{{ $field }}[{{ $id }}]?.include || 'opacity-40 pointer-events-none'"
                >
                    <flux:date-picker
                        size="sm"
                        wire:model="{{ $field }}.{{ $id }}.date"
                        :min="$year.'-01-01'"
                        :max="$year.'-12-31'"
                        :aria-label="'First '.$last->name.' date in '.$year"
                    />

                    <flux:error name="{{ $field }}.{{ $id }}.date" />
                </div>

                <div
                    data-rollover-field
                    class="pl-[1.875rem] sm:pl-0 transition-opacity cursor-auto"
                    x-bind:class="$wire.{{ $field }}[{{ $id }}]?.include || 'opacity-40 pointer-events-none'"
                >
                    <flux:input
                        size="sm"
                        type="number"
                        inputmode="decimal"
                        step="0.01"
                        icon="currency-dollar"
                        wire:model="{{ $field }}.{{ $id }}.amount"
                        :aria-label="$last->name.' amount'"
                    />

                    <flux:error name="{{ $field }}.{{ $id }}.amount" />
                </div>
            </div>
        @endforeach
    </div>
</section>

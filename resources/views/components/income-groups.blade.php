@use('App\Enums\IncomeType', 'IncomeType')

@props(['block'])

<div {{ $attributes->class('divide-y divide-zinc-200 dark:divide-zinc-700') }}>
    @foreach ($block['groups'] as $group)
        <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
            <p @class([
                'text-emerald-600 dark:text-emerald-400' => $group['type'] === IncomeType::EXPECTED,
                'text-blue-600 dark:text-blue-400' => $group['type'] === IncomeType::UNPLANNED,
                'text-sm px-3 py-2.5 font-semibold uppercase',
            ])>
                {{ $group['type']->label() }}
            </p>

            @foreach ($group['rows'] as $row)
                <button
                    type="button"
                    wire:key="income-{{ $row['income']->id }}"
                    x-on:click="$dispatch('load-income', { income_id: {{ $row['income']->id }} })"
                    class="flex w-full items-center justify-between gap-3 p-3 text-left duration-200 ease-in-out hover:bg-zinc-50/80 dark:hover:bg-zinc-700/50"
                >
                    <span class="min-w-0">
                        <span class="flex items-center gap-1.5">
                            <span class="truncate text-sm font-medium">{{ $row['income']->name }}</span>

                            @if ($row['status'] === 'received')
                                <flux:badge size="sm" color="emerald">Received</flux:badge>
                            @elseif ($row['status'] === 'pending')
                                <flux:badge size="sm" color="amber">Pending</flux:badge>
                            @elseif ($row['late'])
                                <flux:badge size="sm" color="red">Late</flux:badge>
                            @endif
                        </span>

                        <span class="mt-0.5 block truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $row['details'] }}
                        </span>
                    </span>

                    <span class="shrink-0 text-sm font-medium text-emerald-600 dark:text-emerald-400">
                        +${{ Number::format($row['income']->amount, 2) }}
                    </span>
                </button>
            @endforeach

            @if ($block['groups']->count() > 1)
                <div class="flex w-full items-center justify-between gap-2 bg-zinc-100/50 px-3 py-2.5 text-sm dark:bg-zinc-800">
                    <p class="font-medium">Total {{ $group['type']->label() }}:</p>

                    <p class="font-medium">${{ Number::format($group['total'], 2) }}</p>
                </div>
            @endif
        </div>
    @endforeach

    <div class="flex w-full items-center justify-between py-2.5 px-3 text-sm font-medium">
        <p>Total Income:</p>

        <p>${{ Number::format($block['total'], 2) }}</p>
    </div>
</div>

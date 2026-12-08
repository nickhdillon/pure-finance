@props([
    'name',
    'heading',
    'description',
    'action',
    'confirm',
    'summary',
    'danger' => false,
    'warning' => null,
])

<flux:modal :$name class="w-full max-w-sm">
    <div class="space-y-4">
        <div>
            <flux:heading size="lg">{{ $heading }}</flux:heading>

            <flux:text class="mt-2">{{ $description }}</flux:text>
        </div>

        <flux:radio.group wire:model="scope" variant="cards" class="flex-col">
            <flux:radio value="this" label="This bill only" :description="$summary['this']" />
            <flux:radio value="future" label="This and future bills" :description="$summary['future']" />
            <flux:radio value="all" label="All bills in the series" :description="$summary['all']" />
        </flux:radio.group>

        @if ($danger)
            <flux:text class="text-xs">Paid bills elsewhere in the series are kept.</flux:text>
        @endif

        @if ($warning)
            <flux:text class="text-xs text-red-600! dark:text-red-400!">{{ $warning }}</flux:text>
        @endif

        <div class="flex gap-2">
            <flux:spacer />

            <flux:modal.close>
                <flux:button size="sm" variant="ghost">Cancel</flux:button>
            </flux:modal.close>

            <flux:button
                size="sm"
                wire:click="{{ $action }}"
                x-on:click="$dispatch('bill-submitted')"
                :variant="$danger ? 'danger' : 'primary'"
            >
                {{ $confirm }}
            </flux:button>
        </div>
    </div>
</flux:modal>

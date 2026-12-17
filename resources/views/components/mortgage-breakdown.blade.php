<div
    x-data="{
        get principal() {
            const [amount, interest, escrow] = [this.$wire.amount, this.$wire.interest, this.$wire.escrow]
                .map(value => Number(value) || 0);

            return Math.round((amount - interest - escrow) * 100) / 100;
        },
        format(value) {
            return value.toLocaleString('en-US', { style: 'currency', currency: 'USD' });
        },
    }"
    {{ $attributes->class('rounded-lg border border-zinc-200 divide-y divide-zinc-200 dark:border-white/10 dark:divide-white/10') }}
>
    <div class="p-3">
        <flux:heading>Payment breakdown</flux:heading>
    </div>

    <div class="p-3">
        <div class="grid grid-cols-2 gap-3">
            @foreach (['interest' => 'Interest', 'escrow' => 'Escrow'] as $part => $label)
                <flux:field>
                    <flux:label :badge="$part === 'escrow' ? 'Optional' : null">{{ $label }}</flux:label>

                    <flux:input
                        icon="currency-dollar"
                        icon-variant="outline"
                        type="number"
                        inputmode="decimal"
                        placeholder="0.00"
                        step="0.01"
                        min="0"
                        wire:model="{{ $part }}"
                    />

                    <flux:error name="{{ $part }}" />
                </flux:field>
            @endforeach
        </div>

        <flux:text class="text-sm mt-2">
            Escrow is the taxes and insurance your lender collects. Leave it blank if they don't.
        </flux:text>
    </div>

    <div class="p-3 space-y-1">
        <div class="flex items-baseline justify-between gap-3">
            <flux:heading>Principal</flux:heading>

            <span
                class="font-medium text-sm text-zinc-800 dark:text-white"
                x-bind:class="principal < 0 && 'text-red-600! dark:text-red-400!'"
                x-text="format(principal)"
            ></span>
        </div>

        <flux:text class="text-sm">What's left of the amount. Only this part lowers what you owe.</flux:text>

        <flux:error name="principal" />
    </div>
</div>

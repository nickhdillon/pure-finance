<div>
    <x-card heading="{{ $month }} Income">
        <x-slot:button>
            <flux:modal.trigger name="income-form">
                <flux:button icon="plus" variant="primary" size="sm">
                    Add
                </flux:button>
            </flux:modal.trigger>
        </x-slot:button>

        <x-slot:content>
            @if ($block)
                <x-income-groups :$block />
            @else
                <div class="p-2.5 text-sm italic font-medium text-center text-zinc-800 whitespace-nowrap dark:text-zinc-200">
                    No income this month...
                </div>
            @endif
        </x-slot:content>
    </x-card>

    <livewire:income-form />
</div>

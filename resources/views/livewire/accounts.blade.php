<div x-on:transaction-deleted.window="$wire.$refresh">
    <x-card heading="Accounts">
        <x-slot:button>
            <div>
                <flux:modal.trigger name="add-account">
                    <flux:button icon="plus" variant="primary" size="sm">
                        Add
                    </flux:button>
                </flux:modal.trigger>

                @livewire('account-form')
            </div>
        </x-slot:button>
    
        <x-slot:content>
            <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($grouped_accounts as $group_name => $group)
                    <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        <p @class([
                            'text-emerald-600 dark:text-emerald-400' => $group_name === 'banking',
                            'text-red-600 dark:text-red-400' => $group_name === 'debt',
                            'text-blue-600 dark:text-blue-400' => $group_name === 'investment',
                            'text-sm px-3 py-2.5 font-semibold uppercase'
                        ])>
                            {{ $group_name }}
                        </p>

                        <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($group['accounts'] as $account)
                                <a href="{{ route('account-overview', $account) }}" wire:navigate
                                class="flex flex-col p-3 text-sm duration-200 ease-in-out hover:bg-zinc-50/80 dark:hover:bg-zinc-700/50">
                                    <p class="font-medium">{{ $account->name }}</p>

                                    <div class="w-full">
                                        @if ($account->transactions_count === 0)
                                            <x-balance :amount="$account->initial_balance" :debt="$account->type->isDebt()" />
                                        @else
                                            <div class="flex items-center justify-between">
                                                <span>
                                                    {{ $group_name === 'debt' ? 'Remaining' : 'Available' }}: 
                                                    <x-balance :amount="$account->balance" :debt="$account->type->isDebt()" />
                                                </span>

                                                <span>
                                                    Cleared: <x-balance :amount="$account->cleared_balance" :debt="$account->type->isDebt()" />
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                </a>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between py-2.5 px-3 gap-2 text-sm w-full bg-zinc-100/50 dark:bg-zinc-800">
                            <div class="flex flex-col sm:flex-row sm:space-x-1">
                                <p class="font-medium">
                                    {{ $group_name === 'debt' ? 'Remaining' : 'Available' }} Total:
                                </p>

                                <x-balance :amount="$group['available_total']" :debt="$group_name === 'debt'" />
                            </div>

                            <div class="flex flex-col sm:flex-row sm:space-x-1">
                                <p class="font-medium">Cleared Total:</p>
                                
                                <x-balance :amount="$group['cleared_total']" :debt="$group_name === 'debt'" class="text-right" />
                            </div>
                        </div>
                    </div>
                @empty
                    <div
                        class="p-2.5 text-sm italic font-medium text-center text-zinc-800 whitespace-nowrap dark:text-zinc-200">
                        No accounts found...
                    </div>
                @endforelse

                @if ($grouped_accounts)
                    <div class="flex items-center space-x-1 py-2.5 px-3 text-sm w-full">
                        <p class="font-medium">Net Worth:</p>

                        <p>${{ Number::format($net_worth ?? 0, 2) }}</p>
                    </div>
                @endif
            </div>
        </x-slot:content>
    </x-card>
</div>

<?php

declare(strict_types=1);

use App\Livewire\Bills;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Category;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $user = User::factory()->create();

    if (Category::count() === 0) {
        $categories = collect([
            'Personal Income',
            'Pets',
            'Shopping',
            'Travel',
            'Utilities',
        ]);

        $categories->each(function (string $name) use ($user): void {
            Category::factory()->for($user)->create([
                'name' => $name,
            ]);
        });
    }

    Account::factory()
        ->for($user)
        ->create();

    Bill::factory(10)
        ->for($user)
        ->create();

    $this->actingAs($user);
});

test('component can render', function () {
    livewire(Bills::class)
        ->assertHasNoErrors();
});

test('list is the default view and calendar view is stored in the url', function () {
    livewire(Bills::class)
        ->assertSet('view', 'list')
        ->set('view', 'calendar')
        ->assertSet('view', 'calendar')
        ->assertHasNoErrors();

    Livewire::withQueryParams(['view' => 'calendar'])
        ->test(Bills::class)
        ->assertSet('view', 'calendar');
});

test('list view groups bills by date and shows their total', function () {
    $user = auth()->user();

    $user->bills()->delete();

    Bill::factory()->for($user)->create([
        'name' => 'Internet',
        'amount' => 75.25,
        'date' => '2026-09-10',
        'paid' => false,
    ]);

    Bill::factory()->for($user)->create([
        'name' => 'Electricity',
        'amount' => 124.75,
        'date' => '2026-09-10',
        'paid' => true,
    ]);

    livewire(Bills::class, ['view' => 'list'])
        ->assertSee('Thursday, September 10, 2026')
        ->assertSee('Internet')
        ->assertSee('Electricity')
        ->assertSee('Today')
        ->assertSee('$200.00')
        ->assertSeeHtml('flex flex-col gap-2')
        ->assertSeeHtml('grow min-h-0 overflow-y-auto')
        ->assertSeeHtml('shrink-0 flex items-center justify-between')
        ->assertSeeHtml('bg-zinc-400/25')
        ->assertSeeHtml('bg-amber-400/25')
        ->assertHasNoErrors();
});

test('a bill in the url opens in the form', function () {
    $bill = auth()->user()->bills()->orderBy('date')->orderBy('name')->first();

    $last_bill = auth()->user()->bills()->orderByDesc('date')->orderByDesc('name')->first();

    // The page loops over bills with a $bill variable, so make sure the form gets the one from the URL.
    $this->get(route('bills', $bill))
        ->assertOk()
        ->assertSee('bill-actions-' . $bill->id)
        ->assertDontSee('bill-actions-' . $last_bill->id);
});

test('another user\'s bill in the url is forbidden', function () {
    $other_bill = Bill::factory()->for(User::factory())->create();

    $this->get(route('bills', $other_bill))->assertForbidden();
});

<?php

declare(strict_types=1);

use App\Models\Tag;
use App\Models\User;
use App\Models\Report;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Livewire\ReportForm;
use App\Enums\TransactionType;
use Prism\Prism\Facades\Prism;
use function Pest\Livewire\livewire;
use Prism\Prism\Testing\TextResponseFake;

beforeEach(function () {
    $this->actingAs(
        User::factory()
            ->has(Account::factory())
            ->has(Report::factory())
            ->has(Tag::factory(5))
            ->create()
    );
});

it('can create a new report', function () {
    $fake_response = TextResponseFake::make()
        ->withText('Hello, I am OpenAI!');

    Prism::fake([$fake_response]);

    $now = now();

    $user = auth()->user();
    $account = $user->accounts()->first();
    $category = Category::factory()->for($user)->create();
    $tag = $user->tags()->first();

    Transaction::factory(10)
        ->for($account)
        ->hasAttached($tag)
        ->create([
            'category_id' => $category->id,
            'type' => TransactionType::DEBIT,
            'payee' => 'Test Payee',
            'date' => (clone ($now)->subWeek())->format('Y-m-d')
        ]);

    livewire(ReportForm::class)
        ->set('name', 'Test name')
        ->set('account_id', $account->id)
        ->set('type', TransactionType::DEBIT)
        ->set('payees', ['Test Payee'])
        ->set('category_id', $category->id)
        ->set('tag_id', $tag->id)
        ->set('date_range', [
            'start' => (clone $now)->subMonth(),
            'end' => $now
        ])
        ->call('submit')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('report_transactions', 10);
});

test('component can render', function () {
    livewire(ReportForm::class)
        ->assertHasNoErrors();
});

<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Account;
use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Livewire\ReportForm;
use App\Livewire\SavingsGoalForm;
use App\Livewire\TransactionForm;
use App\Enums\TransactionType;
use Livewire\Livewire;

beforeEach(function () {
    $user = User::factory()
        ->has(Category::factory())
        ->create();

    Account::factory()
        ->for($user)
        ->has(Transaction::factory())
        ->create();

    $this->actingAs($user);

    $this->transaction = $user->transactions()->first();
    $this->account = $this->transaction->account;
});

it('cancels back to the page the transaction was opened from', function (string $from) {
    $from = route($from);

    $this->withHeader('referer', $from)
        ->get(route('edit-transaction', $this->transaction))
        ->assertOk()
        ->assertSee('href="' . $from . '"', escape: false);
})->with(['transactions', 'bills', 'dashboard']);

it('keeps the query string of the previous page', function () {
    $from = route('account-overview', $this->account) . '?page=3';

    $this->withHeader('referer', $from)
        ->get(route('edit-transaction', $this->transaction))
        ->assertSee('href="' . e($from) . '"', escape: false);
});

it('falls back to the account page when there is no previous page', function () {
    $this->get(route('edit-transaction', $this->transaction))
        ->assertSee('href="' . route('account-overview', $this->account) . '"', escape: false);
});

it('ignores a previous page on another site', function () {
    $this->withHeader('referer', 'https://example.com/elsewhere')
        ->get(route('edit-transaction', $this->transaction))
        ->assertDontSee('example.com')
        ->assertSee('href="' . route('account-overview', $this->account) . '"', escape: false);
});

it('ignores the form itself as the previous page', function () {
    $this->withHeader('referer', route('edit-transaction', $this->transaction))
        ->get(route('edit-transaction', $this->transaction))
        ->assertSee('href="' . route('account-overview', $this->account) . '"', escape: false);
});

it('falls back to all transactions when creating without an account', function () {
    $this->get(route('create-transaction'))
        ->assertSee('href="' . route('transactions') . '"', escape: false);
});

it('cannot have its previous page tampered with', function () {
    Livewire::test(TransactionForm::class)
        ->set('previous_url', 'https://example.com');
})->throws(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

it('still returns to the previous page after creating another transaction', function () {
    $from = route('transactions');

    Livewire::withHeaders(['referer' => $from])
        ->test(TransactionForm::class)
        ->assertSet('previous_url', $from)
        ->set('account_id', $this->account->id)
        ->set('payee', 'Test payee')
        ->set('type', TransactionType::DEPOSIT)
        ->set('amount', 100)
        ->set('category_id', Category::first()->id)
        ->set('date', now('America/Chicago'))
        ->set('status', true)
        ->set('create_another', true)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertSet('previous_url', $from)
        ->assertSeeHtml('href="' . $from . '"');
});

it('cancels a new savings goal back to the goals list by default', function () {
    $this->get(route('create-savings-goal'))
        ->assertSee('href="' . route('savings-goals') . '"', escape: false);
});

it('cancels a savings goal edit back to where it was opened from', function () {
    $goal = SavingsGoal::factory()->for($this->account)->create();

    $this->get(route('edit-savings-goal', $goal))
        ->assertSee('href="' . route('savings-goal-view', $goal) . '"', escape: false);

    $this->withHeader('referer', route('savings-goals'))
        ->get(route('edit-savings-goal', $goal))
        ->assertSee('href="' . route('savings-goals') . '"', escape: false);
});

it('cancels a report back to where it was opened from', function () {
    Livewire::test(ReportForm::class)
        ->assertSeeHtml('href="' . route('reports') . '"');

    Livewire::withHeaders(['referer' => route('dashboard')])
        ->test(ReportForm::class)
        ->assertSeeHtml('href="' . route('dashboard') . '"');
});

it('returns to the previous page after saving a transaction edit', function () {
    $from = route('bills') . '?month=3';

    Livewire::withHeaders(['referer' => $from])
        ->test(TransactionForm::class, ['transaction' => $this->transaction])
        ->set('payee', 'Updated payee')
        ->set('type', TransactionType::DEPOSIT)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect($from);
});

it('returns to the account page after saving a transaction edit with no previous page', function () {
    Livewire::test(TransactionForm::class, ['transaction' => $this->transaction])
        ->set('payee', 'Updated payee')
        ->set('type', TransactionType::DEPOSIT)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('account-overview', $this->account));
});

it('still goes to the account page after creating a transaction', function () {
    Livewire::withHeaders(['referer' => route('transactions')])
        ->test(TransactionForm::class)
        ->set('account_id', $this->account->id)
        ->set('payee', 'Test payee')
        ->set('type', TransactionType::DEPOSIT)
        ->set('amount', 100)
        ->set('category_id', Category::first()->id)
        ->set('date', now('America/Chicago'))
        ->set('status', true)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('account-overview', $this->account));
});

it('returns to the previous page after saving a savings goal edit', function () {
    $goal = SavingsGoal::factory()->for($this->account)->create();

    Livewire::withHeaders(['referer' => route('savings-goals')])
        ->test(SavingsGoalForm::class, ['savings_goal' => $goal])
        ->set('name', 'Updated goal')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('savings-goals'));
});

it('returns to the goal page after saving a savings goal edit with no previous page', function () {
    $goal = SavingsGoal::factory()->for($this->account)->create();

    Livewire::test(SavingsGoalForm::class, ['savings_goal' => $goal])
        ->set('name', 'Updated goal')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('savings-goal-view', $goal));
});

it('still goes to the goals list after creating a savings goal', function () {
    Livewire::withHeaders(['referer' => route('dashboard')])
        ->test(SavingsGoalForm::class)
        ->set('account_id', $this->account->id)
        ->set('name', 'New goal')
        ->set('goal_amount', 1000)
        ->set('monthly_contribution', 100)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('savings-goals'));
});

it('returns to the previous page after deleting a transaction', function () {
    $from = route('transactions');

    Livewire::withHeaders(['referer' => $from])
        ->test(TransactionForm::class, ['transaction' => $this->transaction])
        ->call('delete', $this->transaction->id)
        ->assertRedirect($from);

    expect(Transaction::find($this->transaction->id))->toBeNull();
});

it('returns to the account page after deleting a transaction with no previous page', function () {
    Livewire::test(TransactionForm::class, ['transaction' => $this->transaction])
        ->call('delete', $this->transaction->id)
        ->assertRedirect(route('account-overview', $this->account));
});

it('cannot delete another user\'s transaction', function () {
    $other = Account::factory()
        ->for(User::factory())
        ->has(Transaction::factory())
        ->create()
        ->transactions()
        ->first();

    Livewire::test(TransactionForm::class)
        ->call('delete', $other->id)
        ->assertForbidden();

    expect(Transaction::find($other->id))->not->toBeNull();
});

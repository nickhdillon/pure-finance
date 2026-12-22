<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Account;
use App\Models\Category;
use App\Enums\AccountType;
use App\Livewire\AccountForm;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Livewire\AccountOverview;
use App\Livewire\TransactionForm;
use App\Livewire\TransactionTable;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->category = Category::factory()->for($this->user)->create(['name' => 'Payments']);

    $this->checking = Account::factory()->for($this->user)->create([
        'type' => AccountType::CHECKING,
        'name' => 'Checking',
        'initial_balance' => 2000,
    ]);

    $this->savings = Account::factory()->for($this->user)->create([
        'type' => AccountType::SAVINGS,
        'name' => 'Savings',
        'initial_balance' => 0,
    ]);

    $this->card = Account::factory()->for($this->user)->create([
        'type' => AccountType::CREDIT_CARD,
        'name' => 'Visa',
        'initial_balance' => 500,
    ]);
});

function debtPaymentForm(Account $from): \Livewire\Features\SupportTesting\Testable
{
    return livewire(TransactionForm::class, ['account' => $from])
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->set('amount', 200)
        ->set('category_id', test()->category->id)
        ->set('date', now('America/Chicago')->subDay())
        ->set('status', true);
}

it('records a debt payment as a transfer that pays down the card', function () {
    debtPaymentForm($this->checking)
        ->set('transfer_to', $this->card->id)
        ->assertSet('payee', 'Visa')
        ->call('submit')
        ->assertHasNoErrors();

    $payment = $this->checking->transactions()->sole();

    expect($payment->type)->toBe(TransactionType::DEBT_PAYMENT)
        ->and($this->card->transactions()->sole()->type)->toBe(TransactionType::CREDIT)
        ->and($this->checking->fresh()->balance)->toEqual(1800)
        ->and($this->card->fresh()->balance)->toEqual(300);
});

it('only offers credit cards and loans to pay', function () {
    $loan = Account::factory()->for($this->user)->create(['type' => AccountType::LOAN, 'name' => 'Car Loan']);

    $form = debtPaymentForm($this->checking);

    expect($form->instance()->transferAccounts()->pluck('id')->all())
        ->toEqualCanonicalizing([$this->card->id, $loan->id]);

    $form->set('type', TransactionType::TRANSFER);

    expect($form->instance()->transferAccounts()->pluck('id')->all())
        ->toEqualCanonicalizing([$this->savings->id, $this->card->id, $loan->id]);
});

it('rejects a debt payment to an account that is not a debt', function () {
    debtPaymentForm($this->checking)
        ->set('transfer_to', $this->savings->id)
        ->call('submit')
        ->assertHasErrors(['transfer_to' => 'exists']);
});

it('requires an account to pay', function () {
    debtPaymentForm($this->checking)
        ->call('submit')
        ->assertHasErrors(['transfer_to' => 'required'])
        ->assertSee('Choose the credit card or loan you are paying.');
});

it('clears the transfer account when switching to a type that does not use one', function () {
    livewire(TransactionForm::class, ['account' => $this->checking])
        ->set('type', TransactionType::TRANSFER)
        ->set('transfer_to', $this->savings->id)
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->assertSet('transfer_to', null)
        ->set('transfer_to', $this->card->id)
        ->set('type', TransactionType::DEBIT)
        ->assertSet('transfer_to', null)
        ->assertSet('payee', '');
});

it('shows an existing debt payment as a debt payment when editing', function () {
    debtPaymentForm($this->checking)
        ->set('transfer_to', $this->card->id)
        ->call('submit');

    livewire(TransactionForm::class, ['transaction' => $this->checking->transactions()->sole()])
        ->assertSet('type', TransactionType::DEBT_PAYMENT)
        ->assertSee('Pay To');
});

it('suggests a debt payment when entering a credit on a credit card', function () {
    livewire(TransactionForm::class, ['account' => $this->card])
        ->set('type', TransactionType::CREDIT)
        ->assertSee('Paying this off from one of your accounts?');

    livewire(TransactionForm::class, ['account' => $this->checking])
        ->set('type', TransactionType::CREDIT)
        ->assertDontSee('Paying this off from one of your accounts?');
});

it('labels debt payments in the transactions table', function () {
    Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::DEBT_PAYMENT,
        'transfer_to' => $this->card->id,
        'payee' => 'Visa',
    ]);

    Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::TRANSFER,
        'transfer_to' => $this->savings->id,
        'payee' => 'Savings',
    ]);

    livewire(TransactionTable::class, ['account' => $this->checking])
        ->assertSee('Debt Payment')
        ->assertSee('Transfer');
});

it('leaves future-dated cleared transactions out of the cleared balance', function () {
    Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::DEBIT,
        'amount' => 100,
        'date' => now('America/Chicago')->subDay()->toDateString(),
        'status' => true,
        'transfer_to' => null,
    ]);

    Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::DEBIT,
        'amount' => 250,
        'date' => now('America/Chicago')->addWeek()->toDateString(),
        'status' => true,
        'transfer_to' => null,
    ]);

    livewire(AccountOverview::class, ['account' => $this->checking])
        ->assertSet('account.cleared_balance', 1900.0);
});

it('shows initial balance validation errors on the account form', function () {
    livewire(AccountForm::class)
        ->set('name', 'Visa 2')
        ->set('type', AccountType::CREDIT_CARD)
        ->set('initial_balance', 10.123)
        ->call('submit')
        ->assertHasErrors(['initial_balance'])
        ->assertSee('initial balance field must have');
});

it('does not allow a negative starting balance on a debt account', function () {
    livewire(AccountForm::class)
        ->set('name', 'Visa 2')
        ->set('type', AccountType::CREDIT_CARD)
        ->set('initial_balance', -500)
        ->call('submit')
        ->assertHasErrors(['initial_balance' => 'min']);
});

it('converts existing transfers into debts to debt payments when migrating', function () {
    $to_card = Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::TRANSFER,
        'transfer_to' => $this->card->id,
    ]);

    $to_savings = Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::TRANSFER,
        'transfer_to' => $this->savings->id,
    ]);

    $migration = require database_path('migrations/2026_12_08_000001_convert_debt_transfers_to_debt_payments.php');

    $migration->up();

    expect($to_card->fresh()->type)->toBe(TransactionType::DEBT_PAYMENT)
        ->and($to_savings->fresh()->type)->toBe(TransactionType::TRANSFER);

    $migration->down();

    expect($to_card->fresh()->type)->toBe(TransactionType::TRANSFER);
});

it('labels the to-account field for the type', function () {
    livewire(TransactionForm::class, ['account' => $this->checking])
        ->set('type', TransactionType::TRANSFER)
        ->assertSeeText('Transfer To')
        ->assertDontSeeText('Pay To')
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->assertSeeText('Pay To')
        ->assertDontSeeText('Transfer To');
});

it('restores the card balance when a debt payment is deleted', function () {
    debtPaymentForm($this->checking)
        ->set('transfer_to', $this->card->id)
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->card->fresh()->balance)->toEqual(300);

    $this->checking->transactions()->sole()->delete();

    expect($this->card->transactions()->count())->toBe(0)
        ->and($this->card->fresh()->balance)->toEqual(500)
        ->and($this->checking->fresh()->balance)->toEqual(2000);
});

it('moves the matching credit when the account being paid changes', function () {
    $amex = Account::factory()->for($this->user)->create([
        'type' => AccountType::CREDIT_CARD,
        'name' => 'Amex',
        'initial_balance' => 800,
    ]);

    debtPaymentForm($this->checking)
        ->set('transfer_to', $this->card->id)
        ->call('submit');

    expect($this->card->fresh()->balance)->toEqual(300);

    livewire(TransactionForm::class, ['transaction' => $this->checking->transactions()->sole()])
        ->set('transfer_to', $amex->id)
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->card->transactions()->count())->toBe(0)
        ->and($this->card->fresh()->balance)->toEqual(500)
        ->and($amex->transactions()->sole()->type)->toBe(TransactionType::CREDIT)
        ->and($amex->fresh()->balance)->toEqual(600)
        ->and($this->checking->fresh()->balance)->toEqual(1800);
});

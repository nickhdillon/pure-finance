<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Account;
use App\Livewire\Accounts;
use App\Enums\AccountType;
use App\Models\Transaction;
use App\Actions\CreateTransfer;
use App\Enums\TransactionType;
use App\Livewire\AccountOverview;
use App\Livewire\NetWorthHistory;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->checking = Account::factory()->for($this->user)->create([
        'type' => AccountType::CHECKING,
        'initial_balance' => 2000,
    ]);

    $this->card = Account::factory()->for($this->user)->create([
        'type' => AccountType::CREDIT_CARD,
        'initial_balance' => 0,
    ]);
});

function addTransaction(Account $account, TransactionType $type, float $amount): Transaction
{
    return Transaction::factory()->for($account)->create([
        'type' => $type,
        'amount' => $amount,
        'date' => now('America/Chicago')->subDay()->toDateString(),
        'status' => true,
        'transfer_to' => null,
        'is_recurring' => false,
    ]);
}

it('adds credit card purchases to the amount owed', function () {
    addTransaction($this->card, TransactionType::DEBIT, 300);
    addTransaction($this->card, TransactionType::DEBIT, 200);

    expect($this->card->fresh()->balance)->toEqual(500);
});

it('pays down a credit card when paid from checking', function () {
    addTransaction($this->card, TransactionType::DEBIT, 500);

    $payment = Transaction::factory()->for($this->checking)->create([
        'type' => TransactionType::TRANSFER,
        'transfer_to' => $this->card->id,
        'amount' => 150,
        'date' => now('America/Chicago')->subDay()->toDateString(),
        'status' => true,
        'is_recurring' => false,
    ]);

    app(CreateTransfer::class)->handle($this->card, $payment);

    expect($this->card->fresh()->balance)->toEqual(350)
        ->and($this->checking->fresh()->balance)->toEqual(1850);
});

it('pays down a loan with a payment', function () {
    $loan = Account::factory()->for($this->user)->create([
        'type' => AccountType::LOAN,
        'initial_balance' => 10000,
    ]);

    addTransaction($loan, TransactionType::CREDIT, 400);

    expect($loan->fresh()->balance)->toEqual(9600);
});

it('subtracts credit card debt from net worth on the accounts page', function () {
    addTransaction($this->card, TransactionType::DEBIT, 500);

    livewire(Accounts::class)
        ->assertViewHas('net_worth', fn (float $net_worth): bool => $net_worth === 1500.0)
        ->assertSee('Net Worth:')
        ->assertSee('$1,500.00');
});

it('shows money still owed in red and a paid-off debt in the normal color', function () {
    addTransaction($this->card, TransactionType::DEBIT, 500);

    livewire(AccountOverview::class, ['account' => $this->card])
        ->assertSeeHtmlInOrder(['text-red-600 dark:text-red-400', '$500.00']);

    addTransaction($this->card, TransactionType::CREDIT, 500);

    livewire(AccountOverview::class, ['account' => $this->card->fresh()])
        ->assertDontSeeHtml('text-red-600');
});

it('subtracts credit card debt from the net worth chart', function () {
    addTransaction($this->card, TransactionType::DEBIT, 500);

    livewire(NetWorthHistory::class)
        ->assertViewHas('net_worth', 1500.0);
});

it('shows the cleared amount owed on the credit card page', function () {
    addTransaction($this->card, TransactionType::DEBIT, 500);

    livewire(AccountOverview::class, ['account' => $this->card])
        ->assertSet('account.cleared_balance', 500.0);
});

it('recalculates existing debt balances when migrating', function () {
    addTransaction($this->card, TransactionType::DEBIT, 500);

    // Simulate a balance saved by the old calculation.
    Account::whereKey($this->card->id)->update(['balance' => -500]);
    Account::whereKey($this->checking->id)->update(['balance' => 123]);

    (require database_path('migrations/2026_12_08_000000_recalculate_debt_account_balances.php'))->up();

    expect($this->card->fresh()->balance)->toEqual(500)
        ->and($this->checking->fresh()->balance)->toEqual(123);
});

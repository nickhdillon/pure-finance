<?php

declare(strict_types=1);

use App\Models\Bill;
use App\Models\User;
use App\Models\Account;
use App\Models\Category;
use App\Enums\AccountType;
use App\Livewire\BillForm;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Livewire\TransactionForm;
use App\Enums\RecurringFrequency;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->withoutDefer();

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->category = Category::factory()->for($this->user)->create(['name' => 'Mortgage']);

    $this->checking = Account::factory()->for($this->user)->create([
        'type' => AccountType::CHECKING,
        'name' => 'Checking',
        'initial_balance' => 5000,
    ]);

    $this->mortgage = Account::factory()->for($this->user)->create([
        'type' => AccountType::MORTGAGE,
        'name' => 'Home loan',
        'initial_balance' => 250000,
    ]);

    $this->paymentForm = fn () => livewire(TransactionForm::class, ['account' => $this->checking])
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->set('transfer_to', $this->mortgage->id)
        ->set('category_id', $this->category->id)
        ->set('date', now('America/Chicago')->subDay())
        ->set('status', true);
});

describe('paying a mortgage bill', function () {
    beforeEach(function () {
        livewire(BillForm::class)
            ->set('name', 'Mortgage')
            ->set('type', TransactionType::DEBT_PAYMENT)
            ->set('account_id', $this->checking->id)
            ->set('transfer_to', $this->mortgage->id)
            ->set('category_id', $this->category->id)
            ->set('date', now('America/Chicago')->subDay())
            ->set('frequency', RecurringFrequency::ONE_TIME)
            ->set(['amount' => 2050, 'interest' => 700, 'escrow' => 350])
            ->call('submit')
            ->assertHasNoErrors();

        livewire(BillForm::class)
            ->call('loadBill', Bill::sole()->id)
            ->call('changePaidStatus', create_related_transaction: true, cleared: true);
    });

    it('takes the full payment from checking', function () {
        expect($this->checking->transactions()->sole())
            ->type->toBe(TransactionType::DEBT_PAYMENT)
            ->amount->toEqual(2050)
            ->principal->toBe(1000.0)
            ->interest->toBe(700.0)
            ->escrow->toBe(350.0)
            ->and($this->checking->fresh()->balance)->toEqual(2950);
    });

    it('only pays the principal off the mortgage', function () {
        expect($this->mortgage->transactions()->sole())
            ->type->toBe(TransactionType::CREDIT)
            ->amount->toEqual(1000)
            ->principal->toBeNull()
            ->and($this->mortgage->fresh()->balance)->toEqual(249000);
    });

    it('puts the mortgage back when the bill is marked unpaid', function () {
        livewire(BillForm::class)
            ->call('loadBill', Bill::sole()->id)
            ->call('changePaidStatus');

        expect(Transaction::count())->toBe(0)
            ->and($this->mortgage->fresh()->balance)->toEqual(250000);
    });
});

it('only pays the principal off the mortgage from a transaction', function () {
    ($this->paymentForm)()
        ->set(['amount' => 1700, 'interest' => 700])
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->checking->transactions()->sole())
        ->amount->toEqual(1700)
        ->principal->toBe(1000.0)
        ->escrow->toBeNull()
        ->and($this->mortgage->transactions()->sole()->amount)->toEqual(1000)
        ->and($this->checking->fresh()->balance)->toEqual(3300)
        ->and($this->mortgage->fresh()->balance)->toEqual(249000);
});

it('requires the breakdown on a mortgage payment transaction', function () {
    ($this->paymentForm)()
        ->set('amount', 1700)
        ->call('submit')
        ->assertHasErrors(['interest' => 'required'])
        ->assertHasNoErrors(['escrow']);

    expect(Transaction::count())->toBe(0);
});

it('moves the mortgage credit when the interest is edited', function () {
    ($this->paymentForm)()
        ->set(['amount' => 1700, 'interest' => 700])
        ->call('submit');

    livewire(TransactionForm::class, ['transaction' => $this->checking->transactions()->sole()])
        ->assertSet('principal', 1000.0)
        ->assertSet('escrow', null)
        ->set('interest', 600)
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->mortgage->transactions()->sole()->amount)->toEqual(1100)
        ->and($this->mortgage->fresh()->balance)->toEqual(248900)
        ->and($this->checking->fresh()->balance)->toEqual(3300);
});

it('only pays the principal off on every recurring payment', function () {
    ($this->paymentForm)()
        ->set(['amount' => 1700, 'interest' => 700])
        ->set('date', now('America/Chicago')->subMonthsNoOverflow(3))
        ->set('is_recurring', true)
        ->set('frequency', RecurringFrequency::MONTHLY)
        ->set('recurring_end', now('America/Chicago')->subDay())
        ->call('submit')
        ->assertHasNoErrors();

    $payments = $this->checking->transactions()->get();
    $credits = $this->mortgage->transactions()->get();

    expect($payments->count())->toBeGreaterThan(1)
        ->and($payments->pluck('principal')->unique()->all())->toBe([1000.0])
        ->and($credits)->toHaveCount($payments->count())
        ->and($credits->pluck('amount')->unique()->values()->all())->toEqual([1000]);
});

it('still pays the full amount off other loans', function () {
    $car_loan = Account::factory()->for($this->user)->create(['type' => AccountType::LOAN, 'initial_balance' => 10000]);

    ($this->paymentForm)()
        ->set('transfer_to', $car_loan->id)
        ->set('amount', 400)
        ->set('interest', 100)
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->checking->transactions()->sole()->principal)->toBeNull()
        ->and($car_loan->fresh()->balance)->toEqual(9600);
});

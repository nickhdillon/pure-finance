<?php

declare(strict_types=1);

use App\Models\Bill;
use App\Models\User;
use App\Models\Account;
use App\Models\Category;
use App\Enums\AccountType;
use App\Livewire\BillForm;
use App\Enums\TransactionType;
use App\Enums\RecurringFrequency;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->withoutDefer();

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->checking = Account::factory()->for($this->user)->create(['type' => AccountType::CHECKING, 'name' => 'Checking']);
    $this->mortgage = Account::factory()->for($this->user)->create(['type' => AccountType::MORTGAGE, 'name' => 'Home loan']);
    $this->car_loan = Account::factory()->for($this->user)->create(['type' => AccountType::LOAN, 'name' => 'Car loan']);
    $this->category = Category::factory()->for($this->user)->create();

    $this->mortgageForm = fn (array $values = []) => livewire(BillForm::class)
        ->set('name', 'Mortgage')
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->set('account_id', $this->checking->id)
        ->set('transfer_to', $this->mortgage->id)
        ->set('category_id', $this->category->id)
        ->set('amount', 1)
        ->set('date', now('America/Chicago')->startOfMonth())
        ->set('frequency', RecurringFrequency::ONE_TIME)
        ->set($values);
});

it('treats mortgage accounts as debt', function () {
    expect(AccountType::MORTGAGE->isDebt())->toBeTrue();
});

it('works out the principal as what is left after interest', function () {
    ($this->mortgageForm)(['amount' => 2000.75, 'interest' => 800.25])
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::sole())
        ->principal->toBe(1200.50)
        ->interest->toBe(800.25)
        ->escrow->toBeNull()
        ->amount->toEqual(2000.75)
        ->hasBreakdown()->toBeTrue()
        ->hasEscrow()->toBeFalse();
});

it('takes escrow out of the principal', function () {
    ($this->mortgageForm)(['amount' => 2050, 'interest' => 700, 'escrow' => 350])
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::sole())
        ->principal->toBe(1000.0)
        ->interest->toBe(700.0)
        ->escrow->toBe(350.0)
        ->amount->toEqual(2050)
        ->hasEscrow()->toBeTrue();
});

it('puts anything extra toward the principal', function () {
    ($this->mortgageForm)(['amount' => 2250, 'interest' => 700, 'escrow' => 350])
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::sole())->principal->toBe(1200.0)->amount->toEqual(2250);
});

it('requires interest on a mortgage payment', function () {
    ($this->mortgageForm)(['amount' => 2000, 'interest' => null])
        ->call('submit')
        ->assertHasErrors(['interest' => 'required'])
        ->assertHasNoErrors(['principal', 'escrow']);

    expect(Bill::count())->toBe(0);
});

it('leaves escrow out when it is blank', function (mixed $blank) {
    ($this->mortgageForm)(['amount' => 1700, 'interest' => 700, 'escrow' => $blank])
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::sole())
        ->escrow->toBeNull()
        ->principal->toBe(1000.0)
        ->hasEscrow()->toBeFalse();
})->with(['empty string' => '', 'null' => null]);

it('rejects negative escrow', function () {
    ($this->mortgageForm)(['amount' => 2050, 'interest' => 700, 'escrow' => -5])
        ->call('submit')
        ->assertHasErrors(['escrow' => 'min']);
});

it('rejects interest and escrow that add up to more than the amount', function () {
    ($this->mortgageForm)(['amount' => 900, 'interest' => 700, 'escrow' => 350])
        ->call('submit')
        ->assertHasErrors(['principal' => 'min'])
        ->assertSee('Interest and escrow add up to more than the amount.');

    expect(Bill::count())->toBe(0);
});

it('rejects negative parts', function () {
    ($this->mortgageForm)(['amount' => 2000, 'interest' => -5])
        ->call('submit')
        ->assertHasErrors(['interest' => 'min']);
});

it('ignores the breakdown on bills that do not pay a mortgage', function (string $type, ?string $transfer_to) {
    ($this->mortgageForm)(['interest' => -5, 'escrow' => -5])
        ->set('type', TransactionType::from($type))
        ->set('transfer_to', $transfer_to ? $this->{$transfer_to}->id : null)
        ->set('amount', 350)
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::sole())
        ->amount->toEqual(350)
        ->principal->toBeNull()
        ->interest->toBeNull()
        ->escrow->toBeNull();
})->with([
    'debt payment to another loan' => ['debt_payment', 'car_loan'],
    'ordinary debit' => ['debit', null],
]);

it('copies the breakdown to every bill in the series', function () {
    ($this->mortgageForm)(['amount' => 2050, 'interest' => 700, 'escrow' => 350])
        ->set('date', now('America/Chicago')->subMonthsNoOverflow(2)->startOfMonth())
        ->set('frequency', RecurringFrequency::MONTHLY)
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::count())->toBeGreaterThan(1)
        ->and(Bill::get(['principal', 'interest', 'escrow', 'amount'])->toBase()->map->toArray()->unique()->sole())
        ->toEqual(['principal' => 1000, 'interest' => 700, 'escrow' => 350, 'amount' => 2050]);
});

it('loads the breakdown and escrow when editing', function () {
    ($this->mortgageForm)(['amount' => 2050, 'interest' => 700, 'escrow' => 350])
        ->call('submit');

    livewire(BillForm::class)
        ->call('loadBill', Bill::sole()->id)
        ->assertSet('principal', 1000.0)
        ->assertSet('interest', 700.0)
        ->assertSet('escrow', 350.0)
        ->assertSee('Escrow $350.00');
});

it('does not ask which bills to change when the breakdown is untouched', function () {
    ($this->mortgageForm)(['amount' => 2050, 'interest' => 700, 'escrow' => 350])
        ->set('date', now('America/Chicago')->subMonthsNoOverflow(2)->startOfMonth())
        ->set('frequency', RecurringFrequency::MONTHLY)
        ->call('submit');

    livewire(BillForm::class)
        ->call('loadBill', Bill::orderBy('date')->first()->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotDispatched('modal-show');
});

it('clears escrow from the series when it is removed', function () {
    ($this->mortgageForm)(['amount' => 2050, 'interest' => 700, 'escrow' => 350])
        ->set('date', now('America/Chicago')->subMonthsNoOverflow(2)->startOfMonth())
        ->set('frequency', RecurringFrequency::MONTHLY)
        ->call('submit');

    livewire(BillForm::class)
        ->call('loadBill', Bill::orderBy('date')->first()->id)
        ->set('escrow', null)
        ->set('scope', 'all')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Bill::whereNotNull('escrow')->count())->toBe(0)
        ->and(Bill::pluck('amount')->unique()->all())->toEqual([2050])
        ->and(Bill::pluck('principal')->unique()->all())->toEqual([1350]);
});

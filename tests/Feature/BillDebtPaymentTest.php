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
    $this->card = Account::factory()->for($this->user)->create(['type' => AccountType::CREDIT_CARD, 'name' => 'Visa']);

    livewire(BillForm::class)
        ->set('name', 'Visa payment')
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->set('account_id', $this->checking->id)
        ->set('transfer_to', $this->card->id)
        ->set('category_id', Category::factory()->for($this->user)->create()->id)
        ->set('amount', 100)
        ->set('date', now('America/Chicago')->subMonthsNoOverflow(2)->startOfMonth())
        ->set('frequency', RecurringFrequency::MONTHLY)
        ->call('submit')
        ->assertHasNoErrors();
});

it('keeps the card to pay on every bill in the series', function () {
    expect(Bill::count())->toBeGreaterThan(1)
        ->and(Bill::pluck('transfer_to')->unique()->all())->toBe([$this->card->id]);
});

it('pays down the card when the bill is paid', function () {
    livewire(BillForm::class)
        ->call('loadBill', Bill::orderBy('date')->first()->id)
        ->call('changePaidStatus', create_related_transaction: true, cleared: true);

    $payment = $this->checking->transactions()->sole();

    expect($payment->type)->toBe(TransactionType::DEBT_PAYMENT)
        ->and($payment->transfer_to)->toBe($this->card->id)
        ->and($this->card->transactions()->sole())
            ->type->toBe(TransactionType::CREDIT)
            ->amount->toEqual(100)
            ->parent_id->toBe($payment->id);
});

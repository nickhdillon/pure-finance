<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Account;
use App\Models\Category;
use App\Enums\AccountType;
use App\Enums\TransactionType;
use App\Enums\RecurringFrequency;
use App\Livewire\TransactionForm;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->withoutDefer();

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->category = Category::factory()->for($this->user)->create(['name' => 'Payments']);

    $this->checking = Account::factory()->for($this->user)->create([
        'type' => AccountType::CHECKING,
        'name' => 'Checking',
        'initial_balance' => 2000,
    ]);

    $this->card = Account::factory()->for($this->user)->create([
        'type' => AccountType::CREDIT_CARD,
        'name' => 'Visa',
        'initial_balance' => 500,
    ]);
});

/**
 * Pay 100 toward the card, starting $months ago and repeating monthly through yesterday.
 * With $months = 0 it is a single payment yesterday.
 */
function payCardMonthly(Account $from, Account $card, int $months): void
{
    $today = now('America/Chicago')->startOfDay();

    livewire(TransactionForm::class, ['account' => $from])
        ->set('type', TransactionType::DEBT_PAYMENT)
        ->set('transfer_to', $card->id)
        ->set('amount', 100)
        ->set('category_id', test()->category->id)
        ->set('date', $months > 0 ? $today->copy()->subMonthsNoOverflow($months) : $today->copy()->subDay())
        ->set('status', true)
        ->set('is_recurring', $months > 0)
        ->set('frequency', $months > 0 ? RecurringFrequency::MONTHLY : RecurringFrequency::ONE_TIME)
        ->set('recurring_end', $months > 0 ? $today->copy()->subDay() : null)
        ->call('submit')
        ->assertHasNoErrors();
}

it('pays the card on every occurrence of a recurring debt payment', function () {
    payCardMonthly($this->checking, $this->card, months: 3);

    $payments = $this->checking->transactions()->orderBy('date')->get();
    $credits = $this->card->transactions()->orderBy('date')->get();

    // The first payment and two monthly repeats, each with a matching credit on the card.
    expect($payments)->toHaveCount(3)
        ->and($payments->pluck('transfer_to')->unique()->all())->toBe([$this->card->id])
        ->and($credits)->toHaveCount(3)
        ->and($credits->every(fn ($credit) => $credit->type === TransactionType::CREDIT))->toBeTrue()
        ->and($credits->pluck('parent_id')->all())->toBe($payments->pluck('id')->all())
        ->and($credits->pluck('date')->map->toDateString()->all())
            ->toBe($payments->pluck('date')->map->toDateString()->all());

    expect($this->checking->fresh()->balance)->toEqual(1700)
        ->and($this->card->fresh()->balance)->toEqual(200);
});

it('restores the card balance when a debt payment is deleted', function () {
    payCardMonthly($this->checking, $this->card, months: 0);

    expect($this->card->fresh()->balance)->toEqual(400);

    $this->checking->transactions()->sole()->delete();

    expect($this->card->transactions()->count())->toBe(0)
        ->and($this->card->fresh()->balance)->toEqual(500)
        ->and($this->checking->fresh()->balance)->toEqual(2000);
});

it('restores the card balance when a recurring debt payment series is deleted', function () {
    payCardMonthly($this->checking, $this->card, months: 3);

    $this->checking->transactions()->whereNull('parent_id')->sole()->delete();

    expect($this->checking->transactions()->count())->toBe(0)
        ->and($this->card->transactions()->count())->toBe(0)
        ->and($this->card->fresh()->balance)->toEqual(500)
        ->and($this->checking->fresh()->balance)->toEqual(2000);
});

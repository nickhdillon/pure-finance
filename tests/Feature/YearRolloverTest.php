<?php

declare(strict_types=1);

use App\Actions\CreateRecurringBills;
use App\Actions\CreateRecurringIncome;
use App\Actions\RollOverYear;
use App\Enums\IncomeFrequency;
use App\Enums\IncomeType;
use App\Enums\BillFrequency;
use App\Enums\TransactionType;
use App\Livewire\YearRollover;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Category;
use App\Models\Income;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->withoutDefer();

    $this->user = User::factory()->create(['rollover_year' => 2026]);
    $this->account = Account::factory()->for($this->user)->create();
    $this->category = Category::factory()->for($this->user)->create();

    $this->actingAs($this->user);

    Carbon::setTestNow(Carbon::parse('2027-01-02 09:00:00', 'America/Chicago'));
});

afterEach(fn () => Carbon::setTestNow());

/**
 * A bill series like the bill form makes, generated through the end of 2026.
 */
function billSeries(string $name, string $starts, BillFrequency $frequency, array $attributes = []): Bill
{
    $bill = Bill::factory()->for(test()->user)->create([
        'account_id' => test()->account->id,
        'category_id' => test()->category->id,
        'name' => $name,
        'type' => TransactionType::DEBIT,
        'amount' => 100,
        'date' => $starts,
        'frequency' => $frequency,
        'paid' => false,
        ...$attributes,
    ]);

    app(CreateRecurringBills::class)->generate($bill, Carbon::parse('2026-12-31'));

    return $bill;
}

function incomeSeries(string $name, string $starts, IncomeFrequency $frequency, array $attributes = []): Income
{
    $income = Income::factory()->for(test()->user)->create([
        'account_id' => test()->account->id,
        'category_id' => test()->category->id,
        'name' => $name,
        'amount' => 2000,
        'type' => IncomeType::EXPECTED,
        'date' => $starts,
        'frequency' => $frequency,
        ...$attributes,
    ]);

    app(CreateRecurringIncome::class)->handle($income, Carbon::parse('2026-12-31'));

    return $income;
}

function lastOf(Bill|Income $root): Bill|Income
{
    return $root->series()->orderByDesc('date')->first();
}

it('asks to roll over last year’s recurring bills and income in a new year', function () {
    $rent = billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);
    $paycheck = incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::BI_WEEKLY);

    livewire(YearRollover::class)
        ->assertSet('show', true)
        ->assertSet('year', 2027)
        ->assertSet('roll_bills', true)
        ->assertSet('roll_income', true)
        ->assertSet('bills.'.lastOf($rent)->id.'.date', '2027-01-01')
        ->assertSet('bills.'.lastOf($rent)->id.'.include', true)
        ->assertSet('incomes.'.lastOf($paycheck)->id.'.date', '2027-01-01')
        ->assertSee('Welcome to 2027')
        ->assertSee('1 recurring bill from 2026');
});

it('does not ask once the year has been rolled over or skipped', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    $this->user->update(['rollover_year' => 2027]);

    livewire(YearRollover::class)
        ->assertSet('show', false)
        ->assertDontSee('Welcome to 2027');
});

it('does not ask mid-year about the year before', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'America/Chicago'));

    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    livewire(YearRollover::class)->assertSet('show', false);
});

it('marks the year handled without asking when nothing recurred last year', function () {
    $user = User::factory()->create(['rollover_year' => null]);

    Bill::factory()->for($user)->create([
        'account_id' => $this->account->id,
        'category_id' => $this->category->id,
        'date' => '2026-06-01',
        'frequency' => BillFrequency::ONE_TIME,
    ]);

    $this->actingAs($user);

    livewire(YearRollover::class)->assertSet('show', false);

    expect($user->fresh()->rollover_year)->toBe(2027);
});

it('rolls a monthly bill over into a new series for the whole year', function () {
    $rent = billSeries('Rent', '2026-01-15', BillFrequency::MONTHLY, ['notes' => 'Landlord']);
    $last_year = $rent->series()->pluck('id');

    livewire(YearRollover::class)
        ->set('roll_income', false)
        ->call('rollOver')
        ->assertHasNoErrors();

    $new = Bill::whereYear('date', 2027)->orderBy('date')->get();

    expect($new)->toHaveCount(12)
        ->and($new->first()->date->toDateString())->toBe('2027-01-15')
        ->and($new->last()->date->toDateString())->toBe('2027-12-15')
        ->and($new->first()->parent_id)->toBeNull()
        ->and($new->skip(1)->pluck('parent_id')->unique()->all())->toBe([$new->first()->id])
        ->and($new->pluck('notes')->unique()->all())->toBe(['Landlord'])
        ->and($new->pluck('paid')->unique()->all())->toBe([false])
        // Last year's series is left alone, and not linked to the new one.
        ->and($rent->fresh()->series()->pluck('id')->all())->toBe($last_year->all())
        ->and($this->user->fresh()->rollover_year)->toBe(2027);
});

it('keeps an end-of-month bill on the last day of each month', function () {
    billSeries('Card', '2026-01-31', BillFrequency::MONTHLY);

    livewire(YearRollover::class)->call('rollOver');

    expect(Bill::whereYear('date', 2027)->orderBy('date')->limit(3)->get()->map(fn (Bill $bill) => $bill->date->toDateString())->all())
        ->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

it('keeps a monthly bill on the 30th through February', function () {
    billSeries('Loan', '2026-03-30', BillFrequency::MONTHLY);

    livewire(YearRollover::class)->call('rollOver');

    expect(Bill::whereYear('date', 2027)->orderBy('date')->limit(4)->get()->map(fn (Bill $bill) => $bill->date->toDateString())->all())
        ->toBe(['2027-01-30', '2027-02-28', '2027-03-30', '2027-04-30']);
});

it('keeps quarterly and semi-annual bills on their day', function (BillFrequency $frequency, string $starts, array $expected) {
    billSeries('Insurance', $starts, $frequency);

    livewire(YearRollover::class)->call('rollOver')->assertHasNoErrors();

    expect(Bill::whereYear('date', 2027)->orderBy('date')->get()->map(fn (Bill $bill) => $bill->date->toDateString())->all())
        ->toBe($expected);
})->with([
    'quarterly on the 29th' => [BillFrequency::QUARTERLY, '2026-08-29', ['2027-02-28', '2027-05-29', '2027-08-29', '2027-11-29']],
    'quarterly on the 30th' => [BillFrequency::QUARTERLY, '2026-08-30', ['2027-02-28', '2027-05-30', '2027-08-30', '2027-11-30']],
    'quarterly on the last day' => [BillFrequency::QUARTERLY, '2026-08-31', ['2027-02-28', '2027-05-31', '2027-08-31', '2027-11-30']],
    'semi-annual on the 30th through February' => [BillFrequency::SEMI_ANNUALLY, '2026-08-30', ['2027-02-28', '2027-08-30']],
    'semi-annual on the 30th' => [BillFrequency::SEMI_ANNUALLY, '2026-03-30', ['2027-03-30', '2027-09-30']],
    'semi-annual on the last day' => [BillFrequency::SEMI_ANNUALLY, '2026-08-31', ['2027-02-28', '2027-08-31']],
]);

it('starts a rolled over bill on the date picked in the prompt', function () {
    $insurance = lastOf(billSeries('Insurance', '2026-08-15', BillFrequency::QUARTERLY));

    livewire(YearRollover::class)
        ->set("bills.{$insurance->id}.date", '2027-02-28')
        ->call('rollOver')
        ->assertHasNoErrors();

    expect(Bill::whereYear('date', 2027)->orderBy('date')->get()->map(fn (Bill $bill) => $bill->date->toDateString())->all())
        ->toBe(['2027-02-28', '2027-05-31', '2027-08-31', '2027-11-30']);
});

it('continues a bi-weekly paycheck on its usual cadence', function () {
    $paycheck = incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::BI_WEEKLY);

    expect(lastOf($paycheck)->date->toDateString())->toBe('2026-12-18');

    livewire(YearRollover::class)
        ->set('roll_bills', false)
        ->call('rollOver')
        ->assertHasNoErrors();

    $new = Income::whereYear('date', 2027)->orderBy('date')->get();

    expect($new->first()->date->toDateString())->toBe('2027-01-01')
        ->and($new->last()->date->toDateString())->toBe('2027-12-31')
        ->and($new)->toHaveCount(27)
        ->and($new->pluck('received')->unique()->all())->toBe([false]);
});

it('uses the date and amount chosen for each one, and leaves out the unchecked ones', function () {
    $rent = lastOf(billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY));
    $gym = lastOf(billSeries('Gym', '2026-01-05', BillFrequency::MONTHLY));
    $paycheck = lastOf(incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::WEEKLY));

    livewire(YearRollover::class)
        ->set("bills.{$rent->id}.amount", '1250.00')
        ->set("bills.{$rent->id}.date", '2027-02-01')
        ->set("bills.{$gym->id}.include", false)
        ->set("incomes.{$paycheck->id}.amount", '2100')
        ->call('rollOver')
        ->assertHasNoErrors();

    $rent_2027 = Bill::whereYear('date', 2027)->where('name', 'Rent')->orderBy('date')->get();

    expect($rent_2027)->toHaveCount(11)
        ->and($rent_2027->first()->date->toDateString())->toBe('2027-02-01')
        ->and((float) $rent_2027->first()->amount)->toBe(1250.0)
        ->and((float) $rent_2027->last()->amount)->toBe(1250.0)
        ->and(Bill::whereYear('date', 2027)->where('name', 'Gym')->exists())->toBeFalse()
        ->and(Income::whereYear('date', 2027)->pluck('amount')->unique()->all())->toBe([2100.0]);
});

it('rolls over nothing of a kind the user said no to', function () {
    $rent = lastOf(billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY));
    incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::WEEKLY);

    livewire(YearRollover::class)
        ->set('roll_bills', false)
        ->assertSet("bills.{$rent->id}.include", true)
        ->call('rollOver');

    expect(Bill::whereYear('date', 2027)->exists())->toBeFalse()
        ->and(Income::whereYear('date', 2027)->exists())->toBeTrue();
});

it('rolls over the checked bills when every income is unchecked', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);
    $paycheck = lastOf(incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::WEEKLY));

    livewire(YearRollover::class)
        ->set("incomes.{$paycheck->id}.include", false)
        ->call('rollOver')
        ->assertHasNoErrors()
        ->assertSet('show', false);

    expect(Bill::whereYear('date', 2027)->count())->toBe(12)
        ->and(Income::whereYear('date', 2027)->exists())->toBeFalse()
        ->and($this->user->fresh()->rollover_year)->toBe(2027);
});

it('rolls over nothing when both kinds are switched off', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    // The Roll over button is disabled in the browser then, but the server copes anyway.
    livewire(YearRollover::class)
        ->set('roll_bills', false)
        ->set('roll_income', false)
        ->call('rollOver')
        ->assertHasNoErrors()
        ->assertSet('show', false);

    expect(Bill::whereYear('date', 2027)->exists())->toBeFalse();
});

it('renders both steps up front, with skipping offered on either', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    livewire(YearRollover::class)
        ->assertSee('Welcome to 2027')
        ->assertSee('Choose what to roll over')
        ->assertSeeHtml('x-on:click="step = \'choose\'"')
        ->assertSeeHtml('x-on:click="step = \'ask\'"')
        ->assertSee('Skip 2027');

    livewire(YearRollover::class)
        ->call('skip')
        ->assertSet('show', false);

    expect(Bill::whereYear('date', 2027)->exists())->toBeFalse()
        ->and($this->user->fresh()->rollover_year)->toBe(2027);
});

it('only loads the prompt on a page while the year is still due', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    $this->get(route('dashboard'))->assertSeeLivewire(YearRollover::class);

    $this->user->update(['rollover_year' => 2027]);

    $this->get(route('dashboard'))->assertDontSeeLivewire(YearRollover::class);
});

it('queries for candidates once per page load, not again to render them', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);
    billSeries('Gym', '2026-01-05', BillFrequency::MONTHLY);

    DB::enableQueryLog();

    livewire(YearRollover::class)->assertSee('Gym');

    $bill_queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from "bills"'));

    // Ids and dates, rolled-over links, then the one record of each series that's offered.
    expect($bill_queries)->toHaveCount(3);
});

it('asks again in a later session after “Remind me later”', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    livewire(YearRollover::class)->call('later')->assertSet('show', false);

    expect(session('rollover_dismissed'))->toBe(2027)
        ->and($this->user->fresh()->rollover_year)->toBe(2026);

    livewire(YearRollover::class)->assertSet('show', false);

    session()->forget('rollover_dismissed');

    livewire(YearRollover::class)->assertSet('show', true);
});

it('asks again on the next page after the modal is closed with the X', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    // The X and Escape only flip the modal's wire:model, without calling anything.
    livewire(YearRollover::class)->set('show', false);

    expect(session()->has('rollover_dismissed'))->toBeFalse()
        ->and($this->user->fresh()->rollover_year)->toBe(2026);

    livewire(YearRollover::class)->assertSet('show', true);
});

it('shows each section with a collapse toggle and the data for its overview', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);
    incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::BI_WEEKLY);

    livewire(YearRollover::class)
        ->assertSeeHtml('aria-controls="rollover-bills-rows"')
        ->assertSeeHtml('aria-controls="rollover-incomes-rows"')
        ->assertSeeHtml('selectAll(! allSelected)')
        ->assertSeeHtml('\\u0022months\\u0022:1')
        ->assertSeeHtml('\\u0022weeks\\u0022:2');
});

it('offers a series that ended early, unchecked, on its usual cadence', function () {
    $gym = billSeries('Gym', '2026-01-10', BillFrequency::MONTHLY);
    $gym->series()->where('date', '>', '2026-06-10')->delete();

    livewire(YearRollover::class)
        ->assertSet('bills.'.lastOf($gym)->id.'.include', false)
        ->assertSet('bills.'.lastOf($gym)->id.'.date', '2027-01-10')
        ->assertSee('Ended');
});

it('still selects a series whose last December bill was deleted', function () {
    $cleaning = billSeries('Cleaning', '2026-01-04', BillFrequency::BI_WEEKLY);
    lastOf($cleaning)->delete();

    $last = lastOf($cleaning);

    expect($last->date->toDateString())->toBe('2026-12-06');

    livewire(YearRollover::class)
        ->assertSet("bills.{$last->id}.include", true)
        ->assertSet("bills.{$last->id}.date", '2027-01-03');
});

it('leaves out one-time bills and series that already reach into the new year', function () {
    Bill::factory()->for($this->user)->create([
        'account_id' => $this->account->id,
        'category_id' => $this->category->id,
        'date' => '2026-12-01',
        'frequency' => BillFrequency::ONE_TIME,
    ]);

    $continued = billSeries('Insurance', '2026-01-20', BillFrequency::MONTHLY);
    Bill::factory()->for($this->user)->create([
        ...CreateRecurringBills::seriesAttributes($continued),
        'parent_id' => $continued->id,
        'date' => '2027-01-20',
        'paid' => false,
    ]);

    $other_user = User::factory()->create();
    Bill::factory()->for($other_user)->create(['date' => '2026-12-01', 'frequency' => BillFrequency::MONTHLY]);

    expect(app(RollOverYear::class)->billCandidates($this->user, 2027))->toBeEmpty();
});

it('never offers a series that was already rolled over, even after the prompt is reset', function () {
    $rent = lastOf(billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY));
    $gym = lastOf(billSeries('Gym', '2026-01-05', BillFrequency::MONTHLY));
    $paycheck = lastOf(incomeSeries('Paycheck', '2026-01-02', IncomeFrequency::WEEKLY));

    livewire(YearRollover::class)
        ->set("bills.{$gym->id}.include", false)
        ->call('rollOver');

    $new_rent = Bill::whereYear('date', 2027)->where('name', 'Rent')->orderBy('date')->get();

    // Every record of the new series points back at last year's, so deleting its first keeps the link.
    expect($new_rent->pluck('rolled_over_from')->unique()->all())->toBe([$rent->id])
        ->and(Income::whereYear('date', 2027)->pluck('rolled_over_from')->unique()->all())->toBe([$paycheck->id]);

    $new_rent->first()->delete();

    $this->user->update(['rollover_year' => 2026]);

    $rollover = app(RollOverYear::class);

    // Only the gym, which was left out, is offered again.
    expect($rollover->billCandidates($this->user, 2027)->keys()->all())->toBe([$gym->id])
        ->and($rollover->incomeCandidates($this->user, 2027))->toBeEmpty();
});

it('keeps the rollover link when a rolled-over series is rescheduled', function () {
    $rent = lastOf(billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY));

    livewire(YearRollover::class)->call('rollOver');

    $first = Bill::whereYear('date', 2027)->orderBy('date')->first();

    // Regenerating the rest of a series copies the link along with everything else.
    Bill::whereYear('date', 2027)->whereKeyNot($first->id)->delete();
    app(CreateRecurringBills::class)->generate($first->fresh(), Carbon::parse('2027-12-31'));

    expect(Bill::whereYear('date', 2027)->count())->toBe(12)
        ->and(Bill::whereYear('date', 2027)->pluck('rolled_over_from')->unique()->all())->toBe([$rent->id]);
});

it('requires a date in the new year for each bill rolled over', function () {
    $rent = lastOf(billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY));

    livewire(YearRollover::class)
        ->set("bills.{$rent->id}.date", '2026-12-01')
        ->set("bills.{$rent->id}.amount", '')
        ->call('rollOver')
        ->assertHasErrors(["bills.{$rent->id}.date", "bills.{$rent->id}.amount"])
        ->assertSet('show', true);

    expect(Bill::whereYear('date', 2027)->exists())->toBeFalse()
        ->and($this->user->fresh()->rollover_year)->toBe(2026);
});

it('ignores rows that are not one of the user’s series', function () {
    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    $other_user = User::factory()->create();
    $theirs = Bill::factory()->for($other_user)->create(['date' => '2026-12-01', 'frequency' => BillFrequency::MONTHLY]);

    livewire(YearRollover::class)
        ->set("bills.{$theirs->id}", ['include' => true, 'date' => '2027-01-01', 'amount' => '5'])
        ->call('rollOver');

    expect(Bill::whereYear('date', 2027)->pluck('user_id')->unique()->all())->toBe([$this->user->id]);
});

it('puts a changed mortgage amount toward the principal', function () {
    $mortgage = lastOf(billSeries('Mortgage', '2026-01-01', BillFrequency::MONTHLY, [
        'type' => TransactionType::DEBT_PAYMENT,
        'amount' => 1500,
        'principal' => 800,
        'interest' => 400,
        'escrow' => 300,
    ]));

    livewire(YearRollover::class)
        ->set("bills.{$mortgage->id}.amount", '1600')
        ->call('rollOver')
        ->assertHasNoErrors();

    $new = Bill::whereYear('date', 2027)->first();

    expect($new->principal)->toBe(900.0)
        ->and($new->interest)->toBe(400.0)
        ->and($new->escrow)->toBe(300.0);
});

it('only lets ROLLOVER_DATE stand in for today locally', function () {
    config(['app.rollover_date' => '2027-01-05']);

    Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'America/Chicago'));

    expect(RollOverYear::today()->toDateString())->toBe('2026-12-21');

    app()->detectEnvironment(fn () => 'local');

    expect(RollOverYear::today()->toDateString())->toBe('2027-01-05')
        ->and(RollOverYear::isSimulated())->toBeTrue();

    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    livewire(YearRollover::class)
        ->assertSet('show', true)
        ->assertSee('Testing as of Jan 5, 2027');
});

it('never shows the testing date or banner in production', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.rollover_date' => '2027-01-05']);

    Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'America/Chicago'));

    billSeries('Rent', '2026-01-01', BillFrequency::MONTHLY);

    expect(RollOverYear::isSimulated())->toBeFalse()
        ->and(RollOverYear::today()->toDateString())->toBe('2026-12-21');

    // ROLLOVER_DATE is ignored, so in December there's nothing to ask about yet.
    livewire(YearRollover::class)->assertSet('show', false);

    // In the real new year the prompt shows, without the testing banner.
    Carbon::setTestNow(Carbon::parse('2027-01-02 09:00:00', 'America/Chicago'));

    livewire(YearRollover::class)
        ->assertSet('show', true)
        ->assertDontSee('Testing as of')
        ->assertDontSee('ROLLOVER_DATE');
});

it('lets the reset command bring the prompt back in production, but not purge', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->user->update(['rollover_year' => 2027]);

    $this->artisan('rollover:reset', ['email' => $this->user->email, '--purge' => true])->assertFailed();

    expect($this->user->fresh()->rollover_year)->toBe(2027);

    $this->artisan('rollover:reset', ['email' => $this->user->email])->assertSuccessful();

    expect($this->user->fresh()->rollover_year)->toBe(2026);
});

it('brings the prompt back with the reset command', function () {
    $this->user->update(['rollover_year' => 2027]);

    $this->artisan('rollover:reset', ['email' => $this->user->email])->assertSuccessful();

    expect($this->user->fresh()->rollover_year)->toBe(2026);
});

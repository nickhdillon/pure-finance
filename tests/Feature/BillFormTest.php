<?php

declare(strict_types=1);

use App\Enums\BillFrequency;
use App\Enums\TransactionType;
use App\Livewire\BillForm;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Category;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->withoutDefer();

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
        ->create(['paid' => false]);

    $this->actingAs($user);
});

it('can create a bill', function () {
    $user = User::first();

    livewire(BillForm::class)
        ->set('account_id', $user->accounts()->first()->id)
        ->set('name', 'Test Bill')
        ->set('type', TransactionType::DEBIT)
        ->set('category_id', $user->categories()->first()->id)
        ->set('amount', 100)
        ->set('date', now()->toDateString())
        ->set('frequency', BillFrequency::MONTHLY)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');
});

it('creates monthly bills on the last day of each month when starting at month end', function () {
    Carbon::setTestNow(Carbon::parse('2026-08-01 12:00:00', 'America/Chicago'));

    $user = User::first();

    livewire(BillForm::class)
        ->set('account_id', $user->accounts()->first()->id)
        ->set('name', 'Month End Bill')
        ->set('type', TransactionType::DEBIT)
        ->set('category_id', $user->categories()->first()->id)
        ->set('amount', 100)
        ->set('date', '2026-08-31')
        ->set('frequency', BillFrequency::MONTHLY)
        ->call('submit')
        ->assertHasNoErrors();

    $bill = Bill::where('name', 'Month End Bill')->whereNull('parent_id')->firstOrFail();

    expect($bill->children()->orderBy('date')->pluck('date')->map->toDateString()->all())
        ->toBe([
            '2026-09-30',
            '2026-10-31',
            '2026-11-30',
            '2026-12-31',
        ]);

    Carbon::setTestNow();
});

it('keeps monthly bills on their day, or the last day of shorter months', function (
    string $start_date,
    array $expected_dates,
) {
    Carbon::setTestNow(Carbon::parse($start_date . ' 12:00:00', 'America/Chicago'));

    $user = User::first();

    livewire(BillForm::class)
        ->set('account_id', $user->accounts()->first()->id)
        ->set('name', 'Monthly Bill')
        ->set('type', TransactionType::DEBIT)
        ->set('category_id', $user->categories()->first()->id)
        ->set('amount', 100)
        ->set('date', $start_date)
        ->set('frequency', BillFrequency::MONTHLY)
        ->call('submit')
        ->assertHasNoErrors();

    $bill = Bill::where('name', 'Monthly Bill')->whereNull('parent_id')->firstOrFail();

    expect(seriesDates($bill))->toBe($expected_dates);

    Carbon::setTestNow();
})->with([
    'the 31st' => ['2027-01-31', [
        '2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31', '2027-06-30',
        '2027-07-31', '2027-08-31', '2027-09-30', '2027-10-31', '2027-11-30', '2027-12-31',
    ]],
    'the 30th' => ['2027-01-30', [
        '2027-01-30', '2027-02-28', '2027-03-30', '2027-04-30', '2027-05-30', '2027-06-30',
        '2027-07-30', '2027-08-30', '2027-09-30', '2027-10-30', '2027-11-30', '2027-12-30',
    ]],
    'the 29th' => ['2027-01-29', [
        '2027-01-29', '2027-02-28', '2027-03-29', '2027-04-29', '2027-05-29', '2027-06-29',
        '2027-07-29', '2027-08-29', '2027-09-29', '2027-10-29', '2027-11-29', '2027-12-29',
    ]],
    'the 30th in a leap year' => ['2028-01-30', [
        '2028-01-30', '2028-02-29', '2028-03-30', '2028-04-30', '2028-05-30', '2028-06-30',
        '2028-07-30', '2028-08-30', '2028-09-30', '2028-10-30', '2028-11-30', '2028-12-30',
    ]],
    'the 15th' => ['2027-01-15', [
        '2027-01-15', '2027-02-15', '2027-03-15', '2027-04-15', '2027-05-15', '2027-06-15',
        '2027-07-15', '2027-08-15', '2027-09-15', '2027-10-15', '2027-11-15', '2027-12-15',
    ]],
]);

it('keeps calendar-based recurring bills at month end', function (
    BillFrequency $frequency,
    string $start_date,
    string $expected_date,
) {
    Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00', 'America/Chicago'));

    $user = User::first();

    livewire(BillForm::class)
        ->set('account_id', $user->accounts()->first()->id)
        ->set('name', 'Calendar Month End Bill')
        ->set('type', TransactionType::DEBIT)
        ->set('category_id', $user->categories()->first()->id)
        ->set('amount', 100)
        ->set('date', $start_date)
        ->set('frequency', $frequency)
        ->call('submit')
        ->assertHasNoErrors();

    $bill = Bill::where('name', 'Calendar Month End Bill')->whereNull('parent_id')->firstOrFail();

    expect($bill->children()->orderBy('date')->firstOrFail()->date->toDateString())
        ->toBe($expected_date);

    Carbon::setTestNow();
})->with([
    'quarterly' => [BillFrequency::QUARTERLY, '2026-01-31', '2026-04-30'],
    'quarterly from the 30th' => [BillFrequency::QUARTERLY, '2025-11-30', '2026-02-28'],
    'quarterly from the 29th' => [BillFrequency::QUARTERLY, '2025-11-29', '2026-02-28'],
    'semi-annually' => [BillFrequency::SEMI_ANNUALLY, '2026-01-31', '2026-07-31'],
    'semi-annually from the 30th' => [BillFrequency::SEMI_ANNUALLY, '2025-08-30', '2026-02-28'],
    'semi-annually from the 29th' => [BillFrequency::SEMI_ANNUALLY, '2025-08-29', '2026-02-28'],
    'yearly from leap day' => [BillFrequency::YEARLY, '2024-02-29', '2025-02-28'],
]);

it('keeps bi-weekly bills on an exact two-week interval', function () {
    Carbon::setTestNow(Carbon::parse('2026-08-01 12:00:00', 'America/Chicago'));

    $user = User::first();

    livewire(BillForm::class)
        ->set('account_id', $user->accounts()->first()->id)
        ->set('name', 'Bi-weekly Bill')
        ->set('type', TransactionType::DEBIT)
        ->set('category_id', $user->categories()->first()->id)
        ->set('amount', 100)
        ->set('date', '2026-08-31')
        ->set('frequency', BillFrequency::BI_WEEKLY)
        ->call('submit')
        ->assertHasNoErrors();

    $bill = Bill::where('name', 'Bi-weekly Bill')->whereNull('parent_id')->firstOrFail();

    expect($bill->children()->orderBy('date')->firstOrFail()->date->toDateString())
        ->toBe('2026-09-14');

    Carbon::setTestNow();
});

it('can edit a bill', function () {
    livewire(BillForm::class)
        ->call('loadBill', auth()->user()->bills->first()->id)
        ->set('name', 'Test Bill Updated')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');
});

it('can see validation error when only second alert is set', function () {
    livewire(BillForm::class)
        ->call('loadBill', auth()->user()->bills->first()->id)
        ->set('name', 'Test Bill Updated')
        ->set('first_alert', null)
        ->set('first_alert_time', null)
        ->call('submit')
        ->assertHasErrors()
        ->assertNoRedirect();
});

it('can create a bill and update all children', function () {
    $user = User::first();

    livewire(BillForm::class)
        ->set('account_id', $user->accounts()->first()->id)
        ->set('name', 'New Test Bill')
        ->set('type', TransactionType::DEBIT)
        ->set('category_id', $user->categories()->first()->id)
        ->set('amount', 100)
        ->set('date', now()->toDateString())
        ->set('frequency', BillFrequency::MONTHLY)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');

    $bill = Bill::where('name', 'New Test Bill')->first();

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->set('name', 'New Test Bill Updated')
        ->set('scope', 'all')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');
});

it('can set the category on event', function () {
    $category = auth()->user()->categories()->create([
        'name' => 'Test',
    ]);

    livewire(BillForm::class)
        ->call('setCategory')
        ->assertSet('category_id', $category->id)
        ->assertHasNoErrors();
});

it('can push to attachments', function () {
    $file = UploadedFile::fake()->image('pure-finance/files/logo.png');

    livewire(BillForm::class)
        ->call('pushToAttachments', [
            'name' => 'logo.png',
            'size' => $file->getSize(),
        ])
        ->assertHasNoErrors();
});

it('marks a bill paid as pending or cleared', function (bool $create_transaction, bool $cleared, string $state) {
    $bill = Bill::factory()->for(auth()->user())->create(['paid' => false, 'frequency' => BillFrequency::ONE_TIME]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->call('changePaidStatus', create_related_transaction: $create_transaction, cleared: $cleared);

    expect($bill->fresh())
        ->paid->toBeTrue()
        ->color_state->toBe($state);
})->with([
    'pending transaction' => [true, false, 'pending'],
    'cleared transaction' => [true, true, 'cleared'],
    'no transaction' => [false, false, 'cleared'],
]);

it('records the chosen payment date on the bill and its transaction', function () {
    $bill = Bill::factory()->for(auth()->user())->create([
        'paid' => false,
        'frequency' => BillFrequency::ONE_TIME,
        'date' => '2026-11-01',
    ]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->set('paid_date', '2026-11-09')
        ->call('changePaidStatus', create_related_transaction: true)
        ->assertHasNoErrors();

    $bill->refresh();

    expect($bill->paid_date->toDateString())->toBe('2026-11-09')
        ->and($bill->transaction->date->toDateString())->toBe('2026-11-09');
});

it('records the payment date when marking paid without a transaction', function () {
    $bill = Bill::factory()->for(auth()->user())->create(['paid' => false, 'frequency' => BillFrequency::ONE_TIME]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->set('paid_date', '2026-10-20')
        ->call('changePaidStatus')
        ->assertHasNoErrors();

    expect($bill->fresh())
        ->paid->toBeTrue()
        ->transaction->toBeNull()
        ->and($bill->fresh()->paid_date->toDateString())->toBe('2026-10-20');
});

it('defaults the payment date to the bill due date', function () {
    $bill = Bill::factory()->for(auth()->user())->create([
        'paid' => false,
        'frequency' => BillFrequency::ONE_TIME,
        'date' => '2026-11-01',
    ]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->assertSet('paid_date', '2026-11-01')
        ->call('changePaidStatus', create_related_transaction: true);

    $bill->refresh();

    expect($bill->paid_date->toDateString())->toBe('2026-11-01')
        ->and($bill->transaction->date->toDateString())->toBe('2026-11-01');
});

it('defaults to today for a bill paid early, and rejects a later date', function () {
    $this->travelTo(Carbon::parse('2026-10-28 20:00:00', 'America/Chicago'));

    $bill = Bill::factory()->for(auth()->user())->create([
        'paid' => false,
        'frequency' => BillFrequency::ONE_TIME,
        'date' => '2026-11-01',
    ]);

    $form = livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->assertSet('paid_date', '2026-10-28')
        ->set('paid_date', '2026-10-29')
        ->call('changePaidStatus', create_related_transaction: true)
        ->assertHasErrors('paid_date');

    expect($bill->fresh())
        ->paid->toBeFalse()
        ->transaction->toBeNull();

    $form->set('paid_date', '2026-10-28')
        ->call('changePaidStatus', create_related_transaction: true)
        ->assertHasNoErrors();

    expect($bill->fresh()->transaction->date->toDateString())->toBe('2026-10-28');
});

it('shows the saved payment date when reopening a paid bill', function () {
    $bill = Bill::factory()->for(auth()->user())->create([
        'paid' => true,
        'paid_date' => '2026-11-09',
        'frequency' => BillFrequency::ONE_TIME,
        'date' => '2026-11-01',
    ]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->assertSet('paid_date', '2026-11-09');
});

it('requires a valid payment date to mark a bill paid', function () {
    $bill = Bill::factory()->for(auth()->user())->create(['paid' => false, 'frequency' => BillFrequency::ONE_TIME]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->set('paid_date', '')
        ->call('changePaidStatus', create_related_transaction: true)
        ->assertHasErrors(['paid_date' => 'required']);

    expect($bill->fresh())
        ->paid->toBeFalse()
        ->transaction->toBeNull();
});

it('clears the payment date when marking a bill unpaid', function () {
    $bill = Bill::factory()->for(auth()->user())->create(['paid' => false, 'frequency' => BillFrequency::ONE_TIME]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->set('paid_date', '2026-10-20')
        ->call('changePaidStatus');

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->call('changePaidStatus');

    expect($bill->fresh())
        ->paid->toBeFalse()
        ->paid_date->toBeNull();
});

it('marks a pending bill and its transaction as cleared', function () {
    $bill = Bill::factory()->for(auth()->user())->create(['paid' => false, 'frequency' => BillFrequency::ONE_TIME]);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->call('changePaidStatus', create_related_transaction: true, cleared: false);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->call('markCleared')
        ->assertRedirectToRoute('bills');

    expect($bill->fresh()->color_state)->toBe('cleared');
});

it('can delete an attachment', function () {
    UploadedFile::fake()->image('pure-finance/files/logo.png');

    livewire(BillForm::class)
        ->call('loadBill', auth()->user()->bills->first()->id)
        ->call('deleteAttachment', 'logo.png')
        ->assertHasNoErrors();
});

it('can reset the form', function () {
    livewire(BillForm::class)
        ->call('loadBill', auth()->user()->bills->first()->id)
        ->set('name', 'Test bill')
        ->call('resetForm')
        ->assertSet('bill', null)
        ->assertSet('name', '')
        ->assertHasNoErrors();
});

it('can mark a bill as paid', function () {
    livewire(BillForm::class)
        ->call('loadBill', auth()->user()->bills->first()->id)
        ->call('changePaidStatus', create_related_transaction: true)
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');
});

it('can mark a bill as unpaid and deletes its transaction', function () {
    $bill = auth()->user()->bills->first();

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->call('changePaidStatus', create_related_transaction: true);

    livewire(BillForm::class)
        ->call('loadBill', $bill->id)
        ->call('changePaidStatus')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');

    expect($bill->fresh())
        ->paid->toBeFalse()
        ->transaction->toBeNull();
});

it('can delete a bill', function () {
    livewire(BillForm::class)
        ->set('bill', auth()->user()->bills->first())
        ->call('delete')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('bills');
});

describe('recurring series', function () {
    beforeEach(function () {
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00', 'America/Chicago'));

        $user = User::first();

        livewire(BillForm::class)
            ->set('account_id', $user->accounts()->first()->id)
            ->set('name', 'Rent')
            ->set('type', TransactionType::DEBIT)
            ->set('category_id', $user->categories()->first()->id)
            ->set('amount', 1000)
            ->set('date', '2026-01-15')
            ->set('frequency', BillFrequency::MONTHLY)
            ->call('submit');

        $this->root = Bill::where('name', 'Rent')->whereNull('parent_id')->firstOrFail();
        $this->june = $this->root->children()->whereDate('date', '2026-06-15')->firstOrFail();
    });

    afterEach(fn () => Carbon::setTestNow());

    function seriesDates(Bill $bill): array
    {
        return $bill->fresh()->series()->orderBy('date')->pluck('date')->map->toDateString()->all();
    }

    it('edits only this bill', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('amount', 1200)
            ->set('scope', 'this')
            ->call('submit')
            ->assertHasNoErrors();

        expect($this->june->fresh()->amount)->toEqual(1200)
            ->and($this->root->series()->where('amount', 1200)->count())->toBe(1);
    });

    it('edits this and future bills', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('amount', 1200)
            ->set('scope', 'future')
            ->call('submit')
            ->assertHasNoErrors();

        $series = $this->root->series();

        expect((clone $series)->where('amount', 1200)->count())->toBe(7)
            ->and((clone $series)->where('date', '<', '2026-06-15')->where('amount', 1000)->count())->toBe(5);
    });

    it('edits all bills in the series from any bill', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('name', 'Mortgage')
            ->set('scope', 'all')
            ->call('submit')
            ->assertHasNoErrors();

        expect($this->root->series()->where('name', 'Mortgage')->count())->toBe(12);
    });

    it('rebuilds the future bills when rescheduling', function () {
        $this->root->children()->whereDate('date', '2026-09-15')->update(['paid' => true]);

        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('date', '2026-06-20')
            ->set('scope', 'future')
            ->call('submit')
            ->assertHasNoErrors();

        // Earlier bills keep their dates, and the paid September bill is kept.
        expect(seriesDates($this->root))->toBe([
            '2026-01-15', '2026-02-15', '2026-03-15', '2026-04-15', '2026-05-15', '2026-06-20',
            '2026-07-20', '2026-08-20', '2026-09-15', '2026-09-20', '2026-10-20', '2026-11-20', '2026-12-20',
        ]);
    });

    it('deletes only this bill', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('scope', 'this')
            ->call('delete')
            ->assertHasNoErrors();

        expect($this->june->fresh())->toBeNull()
            ->and($this->root->series()->count())->toBe(11);
    });

    it('keeps the rest of the series together when deleting only the first bill', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->root->id)
            ->set('scope', 'this')
            ->call('delete');

        $new_root = Bill::where('name', 'Rent')->whereNull('parent_id')->sole();

        expect($new_root->date->toDateString())->toBe('2026-02-15')
            ->and($new_root->series()->count())->toBe(11);
    });

    it('deletes this and future bills', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('scope', 'future')
            ->call('delete')
            ->assertHasNoErrors();

        expect(seriesDates($this->root))->toBe([
            '2026-01-15', '2026-02-15', '2026-03-15', '2026-04-15', '2026-05-15',
        ]);
    });

    it('deletes all bills but keeps paid ones', function () {
        $this->root->children()->whereDate('date', '2026-02-15')->update(['paid' => true]);

        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('scope', 'all')
            ->call('delete')
            ->assertHasNoErrors();

        expect(Bill::where('name', 'Rent')->pluck('date')->map->toDateString()->all())
            ->toBe(['2026-02-15']);
    });

    it('only asks which bills to change when something changed', function () {
        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->call('save')
            ->assertNotDispatched('modal-show')
            ->assertRedirectToRoute('bills');

        livewire(BillForm::class)
            ->call('loadBill', $this->june->id)
            ->set('amount', 1200)
            ->call('save')
            ->assertDispatched('modal-show', name: 'save-bill')
            ->assertNoRedirect();

        expect($this->june->fresh()->amount)->toEqual(1000);
    });
});

describe('weekly series', function () {
    beforeEach(function () {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Chicago'));

        $this->createBill = function (BillFrequency $frequency, string $name = 'Groceries'): Bill {
            $user = User::first();

            livewire(BillForm::class)
                ->set('account_id', $user->accounts()->first()->id)
                ->set('name', $name)
                ->set('type', TransactionType::DEBIT)
                ->set('category_id', $user->categories()->first()->id)
                ->set('amount', 150)
                ->set('date', '2026-12-01')
                ->set('frequency', $frequency)
                ->call('submit')
                ->assertHasNoErrors();

            return Bill::where('name', $name)->whereNull('parent_id')->firstOrFail();
        };
    });

    afterEach(fn () => Carbon::setTestNow());

    it('creates weekly bills one week apart through the end of the year', function () {
        $root = ($this->createBill)(BillFrequency::WEEKLY);

        expect(seriesDates($root))->toBe(['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29'])
            ->and($root->series()->where('frequency', BillFrequency::WEEKLY)->count())->toBe(5);
    });

    it('edits this and future weekly bills', function () {
        $root = ($this->createBill)(BillFrequency::WEEKLY);
        $third = $root->children()->whereDate('date', '2026-12-15')->firstOrFail();

        livewire(BillForm::class)
            ->call('loadBill', $third->id)
            ->set('amount', 175)
            ->set('scope', 'future')
            ->call('submit')
            ->assertHasNoErrors();

        expect($root->series()->where('amount', 175)->count())->toBe(3)
            ->and($root->series()->where('amount', 150)->count())->toBe(2);
    });

    it('rebuilds future weekly bills when rescheduling', function () {
        $root = ($this->createBill)(BillFrequency::WEEKLY);
        $third = $root->children()->whereDate('date', '2026-12-15')->firstOrFail();

        livewire(BillForm::class)
            ->call('loadBill', $third->id)
            ->set('date', '2026-12-17')
            ->set('scope', 'future')
            ->call('submit')
            ->assertHasNoErrors();

        expect(seriesDates($root))->toBe(['2026-12-01', '2026-12-08', '2026-12-17', '2026-12-24', '2026-12-31']);
    });

    it('switches a monthly bill to weekly', function () {
        Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/Chicago'));

        $user = User::first();

        livewire(BillForm::class)
            ->set('account_id', $user->accounts()->first()->id)
            ->set('name', 'Gym')
            ->set('type', TransactionType::DEBIT)
            ->set('category_id', $user->categories()->first()->id)
            ->set('amount', 40)
            ->set('date', '2026-11-03')
            ->set('frequency', BillFrequency::MONTHLY)
            ->call('submit')
            ->assertHasNoErrors();

        $root = Bill::where('name', 'Gym')->whereNull('parent_id')->firstOrFail();

        livewire(BillForm::class)
            ->call('loadBill', $root->id)
            ->set('frequency', BillFrequency::WEEKLY)
            ->set('scope', 'all')
            ->call('submit')
            ->assertHasNoErrors();

        expect(seriesDates($root))->toBe([
            '2026-11-03', '2026-11-10', '2026-11-17', '2026-11-24',
            '2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29',
        ])->and($root->series()->where('frequency', BillFrequency::WEEKLY)->count())->toBe(9);
    });

    it('deletes this and future weekly bills', function () {
        $root = ($this->createBill)(BillFrequency::WEEKLY);
        $third = $root->children()->whereDate('date', '2026-12-15')->firstOrFail();

        livewire(BillForm::class)
            ->call('loadBill', $third->id)
            ->set('scope', 'future')
            ->call('delete')
            ->assertHasNoErrors();

        expect(seriesDates($root))->toBe(['2026-12-01', '2026-12-08']);
    });

    it('deletes all weekly bills', function () {
        $root = ($this->createBill)(BillFrequency::WEEKLY);

        livewire(BillForm::class)
            ->call('loadBill', $root->children()->whereDate('date', '2026-12-22')->firstOrFail()->id)
            ->set('scope', 'all')
            ->call('delete')
            ->assertHasNoErrors();

        expect(Bill::where('name', 'Groceries')->count())->toBe(0);
    });
});

test('component can render', function () {
    livewire(BillForm::class)
        ->assertHasNoErrors();
});

it('cannot load another user\'s bill', function () {
    $other_bill = Bill::factory()->for(User::factory())->create();

    livewire(BillForm::class)
        ->call('loadBill', $other_bill->id)
        ->assertForbidden();
});

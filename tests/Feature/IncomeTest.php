<?php

declare(strict_types=1);

use App\Enums\IncomeFrequency;
use App\Enums\IncomeType;
use App\Enums\TransactionType;
use App\Livewire\Income;
use App\Livewire\IncomeForm;
use App\Livewire\IncomeOverview;
use App\Livewire\TransactionForm;
use App\Models\Account;
use App\Models\Category;
use App\Models\Income as IncomeModel;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create();
    $this->category = Category::factory()->for($this->user)->create();

    $this->actingAs($this->user);

    Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/Chicago'));
});

afterEach(fn () => Carbon::setTestNow());

function incomeForm(array $overrides = [])
{
    $component = livewire(IncomeForm::class)
        ->set('name', 'Paycheck')
        ->set('amount', '2500.00')
        ->set('type', IncomeType::EXPECTED)
        ->set('account_id', test()->account->id)
        ->set('category_id', test()->category->id)
        ->set('date', '2026-11-06');

    foreach ($overrides as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

function incomeDates(IncomeModel $income): array
{
    return $income->fresh()->series()->orderBy('date')->pluck('date')->map->toDateString()->all();
}

it('can create expected and unplanned income', function (): void {
    incomeForm(['frequency' => ''])->call('submit')->assertHasNoErrors();

    incomeForm(['name' => 'Birthday gift', 'amount' => '100.00', 'type' => IncomeType::UNPLANNED])
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->user->incomes()->where('type', IncomeType::EXPECTED)->sum('amount'))->toEqual(2500)
        ->and($this->user->incomes()->where('type', IncomeType::UNPLANNED)->sum('amount'))->toEqual(100)
        ->and($this->user->incomes()->first()->account_id)->toBe($this->account->id);
});

it('requires an account and category', function (): void {
    incomeForm(['account_id' => null, 'category_id' => null])
        ->call('submit')
        ->assertHasErrors(['account_id', 'category_id']);
});

it('resets the form after creating income so another entry is created', function (): void {
    incomeForm(['frequency' => ''])
        ->call('submit')
        ->assertSet('income', null)
        ->assertSet('name', '')
        ->assertSet('frequency', IncomeFrequency::BI_WEEKLY->value);

    incomeForm(['date' => '2026-11-20', 'frequency' => ''])->call('submit')->assertHasNoErrors();

    expect($this->user->incomes()->count())->toBe(2);
});

it('resets an edited income when the form closes', function (): void {
    $income = IncomeModel::factory()->for($this->user)->create(['name' => 'Existing paycheck']);

    livewire(IncomeForm::class)
        ->call('loadIncome', $income->id)
        ->assertSet('name', 'Existing paycheck')
        ->call('resetForm')
        ->assertSet('income', null)
        ->assertSet('name', '')
        ->assertSet('amount', '');
});

it('only allows a user to edit their own income', function (): void {
    $income = IncomeModel::factory()->for(User::factory())->create();

    livewire(IncomeForm::class)->call('loadIncome', $income->id);
})->throws(ModelNotFoundException::class);

it('can create income that was already received without creating a transaction', function (): void {
    incomeForm(['received' => true, 'frequency' => '', 'date' => '2026-10-30'])->call('submit')->assertHasNoErrors();

    $income = $this->user->incomes()->sole();

    expect($income->received)->toBeTrue()
        ->and($income->received_date->toDateString())->toBe('2026-10-30')
        ->and($income->transaction_id)->toBeNull()
        ->and($income->status)->toBe('received');
});

it('defaults to repeating every 2 weeks', function (): void {
    livewire(IncomeForm::class)
        ->assertSet('frequency', IncomeFrequency::BI_WEEKLY->value)
        ->assertSeeInOrder(['Repeats', 'Every 2 weeks', 'Every week', 'Never']);
});

it('keeps income that never repeats set to never when editing', function (): void {
    $income = IncomeModel::factory()->for($this->user)->create(['frequency' => null]);

    livewire(IncomeForm::class)
        ->call('loadIncome', $income->id)
        ->assertSet('frequency', '');
});

it('creates weekly income through the end of the year', function (): void {
    incomeForm(['frequency' => IncomeFrequency::WEEKLY->value])->call('submit')->assertHasNoErrors();

    $root = $this->user->incomes()->whereNull('parent_id')->sole();

    expect(incomeDates($root))->toBe([
        '2026-11-06', '2026-11-13', '2026-11-20', '2026-11-27',
        '2026-12-04', '2026-12-11', '2026-12-18', '2026-12-25',
    ])
        ->and($root->children()->pluck('frequency')->unique()->all())->toBe([IncomeFrequency::WEEKLY])
        ->and($root->children()->pluck('account_id')->unique()->all())->toBe([$this->account->id]);
});

it('creates biweekly income two weeks apart', function (): void {
    incomeForm(['frequency' => IncomeFrequency::BI_WEEKLY->value])->call('submit')->assertHasNoErrors();

    $root = $this->user->incomes()->whereNull('parent_id')->sole();

    expect(incomeDates($root))->toBe(['2026-11-06', '2026-11-20', '2026-12-04', '2026-12-18']);
});

it('never repeats unplanned income', function (): void {
    incomeForm(['type' => IncomeType::UNPLANNED, 'frequency' => IncomeFrequency::WEEKLY->value])
        ->call('submit')
        ->assertHasNoErrors();

    expect($this->user->incomes()->sole()->frequency)->toBeNull();
});

it('cannot create income that was already received on a future date', function (): void {
    incomeForm(['received' => true, 'frequency' => '', 'date' => '2026-11-02'])
        ->call('submit')
        ->assertHasErrors('date')
        ->assertSee("Income that was already received can't be dated in the future.");

    expect($this->user->incomes()->count())->toBe(0);
});

it('rejects an unknown frequency', function (): void {
    incomeForm(['frequency' => 'monthly'])->call('submit')->assertHasErrors('frequency');
});

describe('receiving income', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::parse('2026-11-10 12:00:00', 'America/Chicago'));

        $this->income = IncomeModel::factory()->for($this->user)->create([
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'amount' => 2500,
            'date' => '2026-11-06',
        ]);
    });

    it('creates a matching deposit as pending or cleared', function (bool $cleared, string $status): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->assertSet('received_date', '2026-11-06')
            ->set('received_date', '2026-11-07')
            ->call('markReceived', true, $cleared)
            ->assertHasNoErrors()
            ->assertDispatched('income-saved');

        $income = $this->income->fresh();

        expect($income->received)->toBeTrue()
            ->and($income->received_date->toDateString())->toBe('2026-11-07')
            ->and($income->status)->toBe($status)
            ->and($income->transaction->account_id)->toBe($this->account->id)
            ->and($income->transaction->category_id)->toBe($this->category->id)
            ->and($income->transaction->type)->toBe(TransactionType::DEPOSIT)
            ->and($income->transaction->amount)->toEqual(2500)
            ->and($income->transaction->date->toDateString())->toBe('2026-11-07')
            ->and($income->transaction->status)->toBe($cleared);
    })->with([
        'pending' => [false, 'pending'],
        'cleared' => [true, 'received'],
    ]);

    it('defaults to today for income that comes in early, and rejects a later date', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-11-04 20:00:00', 'America/Chicago'));

        $form = livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->assertSet('received_date', '2026-11-04')
            ->set('received_date', '2026-11-05')
            ->call('markReceived')
            ->assertHasErrors('received_date');

        expect($this->income->fresh()->received)->toBeFalse()
            ->and(Transaction::count())->toBe(0);

        $form->set('received_date', '2026-11-04')->call('markReceived')->assertHasNoErrors();

        expect($this->income->fresh()->transaction->date->toDateString())->toBe('2026-11-04');
    });

    it('can be marked received without a transaction', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->call('markReceived', false)
            ->assertHasNoErrors();

        expect($this->income->fresh()->status)->toBe('received')
            ->and(Transaction::count())->toBe(0);
    });

    it('needs an account to create the matching deposit', function (): void {
        $this->income->update(['account_id' => null]);

        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->call('markReceived', true)
            ->assertHasErrors('account_id');

        expect($this->income->fresh()->received)->toBeFalse();
    });

    it('marks a pending deposit as cleared', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->call('markReceived', true, false)
            ->call('loadIncome', $this->income->id)
            ->call('markCleared');

        expect($this->income->fresh()->status)->toBe('received');
    });

    it('marks income not received and deletes its deposit', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->call('markReceived', true, true)
            ->call('loadIncome', $this->income->id)
            ->call('markNotReceived');

        $income = $this->income->fresh();

        expect($income->status)->toBe('upcoming')
            ->and($income->received_date)->toBeNull()
            ->and(Transaction::count())->toBe(0);
    });

    it('deletes the linked deposit with the income', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->call('markReceived', true, true)
            ->call('loadIncome', $this->income->id)
            ->call('delete');

        expect(IncomeModel::count())->toBe(0)
            ->and(Transaction::count())->toBe(0);
    });
});

describe('recurring series', function (): void {
    beforeEach(function (): void {
        // From the start of the year the series spans 2026-01-02 through 2026-12-18.
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00', 'America/Chicago'));

        incomeForm(['frequency' => IncomeFrequency::BI_WEEKLY->value, 'date' => '2026-01-02'])->call('submit');

        $this->root = IncomeModel::whereNull('parent_id')->sole();
        $this->june = $this->root->children()->whereDate('date', '2026-06-05')->sole();
    });

    it('fills the year', function (): void {
        expect($this->root->series()->count())->toBe(26);
    });

    it('edits only this payment', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('amount', '2700.00')
            ->set('scope', 'this')
            ->call('submit')
            ->assertHasNoErrors();

        expect($this->june->fresh()->amount)->toEqual(2700)
            ->and($this->root->series()->where('amount', 2700)->count())->toBe(1);
    });

    it('edits this and future payments', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('amount', '2700.00')
            ->set('scope', 'future')
            ->call('submit')
            ->assertHasNoErrors();

        $series = $this->root->series();

        expect((clone $series)->where('amount', 2700)->count())->toBe(15)
            ->and((clone $series)->where('date', '<', '2026-06-05')->where('amount', 2500)->count())->toBe(11);
    });

    it('edits all payments in the series from any payment', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('name', 'Salary')
            ->set('scope', 'all')
            ->call('submit')
            ->assertHasNoErrors();

        expect($this->root->series()->where('name', 'Salary')->count())->toBe(26);
    });

    it('asks which payments to change only when something changed', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->call('save')
            ->assertDispatched('income-saved');

        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('amount', '2700.00')
            ->call('save')
            ->assertNotDispatched('income-saved');

        expect($this->june->fresh()->amount)->toEqual(2500);
    });

    it('rebuilds the future payments when switching to weekly, keeping received ones', function (): void {
        $received = $this->root->children()->whereDate('date', '2026-11-20')->sole();
        $received->update(['received' => true]);

        livewire(IncomeForm::class)
            ->call('loadIncome', $this->root->children()->whereDate('date', '2026-11-06')->sole()->id)
            ->set('frequency', IncomeFrequency::WEEKLY->value)
            ->set('scope', 'future')
            ->call('submit')
            ->assertHasNoErrors();

        $november_on = collect(incomeDates($this->root))->filter(fn (string $date): bool => $date >= '2026-11-01')->values()->all();

        expect($november_on)->toBe([
            '2026-11-06', '2026-11-13', '2026-11-20', '2026-11-20', '2026-11-27',
            '2026-12-04', '2026-12-11', '2026-12-18', '2026-12-25',
        ])
            ->and($received->fresh())->not->toBeNull()
            ->and($received->fresh()->frequency)->toBe(IncomeFrequency::WEEKLY);
    });

    it('turns one-time income into a series', function (): void {
        $one_time = IncomeModel::factory()->for($this->user)->create([
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'date' => '2026-12-04',
        ]);

        livewire(IncomeForm::class)
            ->call('loadIncome', $one_time->id)
            ->set('frequency', IncomeFrequency::WEEKLY->value)
            ->call('save')
            ->assertHasNoErrors();

        expect(incomeDates($one_time))->toBe(['2026-12-04', '2026-12-11', '2026-12-18', '2026-12-25']);
    });

    it('deletes only this payment', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('scope', 'this')
            ->call('delete');

        expect($this->root->series()->count())->toBe(25);
    });

    it('keeps the rest of the series together when deleting only the first payment', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->root->id)
            ->set('scope', 'this')
            ->call('delete');

        $new_root = IncomeModel::whereNull('parent_id')->sole();

        expect($new_root->date->toDateString())->toBe('2026-01-16')
            ->and($new_root->series()->count())->toBe(25);
    });

    it('deletes this and future payments', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('scope', 'future')
            ->call('delete');

        expect($this->root->series()->count())->toBe(11)
            ->and($this->root->series()->max('date'))->toStartWith('2026-05-22');
    });

    it('deletes all payments but keeps received ones', function (): void {
        $received = $this->root->children()->whereDate('date', '2026-03-13')->sole();
        $received->update(['received' => true]);

        livewire(IncomeForm::class)
            ->call('loadIncome', $this->june->id)
            ->set('scope', 'all')
            ->call('delete');

        expect(IncomeModel::pluck('id')->all())->toBe([$received->id]);
    });
});

describe('income list', function (): void {
    it('renders every month once so months switch without a request', function (): void {
        $transaction = Transaction::factory()->create([
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'status' => false,
        ]);

        IncomeModel::factory()->for($this->user)->create(['name' => 'Cleared pay', 'amount' => 1000, 'date' => '2026-11-06', 'received' => true]);
        IncomeModel::factory()->for($this->user)->create(['name' => 'Pending pay', 'amount' => 500, 'date' => '2026-11-13', 'received' => true, 'transaction_id' => $transaction->id]);
        IncomeModel::factory()->for($this->user)->create(['name' => 'Gift', 'amount' => 75, 'date' => '2026-11-20', 'type' => IncomeType::UNPLANNED]);
        IncomeModel::factory()->for($this->user)->create(['name' => 'December pay', 'amount' => 250, 'date' => '2026-12-04']);

        $component = livewire(Income::class)
            ->assertSeeInOrder(['Expected', 'Cleared pay', 'Received', 'Pending pay', 'Pending', 'Total Expected:', '$1,500.00'])
            ->assertSeeInOrder(['Unplanned', 'Gift', 'Total Unplanned:', '$75.00', 'Total Income:', '$1,575.00'])
            ->assertSee('December pay');

        expect($component->get('summaries'))->toBe([
            '2026-11' => [
                'total' => 1575.0, 'received' => 1000.0, 'pending' => 500.0, 'upcoming' => 75.0, 'unplanned' => 75.0,
                'counts' => ['total' => 3, 'received' => 1, 'pending' => 1, 'upcoming' => 1, 'unplanned' => 1],
            ],
            '2026-12' => [
                'total' => 250.0, 'received' => 0.0, 'pending' => 0.0, 'upcoming' => 250.0, 'unplanned' => 0.0,
                'counts' => ['total' => 1, 'received' => 0, 'pending' => 0, 'upcoming' => 1, 'unplanned' => 0],
            ],
        ]);
    });

    it('refreshes when income is saved', function (): void {
        $component = livewire(Income::class)->assertSet('summaries', []);

        incomeForm(['frequency' => ''])->call('submit');

        $component->dispatch('income-saved')
            ->assertSee('Paycheck');

        expect(array_keys($component->get('summaries')))->toBe(['2026-11']);
    });

    it('flags expected income that is past due as late', function (): void {
        IncomeModel::factory()->for($this->user)->create(['name' => 'Missed pay', 'date' => '2026-10-30']);

        livewire(Income::class)->assertSeeInOrder(['Missed pay', 'Late']);
    });

    it('only shows the signed-in user\'s income', function (): void {
        IncomeModel::factory()->for(User::factory())->create(['name' => 'Someone else', 'date' => '2026-11-06']);

        livewire(Income::class)
            ->assertDontSee('Someone else')
            ->assertSet('summaries', []);
    });
});

describe('dashboard card', function (): void {
    it('shows only this month\'s income, grouped', function (): void {
        IncomeModel::factory()->for($this->user)->create(['name' => 'November pay', 'amount' => 1000, 'date' => '2026-11-06']);
        IncomeModel::factory()->for($this->user)->create(['name' => 'Side gig', 'amount' => 200, 'date' => '2026-11-10', 'type' => IncomeType::UNPLANNED]);
        IncomeModel::factory()->for($this->user)->create(['name' => 'December pay', 'date' => '2026-12-04']);

        livewire(IncomeOverview::class)
            ->assertDontSee('November Income')
            ->assertSeeInOrder(['Income', 'Expected', 'November pay', 'Unplanned', 'Side gig', 'Total Income:', '$1,200.00'])
            ->assertDontSee('December pay');
    });

    it('shows an empty state', function (): void {
        livewire(IncomeOverview::class)->assertSee('No income this month...');
    });

    it('is the income card on the dashboard', function (): void {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeLivewire(IncomeOverview::class)
            ->assertDontSeeLivewire(Income::class);
    });
});

it('labels upcoming income as late once its date has passed', function (): void {
    $late = IncomeModel::factory()->for($this->user)->create(['date' => '2026-10-30']);
    $upcoming = IncomeModel::factory()->for($this->user)->create(['date' => '2026-11-20']);

    expect($late->statusLabel())->toBe('Late')
        ->and($upcoming->statusLabel())->toBe('Upcoming');
});

it('never labels unplanned income as late', function (): void {
    $unplanned = IncomeModel::factory()->for($this->user)->create([
        'name' => 'Old refund',
        'type' => IncomeType::UNPLANNED,
        'date' => '2026-10-30',
    ]);

    expect($unplanned->isLate())->toBeFalse()
        ->and($unplanned->statusLabel())->toBe('Upcoming');

    livewire(Income::class)
        ->assertSee('Old refund')
        ->assertDontSee('Late');
});

describe('linking', function (): void {
    beforeEach(function (): void {
        $this->income = IncomeModel::factory()->for($this->user)->create([
            'name' => 'Paycheck',
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'date' => '2026-09-04',
        ]);
    });

    it('shows the linked income on its transaction', function (): void {
        livewire(IncomeForm::class)
            ->call('loadIncome', $this->income->id)
            ->call('markReceived', true, true);

        $transaction = $this->income->fresh()->transaction;

        expect($transaction->income->is($this->income))->toBeTrue();

        livewire(TransactionForm::class, ['transaction' => $transaction])
            ->assertSee('Linked income · Paycheck · Sep 4')
            ->assertSee(route('income', $this->income), false);
    });

    it('does not show a linked income on other transactions', function (): void {
        $transaction = Transaction::factory()->create([
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
        ]);

        livewire(TransactionForm::class, ['transaction' => $transaction])
            ->assertDontSee('Linked income');
    });

    it('opens the income from its url, on its month', function (): void {
        $this->get(route('income', $this->income))
            ->assertOk()
            ->assertSee('income-actions-'.$this->income->id)
            ->assertSee("'2026-09'", false);

        livewire(IncomeForm::class, ['income' => $this->income])
            ->assertSet('show_income_form', true)
            ->assertSet('name', 'Paycheck');
    });

    it('forbids another user\'s income in the url', function (): void {
        $other = IncomeModel::factory()->for(User::factory())->create();

        $this->get(route('income', $other))->assertForbidden();
    });

    it('keeps working after the income from the url is deleted', function (): void {
        $page = livewire(Income::class, ['income' => $this->income]);

        $this->income->delete();

        $page->dispatch('income-saved')->assertOk();
    });
});

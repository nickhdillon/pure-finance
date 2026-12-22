<?php

declare(strict_types=1);

use App\Models\Tag;
use App\Models\User;
use App\Models\Report;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Livewire\BillForm;
use App\Livewire\Reports;
use App\Livewire\TagTable;
use App\Livewire\ReportForm;
use App\Livewire\CategoryForm;
use App\Livewire\CategoryTable;
use App\Models\PlannedExpense;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Enums\TransactionType;
use App\Livewire\SavingsGoalForm;
use App\Livewire\TransactionForm;
use App\Livewire\TransactionTable;
use App\Enums\BillFrequency;
use App\Livewire\PlannedSpendingForm;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use function Pest\Livewire\livewire;

/*
 * Every test acts as $this->user and aims at something owned by $this->other.
 */
beforeEach(function () {
    $this->withoutDefer();

    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create();
    $this->category = Category::factory()->for($this->user)->create(['name' => 'Mine']);

    $this->other = User::factory()->create();
    $this->other_account = Account::factory()->for($this->other)->create(['name' => 'Their Secret Account']);
    $this->other_category = Category::factory()->for($this->other)->create(['name' => 'Theirs']);
    $this->other_transaction = Transaction::factory()->for($this->other_account)->create([
        'category_id' => $this->other_category->id,
        'status' => false,
    ]);
    $this->other_tag = Tag::factory()->for($this->other)->create(['name' => 'Shared Name']);
    $this->other_report = Report::factory()->for($this->other)->create();

    $this->actingAs($this->user);
});

describe('actions', function () {
    it('cannot toggle another user\'s transaction status', function () {
        livewire(TransactionTable::class)
            ->call('toggleStatus', $this->other_transaction->id)
            ->assertForbidden();

        expect($this->other_transaction->fresh()->status)->toBeFalse();
    });

    it('cannot delete another user\'s transaction from the table', function () {
        livewire(TransactionTable::class)
            ->call('delete', $this->other_transaction->id)
            ->assertForbidden();

        expect($this->other_transaction->fresh())->not->toBeNull();
    });

    it('cannot delete another user\'s tag', function () {
        expect(fn () => livewire(TagTable::class)
                ->call('delete', $this->other_tag->id))
            ->toThrow(ModelNotFoundException::class);

        expect($this->other_tag->fresh())->not->toBeNull();
    });

    it('cannot delete another user\'s category', function () {
        expect(fn () => livewire(CategoryTable::class)
                ->call('delete', $this->other_category->id))
            ->toThrow(ModelNotFoundException::class);

        expect($this->other_category->fresh())->not->toBeNull();
    });

    it('cannot delete another user\'s report', function () {
        expect(fn () => livewire(Reports::class)
                ->call('delete', $this->other_report->id))
            ->toThrow(ModelNotFoundException::class);

        expect($this->other_report->fresh())->not->toBeNull();
    });

    it('cannot rename another user\'s category', function () {
        expect(fn () => livewire(CategoryForm::class)
                ->set('category', ['id' => $this->other_category->id, 'name' => 'Theirs', 'parent_id' => null])
                ->set('name', 'Hacked')
                ->call('submit'))
            ->toThrow(ModelNotFoundException::class);

        expect($this->other_category->fresh()->name)->toBe('Theirs');
    });

    it('can still delete its own tag, category and report', function () {
        $tag = Tag::factory()->for($this->user)->create();
        // No category or tag, so deleting those below can't cascade to the report.
        $report = Report::factory()->for($this->user)->create(['category_id' => null, 'tag_id' => null]);

        livewire(TagTable::class)->call('delete', $tag->id)->assertOk();
        livewire(Reports::class)->call('delete', $report->id)->assertOk();
        livewire(CategoryTable::class)->call('delete', $this->category->id)->assertOk();

        expect($tag->fresh())->toBeNull()
            ->and($this->category->fresh())->toBeNull()
            ->and($report->fresh())->toBeNull();
    });
});

describe('pages', function () {
    it('cannot view another user\'s report', function () {
        $this->get(route('report-view', $this->other_report))->assertForbidden();
    });

    it('cannot print another user\'s report', function () {
        $this->get(route('print-report', $this->other_report))->assertForbidden();
    });

    it('cannot view another user\'s planned expense', function () {
        $expense = PlannedExpense::factory()->for($this->other_category)->create();

        $this->get(route('planned-expense-view', $expense))->assertForbidden();
    });

    it('can still view its own report and planned expense', function () {
        $report = Report::factory()->for($this->user)->create();
        $expense = PlannedExpense::factory()->for($this->category)->create();

        $this->get(route('report-view', $report))->assertOk();
        $this->get(route('planned-expense-view', $expense))->assertOk();
    });
});

describe('form fields', function () {
    it('cannot add a transaction to another user\'s account or category', function () {
        livewire(TransactionForm::class)
            ->set('account_id', $this->other_account->id)
            ->set('payee', 'Sneaky')
            ->set('type', TransactionType::DEPOSIT)
            ->set('amount', 100)
            ->set('category_id', $this->other_category->id)
            ->set('date', now('America/Chicago'))
            ->set('status', true)
            ->call('submit')
            ->assertHasErrors(['account_id', 'category_id']);

        expect($this->other_account->transactions()->count())->toBe(1);
    });

    it('cannot transfer into another user\'s account', function () {
        livewire(TransactionForm::class)
            ->set('account_id', $this->account->id)
            ->set('type', TransactionType::TRANSFER)
            ->set('transfer_to', $this->other_account->id)
            ->assertNotSet('payee', 'Their Secret Account')
            ->set('amount', 100)
            ->set('category_id', $this->category->id)
            ->set('date', now('America/Chicago'))
            ->set('status', true)
            ->call('submit')
            ->assertHasErrors(['transfer_to']);

        expect($this->other_account->transactions()->count())->toBe(1);
    });

    it('only attaches its own tags to a transaction', function () {
        $own_tag = Tag::factory()->for($this->user)->create(['name' => 'Shared Name']);

        livewire(TransactionForm::class)
            ->set('account_id', $this->account->id)
            ->set('payee', 'Coffee shop')
            ->set('type', TransactionType::DEBIT)
            ->set('amount', 5)
            ->set('category_id', $this->category->id)
            ->set('date', now('America/Chicago'))
            ->set('status', true)
            ->set('tags', ['Shared Name'])
            ->call('submit')
            ->assertHasNoErrors();

        $transaction = $this->account->transactions()->latest('id')->first();

        expect($transaction->tags->pluck('id')->all())->toBe([$own_tag->id]);
    });

    it('cannot put a bill on another user\'s account or category', function () {
        livewire(BillForm::class)
            ->set('account_id', $this->other_account->id)
            ->set('name', 'Sneaky bill')
            ->set('type', TransactionType::DEBIT)
            ->set('category_id', $this->other_category->id)
            ->set('amount', 100)
            ->set('date', now()->toDateString())
            ->set('frequency', BillFrequency::MONTHLY)
            ->call('submit')
            ->assertHasErrors(['account_id', 'category_id']);
    });

    it('cannot save a savings goal in another user\'s account', function () {
        livewire(SavingsGoalForm::class)
            ->set('account_id', $this->other_account->id)
            ->set('name', 'Sneaky goal')
            ->set('goal_amount', 1000)
            ->set('monthly_contribution', 100)
            ->call('submit')
            ->assertHasErrors(['account_id']);
    });

    it('cannot plan spending against another user\'s category', function () {
        livewire(PlannedSpendingForm::class)
            ->set('name', 'Sneaky plan')
            ->set('category_id', $this->other_category->id)
            ->set('monthly_amount', 80)
            ->call('submit')
            ->assertHasErrors(['category_id']);
    });

    it('cannot build a report from another user\'s account, category or tag', function () {
        Prism::fake([TextResponseFake::make()->withText('Report')]);

        livewire(ReportForm::class)
            ->set('account_id', $this->other_account->id)
            ->set('category_id', $this->other_category->id)
            ->set('tag_id', $this->other_tag->id)
            ->set('date_range', ['start' => now()->subMonth(), 'end' => now()])
            ->call('submit')
            ->assertHasErrors(['account_id', 'category_id', 'tag_id']);
    });
});

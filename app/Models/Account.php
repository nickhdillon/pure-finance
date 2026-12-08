<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\TransactionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Account extends Model
{
    /** @use HasFactory<\Database\Factories\AccountFactory> */
    use HasFactory;
    use Sluggable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'type',
        'name',
        'slug',
        'balance',
        'initial_balance',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
        ];
    }

    /**
     * Return the sluggable configuration array for this model.
     *
     * @return array
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name'
            ]
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function savings_goals(): HasMany
    {
        return $this->hasMany(SavingsGoal::class);
    }

    public function recalculateBalance(): void
    {
        DB::transaction(function (): void {
            $account = Account::whereKey($this->getKey())->lockForUpdate()->first();

            $cutoff = now('America/Chicago')->toDateString();

            $total_credits = $account->transactions()
                ->where('date', '<=', $cutoff)
                ->whereIn('type', TransactionType::inflows())
                ->sum('amount');

            $total_debits = $account->transactions()
                ->where('date', '<=', $cutoff)
                ->whereIn('type', TransactionType::outflows())
                ->sum('amount');

            $account->update(['balance' => $account->balanceFrom($total_credits, $total_debits)]);
        });
    }

    /**
     * The balance after applying the given credit and debit totals to the initial balance.
     * For debt accounts this is the amount owed, as a positive number.
     */
    public function balanceFrom(float $credits, float $debits): float
    {
        $initial = (float) $this->initial_balance;

        return $this->type->isDebt()
            ? $initial + $debits - $credits
            : $initial + $credits - $debits;
    }

    /**
     * How a balance counts toward net worth: what is owed on a debt account counts against it.
     */
    public function netWorthFrom(float $balance): float
    {
        return $this->type->isDebt() ? -$balance : $balance;
    }
}

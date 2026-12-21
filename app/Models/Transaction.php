<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransactionType;
use App\Enums\RecurringFrequency;
use App\Models\Concerns\HasPaymentBreakdown;
use Illuminate\Database\Eloquent\Model;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Transaction extends Model
{
    /** @use HasFactory<\Database\Factories\TransactionFactory> */
    use HasFactory;
    use HasPaymentBreakdown;
    use Sluggable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'account_id',
        'category_id',
        'type',
        'transfer_to',
        'amount',
        'payee',
        'slug',
        'date',
        'notes',
        'attachments',
        'status',
        'is_recurring',
        'frequency',
        'recurring_end',
        'parent_id',
        'posted_at'
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'date' => 'date',
            'attachments' => 'array',
            'status' => 'bool',
            'is_recurring' => 'bool',
            'frequency' => RecurringFrequency::class,
            'recurring_end' => 'date',
            'posted_at' => 'datetime'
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
                'source' => 'payee'
            ]
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Transaction $transaction): void {
            Account::find($transaction->account_id)?->recalculateBalance();
        });

        static::updated(function (Transaction $transaction): void {
            if ($transaction->wasChanged('account_id')) {
                Account::find($transaction->getOriginal('account_id'))?->recalculateBalance();
            }

            Account::find($transaction->account_id)?->recalculateBalance();
        });

        static::deleted(function (Transaction $transaction): void {
            Account::find($transaction->account_id)?->recalculateBalance();

            // The database cascades the delete to the matching credit (and to recurring copies and
            // their credits) without model events, so the receiving account is recalculated here.
            if ($transaction->transfer_to && $transaction->transfer_to !== $transaction->account_id) {
                Account::find($transaction->transfer_to)?->recalculateBalance();
            }
        });
    }

    /**
     * What the account this pays into is credited. A mortgage payment only pays down the
     * principal: interest and escrow go to the lender, not toward the balance.
     */
    public function amountToTransferAccount(): float
    {
        return $this->principal ?? (float) $this->amount;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /**
     * The income this deposit was logged for, when it was marked received.
     */
    public function income(): HasOne
    {
        return $this->hasOne(Income::class);
    }
}

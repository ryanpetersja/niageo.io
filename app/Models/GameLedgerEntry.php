<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Real money in and out (docs/game.md). amount is signed: income is positive,
 * an expense negative, an adjustment either way.
 */
class GameLedgerEntry extends Model
{
    public const KIND_INCOME = 'income';
    public const KIND_EXPENSE = 'expense';
    public const KIND_ADJUSTMENT = 'adjustment';

    public const KINDS = [
        self::KIND_INCOME => 'Income',
        self::KIND_EXPENSE => 'Expense',
        self::KIND_ADJUSTMENT => 'Adjustment',
    ];

    protected $fillable = [
        'kind',
        'amount',
        'entry_date',
        'memo',
        'category',
        'client_id',
        'source_type',
        'source_id',
        'source_key',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'entry_date' => 'date',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** Rows written by a person, which a person may also delete. */
    public function getIsManualAttribute(): bool
    {
        return $this->source_key === null;
    }

    public function scopeSince($query, $date)
    {
        return $date ? $query->whereDate('entry_date', '>=', $date) : $query;
    }
}

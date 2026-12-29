<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Something that happened in the business and waits for a move (docs/game.md).
 */
class GameEvent extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_DISMISSED = 'dismissed';
    public const STATUS_EXPIRED = 'expired';

    public const SEVERITIES = ['info' => 0, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];

    protected $fillable = [
        'type',
        'status',
        'severity',
        'title',
        'summary',
        'client_id',
        'source_type',
        'source_id',
        'value',
        'relationship_delta',
        'options',
        'chosen_option',
        'snoozed_until',
        'due_at',
        'resolved_at',
        'meta',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'relationship_delta' => 'integer',
        'options' => 'array',
        'meta' => 'array',
        'snoozed_until' => 'datetime',
        'due_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function actions(): HasMany
    {
        return $this->hasMany(GameAction::class)->orderByDesc('id');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /** Open and not snoozed: what the board shows. */
    public function scopeOnTheBoard($query)
    {
        return $query->open()->where(function ($q) {
            $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now());
        });
    }

    public function option(string $key): ?array
    {
        foreach ((array) $this->options as $option) {
            if (($option['key'] ?? null) === $key) {
                return $option;
            }
        }

        return null;
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isSnoozed(): bool
    {
        return $this->snoozed_until !== null && $this->snoozed_until->isFuture();
    }

    public function isPastDue(): bool
    {
        return $this->isOpen() && $this->due_at !== null && $this->due_at->isPast();
    }

    /** money (in), cost (out), infra, or relationship: how the card is drawn. */
    public function getKindAttribute(): string
    {
        return match ($this->type) {
            'bill_due' => 'cost',
            'monitor_down' => 'infra',
            'client_quiet' => 'relationship',
            'client_request' => $this->value !== null && (float) $this->value > 0 ? 'money' : 'relationship',
            default => 'money',
        };
    }

    public function getSeverityRankAttribute(): int
    {
        return self::SEVERITIES[$this->severity] ?? 2;
    }
}

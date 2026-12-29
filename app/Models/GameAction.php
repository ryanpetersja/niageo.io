<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The move chosen for an event, and what was done about it (docs/game.md).
 */
class GameAction extends Model
{
    public const KIND_EMAIL = 'email';
    public const KIND_MARK_PAID = 'mark_paid';
    public const KIND_SNOOZE = 'snooze';
    public const KIND_DISMISS = 'dismiss';
    public const KIND_NOTE = 'note';
    public const KIND_LINK = 'link';
    public const KIND_CANCEL_INVOICE = 'cancel_invoice';
    public const KIND_STOP_SERVICE = 'stop_service';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'game_event_id',
        'option_key',
        'kind',
        'status',
        'to_email',
        'to_name',
        'subject',
        'body',
        'ai_meta',
        'points',
        'relationship_delta',
        'performed_by',
        'performed_at',
        'error',
    ];

    protected $casts = [
        'ai_meta' => 'array',
        'points' => 'integer',
        'relationship_delta' => 'integer',
        'performed_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GameEvent::class, 'game_event_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function getOptionLabelAttribute(): string
    {
        return $this->event?->option($this->option_key)['label'] ?? ucfirst(str_replace('_', ' ', $this->option_key));
    }
}

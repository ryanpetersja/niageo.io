<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a client relationship stands in the game (docs/game.md).
 */
class GameClientStat extends Model
{
    public const START_SCORE = 60;
    public const MIN_SCORE = 10;
    public const MAX_SCORE = 100;

    protected $fillable = [
        'client_id',
        'relationship_score',
        'last_contact_at',
        'moves',
        'goodwill_moves',
    ];

    protected $casts = [
        'relationship_score' => 'integer',
        'last_contact_at' => 'datetime',
        'moves' => 'integer',
        'goodwill_moves' => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public static function for(Client|int $client): self
    {
        $id = $client instanceof Client ? $client->id : $client;

        $stat = static::firstOrCreate(['client_id' => $id], ['relationship_score' => self::START_SCORE]);

        return $stat->wasRecentlyCreated ? $stat->refresh() : $stat;
    }

    public static function levelFor(int $score): string
    {
        return match (true) {
            $score >= 85 => 'Platinum',
            $score >= 70 => 'Gold',
            $score >= 50 => 'Silver',
            default => 'Bronze',
        };
    }

    public function getLevelAttribute(): string
    {
        return self::levelFor($this->relationship_score);
    }

    /** Moves the score and keeps it inside its bounds. */
    public function adjust(int $delta, bool $contact = true): void
    {
        $this->relationship_score = max(self::MIN_SCORE, min(self::MAX_SCORE, $this->relationship_score + $delta));
        if ($contact) {
            $this->last_contact_at = now();
        }
        $this->save();
    }
}

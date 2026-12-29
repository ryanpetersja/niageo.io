<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The one row of player settings and progress (docs/game.md).
 */
class GameState extends Model
{
    protected $fillable = [
        'opening_balance',
        'opening_balance_at',
        'currency',
        'auto_send_emails',
        'decay_days',
        'monthly_target',
        'xp',
        'streak_days',
        'best_streak',
        'last_cleared_on',
        'last_scanned_at',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'opening_balance_at' => 'date',
        'auto_send_emails' => 'boolean',
        'decay_days' => 'integer',
        'monthly_target' => 'decimal:2',
        'xp' => 'integer',
        'streak_days' => 'integer',
        'best_streak' => 'integer',
        'last_cleared_on' => 'date',
        'last_scanned_at' => 'datetime',
    ];

    public static function current(): self
    {
        // A row made just now is read back, so the table's defaults (decay days, xp) are on it.
        return static::first() ?? static::create(['opening_balance_at' => now()->toDateString()])->refresh();
    }

    /** Level 1 at 0 XP, level 2 at 100, level 3 at 400, level 4 at 900 ... */
    public static function levelFor(int $xp): int
    {
        return (int) floor(sqrt(max(0, $xp) / 100)) + 1;
    }

    public static function xpForLevel(int $level): int
    {
        return (int) (($level - 1) ** 2 * 100);
    }

    public function getLevelAttribute(): int
    {
        return self::levelFor($this->xp);
    }

    public function getNextLevelXpAttribute(): int
    {
        return self::xpForLevel($this->level + 1);
    }

    /** How far through the current level, 0 to 100. */
    public function getLevelProgressAttribute(): int
    {
        $from = self::xpForLevel($this->level);
        $to = $this->next_level_xp;

        return $to > $from ? (int) round(($this->xp - $from) / ($to - $from) * 100) : 100;
    }

    public function getLevelNameAttribute(): string
    {
        return match (true) {
            $this->level >= 10 => 'Mogul',
            $this->level >= 7 => 'Partner',
            $this->level >= 5 => 'Operator',
            $this->level >= 3 => 'Builder',
            default => 'Founder',
        };
    }
}

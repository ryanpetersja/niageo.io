<?php

namespace App\Services\Game;

use App\Models\GameEvent;

/**
 * XP for a move (docs/game.md, section 6): the option's points, more for
 * urgency, plus one point per $50 of money the event brings in, up to 100.
 */
class GameScoring
{
    public const SEVERITY_BONUS = ['info' => 0, 'low' => 0, 'medium' => 5, 'high' => 15, 'critical' => 30];

    public static function pointsFor(int $optionPoints, GameEvent $event): int
    {
        if ($optionPoints <= 0) {
            return 0;
        }
        $value = max(0.0, (float) ($event->value ?? 0));

        return $optionPoints + (self::SEVERITY_BONUS[$event->severity] ?? 0) + min(100, (int) floor($value / 50));
    }
}

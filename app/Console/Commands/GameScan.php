<?php

namespace App\Console\Commands;

use App\Services\Game\GameLedger;
use App\Services\Game\GameScanner;
use Illuminate\Console\Command;

class GameScan extends Command
{
    protected $signature = 'game:scan {--backfill : Also fill the ledger from payments and bill payments already recorded}';

    protected $description = 'Turn what is happening in the business into moves on the game board (docs/game.md)';

    public function handle(GameScanner $scanner, GameLedger $ledger): int
    {
        if ($this->option('backfill')) {
            $this->info('Ledger rows added: '.$ledger->backfill());
        }
        $counts = $scanner->scan();
        $this->info("Events created: {$counts['created']}, resolved by themselves: {$counts['resolved']}");

        return self::SUCCESS;
    }
}

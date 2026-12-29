<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('billing:generate')->dailyAt('06:00');
        $schedule->command('invoices:mark-overdue')->dailyAt('08:00');
        $schedule->command('subscriptions:refresh')->dailyAt('08:00');
        $schedule->command('uptime:check')->everyMinute();
        // The game board (docs/game.md): events from invoices, bills, monitors and quiet clients.
        $schedule->command('game:scan')->hourly();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

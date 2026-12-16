<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Console\Commands\SendJourneyReminders;
use App\Console\Commands\NormalizeLocations;
use App\Console\Commands\CheckSavedSearches;
use App\Console\Commands\OptimizeStoredImages;
use App\Console\Commands\ExpireListings;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        SendJourneyReminders::class,
        NormalizeLocations::class,
        CheckSavedSearches::class,
        OptimizeStoredImages::class,
        ExpireListings::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('listings:expire')->dailyAt('07:00')->withoutOverlapping();
        $schedule->command('journey:send-reminders')->dailyAt('08:00');
        $schedule->command('saved-searches:check')->hourly();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

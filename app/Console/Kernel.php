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
    private const NAIROBI = 'Africa/Nairobi';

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
        $schedule->command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping(30);
        $schedule->command('db:backup')->dailyAt('02:30')->timezone(self::NAIROBI)->withoutOverlapping(60);
        $schedule->command('admin:daily-summary')->dailyAt('07:00')->timezone(self::NAIROBI);
        $schedule->command('invoices:follow-up')->dailyAt('09:00')->timezone(self::NAIROBI);
        $schedule->command('users:remind-phone')->dailyAt('09:30')->timezone(self::NAIROBI);
        $schedule->command('sellers:weekly-report')->weeklyOn(1, '12:00')->timezone(self::NAIROBI);
        $schedule->command('listings:ask-available')->dailyAt('14:00')->timezone(self::NAIROBI);
        $schedule->command('favourites:price-drops')->dailyAt('17:00')->timezone(self::NAIROBI);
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

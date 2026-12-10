<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    const QUEUE_MAX_JOBS = 500;

    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('check:failed-jobs')->everyFifteenMinutes();
        $schedule->command('queue:monitor', [
            'redis:' . config('queue.connections.redis.queue'),
            '--max=' . self::QUEUE_MAX_JOBS,
        ])->everyFifteenMinutes();
        $schedule->command('clear:accessToken')->hourly();
        $schedule->command('clear:log')->hourly();

        $schedule->command('telescope:prune')->daily();
        $schedule->command('passport:purge')->dailyAt('3:10');
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}

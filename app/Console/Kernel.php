<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Seguridad y minimización de datos (requiere el cron de Laravel en el servidor:
        // * * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1)
        $schedule->command('sanctum:prune-expired --hours=24')->daily();
        $schedule->command('seguridad:limpiar')->daily();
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

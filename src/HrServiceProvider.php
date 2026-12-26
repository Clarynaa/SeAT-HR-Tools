<?php

namespace Clarynaa\Hr;

use Illuminate\Console\Scheduling\Schedule;
use Seat\Services\AbstractSeatPlugin;

class HrServiceProvider extends AbstractSeatPlugin
{
    public function register(): void
    {
        $this->registerPermissions(__DIR__.'/../config/permissions.php');
        $this->mergeConfigFrom(__DIR__.'/../config/sidebar.php', 'package.sidebar');
        $this->mergeConfigFrom(__DIR__.'/../config/hr.php', 'seat-hr');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hr');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([SyncBlacklist::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                if (config('seat-hr.squad_id')) {
                    $schedule->command('hr:sync-blacklist')->everyFiveMinutes()->withoutOverlapping(10);
                }
            });
        }
    }

    public function getName(): string { return 'HR Tools'; }
    public function getPackagistVendorName(): string { return 'clarynaa'; }
    public function getPackagistPackageName(): string { return 'seat-hr-tools'; }
    public function getPackageRepositoryUrl(): string { return 'https://github.com/Clarynaa/SeAT-HR-Tools'; }
}

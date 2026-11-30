<?php

namespace Modules\Notice\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Notice\Console\NotifyNoticeRecipients;
use Modules\Notice\Console\PublishScheduledNotices;

class NoticeServiceProvider extends ServiceProvider
{
    protected $moduleName = 'Notice';

    protected $moduleNameLower = 'notice';

    public function boot()
    {
        $this->registerConfig();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        $this->loadViewsFrom(module_path($this->moduleName, 'Resources/views'), $this->moduleNameLower);

        if ($this->app->runningInConsole()) {
            $this->commands([PublishScheduledNotices::class, NotifyNoticeRecipients::class]);
        }

        // Needs the server cron: * * * * * php artisan schedule:run
        $this->app->booted(function () {
            $this->app->make(Schedule::class)
                ->command('notice:publish-scheduled')
                ->everyMinute()
                ->withoutOverlapping();
        });
    }

    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower.'.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    public function provides()
    {
        return [];
    }
}

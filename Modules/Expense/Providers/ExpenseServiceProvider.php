<?php

namespace Modules\Expense\Providers;

use Illuminate\Support\ServiceProvider;

class ExpenseServiceProvider extends ServiceProvider
{
    protected $moduleName = 'Expense';

    protected $moduleNameLower = 'expense';

    public function boot()
    {
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        $this->loadViewsFrom(module_path($this->moduleName, 'Resources/views'), $this->moduleNameLower);
    }

    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function provides()
    {
        return [];
    }
}

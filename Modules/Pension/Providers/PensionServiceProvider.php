<?php

namespace Modules\Pension\Providers;

use Illuminate\Support\ServiceProvider;

class PensionServiceProvider extends ServiceProvider
{
    protected $moduleName = 'Pension';

    protected $moduleNameLower = 'pension';

    public function boot()
    {
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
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

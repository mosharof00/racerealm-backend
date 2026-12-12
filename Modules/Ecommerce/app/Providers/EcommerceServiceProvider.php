<?php

namespace Modules\Ecommerce\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class EcommerceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Ecommerce';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'ecommerce';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Register services.
     */
    public function register(): void
    {
        parent::register();

        $configPath = module_path($this->name, 'config/config.php');
        if (file_exists($configPath)) {
            $this->mergeConfigFrom($configPath, $this->nameLower);
        }

        $helperFile = module_path($this->name, 'app/Helpers/helpers.php');
        if (file_exists($helperFile)) {
            require_once $helperFile;
        }
    }
}

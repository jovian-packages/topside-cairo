<?php

namespace Jovian\Graphics\Cairo\Providers;

use ReflectionException;
use Surface\Fonts\TextSettingManager;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Graphics\Cairo\Fonts\CairoText;
use Jovian\Graphics\Cairo\Images\CairoImageBridge;
use Jovian\Graphics\Cairo\Painting\CairoPaintingBridge;

class CairoServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->mergeConfigs();
        $this->registerSingletons();
        $this->registerTextSetter();
    }

    public function boot(): void
    {
        $this->publishConfigs();
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 2).'/config';

        return ['painting.libraries.cairo' => "{$dir}/cairo.php"];
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {
            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton(
            'painting-bridge:cairo',
            fn(FrameworkCore $app) => new CairoPaintingBridge($app),
        );

        $this->app->registerSingleton(
            'image-bridge:cairo',
            fn(FrameworkCore $app) => new CairoImageBridge($app),
        );
    }

    /**
     * Adds this library's text setting driver to topside's manager under the painting bridge's name,
     * so an app that paints with Cairo sets its text with the library Cairo's config names.
     */
    protected function registerTextSetter(): void
    {
        $this->callAfterResolving(
            TextSettingManager::class,
            fn(TextSettingManager $setters) => $setters->extend(
                'cairo',
                fn(FrameworkCore $app) => new CairoText($app),
            ),
        );
    }
}

<?php

namespace Jovian\Graphics\Cairo\Painting;

use Surface\Fonts\FontsServiceProvider;
use Jovian\Graphics\Cairo\Providers\CairoServiceProvider;
use Surface\Painting\PaintingLibraryConnectionBridge;
use Jovian\Fonts\FreeType\Providers\FreeTypeServiceProvider;
use Surface\Contracts\Painting\Painter as PainterContract;

class CairoPaintingBridge extends PaintingLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var CairoPaintingAPI $api */
        $api = $this->api;

        if (!$api->available()) {
            $this->logFailure('Cairo painting library is not available: ext-cairo is not loaded.');

            return false;
        }

        if ($this->occupied()) {
            return true;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->paintersPrepared()) {
            $this->logFailure('Cairo painting library refused to go offline: a painter still holds a target.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    /**
     * A Cairo painter opens the font of each run it draws through FreeType's font loading driver,
     * which the FreeType package's provider adds to the Fonts component's manager; this package's
     * provider adds Cairo's text setting driver, which opens the app's fonts as the bridge comes
     * online.
     */
    public static function paintingSideProviders(): array
    {
        return [FontsServiceProvider::class, FreeTypeServiceProvider::class, CairoServiceProvider::class];
    }

    /**
     * The library that draws Cairo's text, as config.painting.libraries.cairo.internal_font_driver
     * names it: 'cairo' or 'pango'. A painting thread or worker process reads the app's config too.
     */
    public function internalFontDriver(): string
    {
        return (string) ($this->app['config']['painting.libraries.cairo.internal_font_driver'] ?? 'cairo');
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new CairoPaintingAPI();
    }

    protected function factoryPainter(string $name): ?PainterContract
    {
        return new CairoPainter($name, $this);
    }
}

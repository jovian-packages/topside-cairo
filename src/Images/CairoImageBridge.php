<?php

namespace Jovian\Graphics\Cairo\Images;

use Surface\Images\DecodedImage;
use Surface\Images\ImagesLibraryConnectionBridge;

class CairoImageBridge extends ImagesLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var CairoImagesAPI $api */
        $api = $this->api;

        if (!$api->available()) {
            $this->logFailure('Cairo image library is not available: ext-cairo is not loaded.');

            return false;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->imagesLoaded()) {
            $this->logFailure('Cairo image library refused to go offline: an image still holds its pixels.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new CairoImagesAPI();
    }

    protected function factoryImage(string $path): ?DecodedImage
    {
        return new CairoDecodedImage($path, $this);
    }
}

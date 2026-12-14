<?php

namespace Jovian\Graphics\Cairo\Images;

use cairo_surface_t;
use Surface\Images\DecodedImage;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\StateMachines\ImageLoaded;

/**
 * An image file read by Cairo. Its image surface owns the pixels.
 */
class CairoDecodedImage extends DecodedImage
{
    protected ?cairo_surface_t $native = null;

    protected function decode(): ?ImageLoaded
    {
        $results = null;
        /** @var CairoImagesAPI $api */
        $api = $this->bridge->api();
        $surface = $api->readPng($this->path);

        if (!is_null($surface)) {
            $this->native = $surface;
            $results = new ImageLoaded(
                $api->width($surface),
                $api->height($surface),
                new PixelMemory($api->address($surface), $api->stride($surface)),
            );
        }

        return $results;
    }

    protected function free(): void
    {
        if (!is_null($this->native)) {
            /** @var CairoImagesAPI $api */
            $api = $this->bridge->api();
            $api->destroy($this->native);
            $this->native = null;
        }
    }
}

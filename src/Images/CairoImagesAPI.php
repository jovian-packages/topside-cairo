<?php

namespace Jovian\Graphics\Cairo\Images;

use cairo_surface_t;
use Surface\Images\ImagesAPI;

/**
 * Holds every ext-cairo call the image decoder makes.
 */
class CairoImagesAPI extends ImagesAPI
{
    public function available(): bool
    {
        return extension_loaded('cairo');
    }

    /**
     * The PNG read by Cairo as an ARGB32 image surface. Cairo reads a PNG with no alpha as RGB24 and a
     * 16-bit one as a float format; either is painted once into a new ARGB32 surface. Null when Cairo
     * refuses the file or the copy.
     */
    public function readPng(string $path): ?cairo_surface_t
    {
        $results = null;
        $surface = cairo_image_surface_create_from_png($path);

        if (!is_null($surface) && cairo_surface_status($surface) === CAIRO_STATUS_SUCCESS) {
            $results = cairo_image_surface_get_format($surface) === CAIRO_FORMAT_ARGB32
                ? $surface
                : $this->copyToArgb32($surface);
        }

        if (!is_null($surface) && $results !== $surface) {
            cairo_surface_destroy($surface);
        }

        if (!is_null($results)) {
            cairo_surface_flush($results);
        }

        return $results;
    }

    public function address(cairo_surface_t $surface): int
    {
        return (int) cairo_image_surface_get_data($surface);
    }

    public function width(cairo_surface_t $surface): int
    {
        return cairo_image_surface_get_width($surface);
    }

    public function height(cairo_surface_t $surface): int
    {
        return cairo_image_surface_get_height($surface);
    }

    public function stride(cairo_surface_t $surface): int
    {
        return cairo_image_surface_get_stride($surface);
    }

    public function destroy(cairo_surface_t $surface): void
    {
        cairo_surface_destroy($surface);
    }

    private function copyToArgb32(cairo_surface_t $source): ?cairo_surface_t
    {
        $results = null;
        $copy = cairo_image_surface_create(
            CAIRO_FORMAT_ARGB32,
            cairo_image_surface_get_width($source),
            cairo_image_surface_get_height($source),
        );

        if (!is_null($copy) && cairo_surface_status($copy) === CAIRO_STATUS_SUCCESS) {
            $cr = cairo_create($copy);
            cairo_set_operator($cr, CAIRO_OPERATOR_SOURCE);
            cairo_set_source_surface($cr, $source, 0.0, 0.0);
            cairo_paint($cr);
            cairo_destroy($cr);
            $results = $copy;
        } elseif (!is_null($copy)) {
            cairo_surface_destroy($copy);
        }

        return $results;
    }
}

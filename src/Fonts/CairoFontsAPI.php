<?php

namespace Jovian\Graphics\Cairo\Fonts;

use FT_Face;
use cairo_t;
use cairo_surface_t;
use cairo_font_face_t;
use cairo_text_extents_t;
use cairo_font_extents_t;
use cairo_user_data_key_t;

/**
 * Holds every ext-cairo call this package's font work makes: a Cairo face over a FreeType face, and
 * measuring text in it.
 */
class CairoFontsAPI
{
    /**
     * A Cairo face reading the FreeType face, with FreeType's default load flags; Cairo answers the
     * face it already made for the same FreeType face, with one more reference.
     */
    public function faceForFreeType(FT_Face $face): ?cairo_font_face_t
    {
        $results = cairo_ft_font_face_create_for_ft_face($face->pointer(), FT_LOAD_DEFAULT);

        if (!is_null($results) && cairo_font_face_status($results) !== CAIRO_STATUS_SUCCESS) {
            cairo_font_face_destroy($results);
            $results = null;
        }

        return $results;
    }

    public function userData(cairo_font_face_t $face, cairo_user_data_key_t $key): mixed
    {
        return cairo_font_face_get_user_data($face, $key);
    }

    /**
     * Attaches $data to the face; Cairo calls $destroy with it when it frees the face.
     */
    public function attach(cairo_font_face_t $face, cairo_user_data_key_t $key, mixed $data, callable $destroy): bool
    {
        return cairo_font_face_set_user_data($face, $key, $data, $destroy) === CAIRO_STATUS_SUCCESS;
    }

    public function destroyFace(cairo_font_face_t $face): void
    {
        cairo_font_face_destroy($face);
    }

    /**
     * A one-pixel surface and its context, to measure text on.
     *
     * @return array{surface: cairo_surface_t, cr: cairo_t}
     */
    public function scratch(): array
    {
        $surface = cairo_image_surface_create(CAIRO_FORMAT_ARGB32, 1, 1);

        return ['surface' => $surface, 'cr' => cairo_create($surface)];
    }

    /**
     * @param array{surface: cairo_surface_t, cr: cairo_t} $scratch
     */
    public function destroyScratch(array $scratch): void
    {
        cairo_destroy($scratch['cr']);
        cairo_surface_destroy($scratch['surface']);
    }

    /**
     * The UTF-8 $text's advance in $face at $size, and the face's ascent and descent there, as Cairo
     * measures them in user space with its default font options; both extents are positive.
     *
     * @return array{advance: float, ascent: float, descent: float}
     */
    public function measure(cairo_t $cr, cairo_font_face_t $face, float $size, string $text): array
    {
        $text_extents = new cairo_text_extents_t();
        $font_extents = new cairo_font_extents_t();

        cairo_set_font_face($cr, $face);
        cairo_set_font_size($cr, $size);
        cairo_text_extents($cr, $text, $text_extents);
        cairo_font_extents($cr, $font_extents);

        return [
            'advance' => $text_extents->x_advance,
            'ascent' => $font_extents->ascent,
            'descent' => $font_extents->descent,
        ];
    }
}

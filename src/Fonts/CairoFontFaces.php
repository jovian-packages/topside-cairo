<?php

namespace Jovian\Graphics\Cairo\Fonts;

use cairo_font_face_t;
use cairo_user_data_key_t;
use Surface\Fonts\FontLoading;
use Surface\Contracts\Fonts\LoadedFont;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Cairo faces over the faces FreeType's font loading driver opens. Cairo reads a FreeType face for as
 * long as its own face lives, and keeps faces in its font caches after their last reference outside
 * Cairo is dropped. So, as cairo-ft asks, the Cairo face closes the FreeType face: the first time a
 * face is made, the opened font is attached to it, and Cairo releases that font when it frees the face.
 */
class CairoFontFaces
{
    /**
     * The key the opened font is attached under, one per process or thread.
     */
    private static ?cairo_user_data_key_t $key = null;

    public function __construct(
        protected CairoFontsAPI $api = new CairoFontsAPI(),
    ) {}

    /**
     * A new reference to the Cairo face for the font, which the caller destroys; null when FreeType
     * does not open the font or Cairo refuses its face.
     */
    public function face(FontSource $font): ?cairo_font_face_t
    {
        $results = null;
        $loaded = FontLoading::driver('freetype')?->load($font);

        if (!is_null($loaded)) {
            $results = $this->api->faceForFreeType($loaded->native());
        }

        if (!is_null($results) && is_null($this->api->userData($results, $this->key()))) {
            $attached = $this->api->attach(
                $results,
                $this->key(),
                $loaded,
                fn(LoadedFont $freed) => $freed->release(),
            );

            if (!$attached) {
                $this->api->destroyFace($results);
                $results = null;
            }
        }

        return $results;
    }

    public function release(cairo_font_face_t $face): void
    {
        $this->api->destroyFace($face);
    }

    private function key(): cairo_user_data_key_t
    {
        return self::$key ??= new cairo_user_data_key_t();
    }
}

<?php

return [
    /*
    |----------------------------------------------------------------------
    | Internal Font Driver
    |----------------------------------------------------------------------
    |
    | Which library sets and draws Cairo's text. 'cairo': Cairo's own text
    | calls, over the face FreeType's font loading driver opens; one glyph
    | per character, no shaping. 'pango': Pango lays the text out, shaping
    | it with HarfBuzz, over a fontconfig font map that holds the app's
    | font files, and draws it onto Cairo's context; it needs ext-pango and
    | ext-fontconfig.
    |
    */
    'internal_font_driver' => env('CAIRO_INTERNAL_FONT_DRIVER', 'cairo'),
];

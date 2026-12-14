<?php

namespace Jovian\Graphics\Cairo\Fonts;

use FcConfig;
use PangoLayout;
use PangoContext;
use PangoRectangle;
use PangoFcFontMap;
use PangoFontDescription;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Holds every ext-pango and ext-fontconfig call this package makes when Pango sets Cairo's text.
 * Pango finds fonts through a fontconfig font map: each thread keeps one, over an FcConfig that holds
 * only the font files the app's runs name, so the face Pango opens is the file the run names. Pango
 * draws onto a Cairo context it is given by address.
 */
class CairoPangoAPI
{
    /**
     * The thread's fontconfig font map, made on first use.
     */
    private static ?PangoFcFontMap $map = null;

    /**
     * The FcConfig the map finds fonts with.
     */
    private static ?FcConfig $config = null;

    /**
     * Each font file added to the config, by path.
     *
     * @var array<string, true>
     */
    private static array $files = [];

    /**
     * Each face's family and style, as fontconfig reads them from its file, by file, face and named instance.
     *
     * @var array<string, array{family: string, style: string}>
     */
    private static array $faces = [];

    public function available(): bool
    {
        return extension_loaded('pango') && extension_loaded('fontconfig');
    }

    /**
     * A description of the face $font names at $size pixels to the em, its file added to the map's
     * config; null when fontconfig reads no face from the file. The caller frees it with release().
     */
    public function description(FontSource $font, float $size): ?PangoFontDescription
    {
        $results = null;
        $face = $this->face($font);

        if (!is_null($face) && $this->addFile($font->file)) {
            $results = pango_font_description_from_string("{$face['family']}, {$face['style']}");
            pango_font_description_set_absolute_size($results, $size * PANGO_SCALE);

            if (!empty($font->variations)) {
                $axes = [];

                foreach ($font->variations as $tag => $value) {
                    $axes[] = "{$tag}={$value}";
                }

                pango_font_description_set_variations($results, implode(',', $axes));
            }
        }

        return $results;
    }

    /**
     * Adds the file of the face $font names to the map's config; false when ext-pango or
     * ext-fontconfig is not loaded, or fontconfig reads no face from the file or refuses it.
     */
    public function addFont(FontSource $font): bool
    {
        return $this->available() && !is_null($this->face($font)) && $this->addFile($font->file);
    }

    /**
     * One line of the UTF-8 $text in $description, laid out for the Cairo context at address $cr: its
     * target, transformation and font options.
     *
     * @return array{context: PangoContext, layout: PangoLayout}
     */
    public function line(int $cr, PangoFontDescription $description, string $text): array
    {
        $context = pango_font_map_create_context($this->map());
        pango_cairo_update_context($cr, $context);
        $layout = pango_layout_new($context);
        pango_layout_set_single_paragraph_mode($layout, true);
        pango_layout_set_font_description($layout, $description);
        pango_layout_set_text($layout, $text, -1);

        return ['context' => $context, 'layout' => $layout];
    }

    /**
     * The UTF-8 $text in $description laid out for the Cairo context at address $cr into lines no wider
     * than $width, each aligned across it as $align says. Pango breaks a line between words, and inside
     * a word that is wider than the width on its own; a line break in the text ends a line.
     *
     * @return array{context: PangoContext, layout: PangoLayout}
     */
    public function paragraph(int $cr, PangoFontDescription $description, string $text, float $width, TextAlign $align): array
    {
        $context = pango_font_map_create_context($this->map());
        pango_cairo_update_context($cr, $context);
        $layout = pango_layout_new($context);
        pango_layout_set_font_description($layout, $description);
        pango_layout_set_width($layout, (int) round($width * PANGO_SCALE));
        pango_layout_set_wrap($layout, PANGO_WRAP_WORD_CHAR);
        pango_layout_set_alignment($layout, match ($align) {
            TextAlign::LEFT => PANGO_ALIGN_LEFT,
            TextAlign::CENTER => PANGO_ALIGN_CENTER,
            TextAlign::RIGHT => PANGO_ALIGN_RIGHT,
        });
        pango_layout_set_text($layout, $text, -1);

        return ['context' => $context, 'layout' => $layout];
    }

    /**
     * The paragraph's logical height, its first baseline's distance from its top (the ascent) and how
     * many lines Pango set it in, in user-space units.
     *
     * @return array{height: float, ascent: float, lines: int}
     */
    public function measureParagraph(PangoLayout $layout): array
    {
        $logical = new PangoRectangle();
        pango_layout_get_extents($layout, null, $logical);

        return [
            'height' => $logical->height / PANGO_SCALE,
            'ascent' => pango_layout_get_baseline($layout) / PANGO_SCALE,
            'lines' => pango_layout_get_line_count($layout),
        ];
    }

    /**
     * The line's advance, its baseline's distance from its top (the ascent) and the rest of its
     * logical height below the baseline (the descent), in user-space units.
     *
     * @return array{advance: float, ascent: float, descent: float}
     */
    public function measure(PangoLayout $layout): array
    {
        $logical = new PangoRectangle();
        pango_layout_get_extents($layout, null, $logical);
        $baseline = pango_layout_get_baseline($layout) / PANGO_SCALE;

        return [
            'advance' => $logical->width / PANGO_SCALE,
            'ascent' => $baseline,
            'descent' => ($logical->height / PANGO_SCALE) - $baseline,
        ];
    }

    /**
     * Draws the line or paragraph with its top left corner at the current point of the Cairo context at $cr, in
     * the context's source and operator.
     */
    public function show(int $cr, PangoLayout $layout): void
    {
        pango_cairo_show_layout($cr, $layout);
    }

    /**
     * @param array{context: PangoContext, layout: PangoLayout} $line
     */
    public function release(array $line, PangoFontDescription $description): void
    {
        g_object_unref($line['layout']);
        g_object_unref($line['context']);
        pango_font_description_free($description);
    }

    /**
     * The family and style fontconfig reads from the face, or from its named instance, which
     * fontconfig numbers in the upper 16 bits of the face's index; null when it reads no face there.
     *
     * @return array{family: string, style: string}|null
     */
    private function face(FontSource $font): ?array
    {
        $key = $font->key();

        if (!isset(self::$faces[$key]) && is_file($font->file)) {
            $pattern = FcFreeTypeQuery($font->file, ($font->instance << 16) | $font->face_index, null, $count);

            if (!is_null($pattern)) {
                $family = null;
                $style = null;
                FcPatternGetString($pattern, 'family', 0, $family);
                FcPatternGetString($pattern, 'style', 0, $style);
                FcPatternDestroy($pattern);

                if (is_string($family)) {
                    self::$faces[$key] = ['family' => $family, 'style' => $style ?? ''];
                }
            }
        }

        return self::$faces[$key] ?? null;
    }

    /**
     * Adds the file to the map's config the first time it is named; false when fontconfig refuses it.
     */
    private function addFile(string $file): bool
    {
        $results = isset(self::$files[$file]);

        if (!$results) {
            $map = $this->map();
            $results = FcConfigAppFontAddFile(self::$config, $file);

            if ($results) {
                self::$files[$file] = true;
                pango_fc_font_map_config_changed($map);
            }
        }

        return $results;
    }

    private function map(): PangoFcFontMap
    {
        if (is_null(self::$map)) {
            self::$config = FcConfigCreate();
            self::$map = pango_cairo_font_map_new_for_font_type(CAIRO_FONT_TYPE_FT);
            pango_fc_font_map_set_config(self::$map, self::$config->pointer());
        }

        return self::$map;
    }
}

<?php

namespace Jovian\Graphics\Cairo\Fonts;

use cairo_font_face_t;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Fonts\TextParagraph;
use Surface\Contracts\Fonts\OpensFonts;
use Surface\Contracts\Fonts\SetsParagraphs;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Fonts\TextSettingDriver;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Sets text for a Cairo painter, with the library config.painting.libraries.cairo.internal_font_driver
 * names. 'cairo': FreeType's font loading driver opens the face, and Cairo measures the line in its own
 * face over it. 'pango': Pango lays the line out over the font file the run names, shaping it with
 * HarfBuzz. Either library maps text to glyphs as it draws, so the run that comes back is the text,
 * which a Cairo painter draws with the same library.
 */
class CairoText implements TextSettingDriver, OpensFonts, SetsParagraphs
{
    /**
     * The fonts open() opened, by file and face: the Cairo face it holds a reference to, or true for
     * a file Pango's font map holds.
     *
     * @var array<string, cairo_font_face_t|true>
     */
    protected array $opened = [];

    protected CairoFontsAPI $api;

    protected CairoFontFaces $faces;

    protected CairoPangoAPI $pango;

    public function __construct(
        protected FrameworkCore $app,
    ) {
        $this->api = new CairoFontsAPI();
        $this->faces = new CairoFontFaces($this->api);
        $this->pango = new CairoPangoAPI();
    }

    /**
     * The library that sets the text: 'cairo' or 'pango'.
     */
    public function internalDriver(): string
    {
        return (string) ($this->app['config']['painting.libraries.cairo.internal_font_driver'] ?? 'cairo');
    }

    /**
     * The UTF-8 $text set on one line in the face $font names, at $size; null when the text is not
     * UTF-8, the internal font driver is neither library or is not loaded, or the font does not open.
     */
    public function line(string $text, FontSource $font, float $size): ?CairoGlyphRun
    {
        $results = null;
        $metrics = null;
        $count = preg_match_all('/./su', $text);
        $driver = $this->internalDriver();

        if ($count === false) {
            $this->logFailure('Text was not set: it is not UTF-8, which Cairo reads.');
        } elseif ($driver === 'cairo') {
            $metrics = $this->measureWithCairo($text, $font, $size);
        } elseif ($driver === 'pango') {
            $metrics = $this->measureWithPango($text, $font, $size);
        } else {
            $this->logFailure("Text was not set: internal font driver [{$driver}] is neither 'cairo' nor 'pango'.");
        }

        if (!is_null($metrics)) {
            $results = new CairoGlyphRun(
                $text,
                $count,
                $font,
                $size,
                $metrics['advance'],
                $metrics['ascent'],
                $metrics['descent'],
            );
        }

        return $results;
    }

    /**
     * The UTF-8 $text set in the face $font names, at $size, into lines no wider than $width, by Pango.
     * Null when the text is not UTF-8, the internal font driver is 'cairo', whose text calls show one
     * line and have none that wraps, Pango is not loaded, or the font does not open for it.
     */
    public function paragraph(string $text, FontSource $font, float $size, float $width, TextAlign $align = TextAlign::LEFT): ?TextParagraph
    {
        $results = null;
        $count = preg_match_all('/./su', $text);
        $driver = $this->internalDriver();
        $description = null;

        if ($count === false) {
            $this->logFailure('Text was not set in a paragraph: it is not UTF-8, which Pango reads.');
        } elseif ($driver !== 'pango') {
            $this->logFailure("Text was not set in a paragraph: internal font driver [{$driver}] sets lines only; Cairo's text is wrapped by internal font driver 'pango'.");
        } elseif (!$this->pango->available()) {
            $this->logFailure('Text was not set in a paragraph: Pango sets Cairo\'s text, and ext-pango or ext-fontconfig is not loaded.');
        } else {
            $description = $this->pango->description($font, $size);

            if (is_null($description)) {
                $this->logFailure("Text was not set in a paragraph: font [{$font->file}] did not open for Pango.");
            }
        }

        if (!is_null($description)) {
            $scratch = $this->api->scratch();
            $set = $this->pango->paragraph($scratch['cr']->pointer(), $description, $text, $width, $align);
            $metrics = $this->pango->measureParagraph($set['layout']);
            $this->pango->release($set, $description);
            $this->api->destroyScratch($scratch);

            $results = new TextParagraph(
                'cairo',
                $text,
                $count,
                $font,
                $size,
                $width,
                $align,
                $metrics['height'],
                $metrics['lines'],
                $metrics['ascent'],
            );
        }

        return $results;
    }

    /**
     * @return array{advance: float, ascent: float, descent: float}|null
     */
    protected function measureWithCairo(string $text, FontSource $font, float $size): ?array
    {
        $results = null;
        $face = $this->faces->face($font);

        if (is_null($face)) {
            $this->logFailure("Text was not set: font [{$font->file}] did not open for Cairo.");
        } else {
            $scratch = $this->api->scratch();
            $results = $this->api->measure($scratch['cr'], $face, $size, $text);
            $this->api->destroyScratch($scratch);
            $this->faces->release($face);
        }

        return $results;
    }

    /**
     * Measures the line Pango lays out for a scratch Cairo context, as the painter lays it out for its
     * target.
     *
     * @return array{advance: float, ascent: float, descent: float}|null
     */
    protected function measureWithPango(string $text, FontSource $font, float $size): ?array
    {
        $results = null;

        if (!$this->pango->available()) {
            $this->logFailure('Text was not set: Pango sets Cairo\'s text, and ext-pango or ext-fontconfig is not loaded.');
        } else {
            $description = $this->pango->description($font, $size);

            if (is_null($description)) {
                $this->logFailure("Text was not set: font [{$font->file}] did not open for Pango.");
            } else {
                $scratch = $this->api->scratch();
                $line = $this->pango->line($scratch['cr']->pointer(), $description, $text);
                $results = $this->pango->measure($line['layout']);
                $this->pango->release($line, $description);
                $this->api->destroyScratch($scratch);
            }
        }

        return $results;
    }

    /**
     * Opens the face $font names for the library that sets Cairo's text. 'cairo': FreeType's font
     * loading driver opens the face and Cairo makes its own face over it, and this driver holds a
     * reference to that Cairo face until close(); Cairo closes the FreeType face when it frees its
     * own, as CairoFontFaces sets out. 'pango': the file is added to the thread's fontconfig font
     * map, which keeps it for as long as the thread lives.
     */
    public function open(FontSource $font): bool
    {
        $key = $font->key();
        $driver = $this->internalDriver();

        if (!isset($this->opened[$key]) && $driver === 'cairo') {
            $face = $this->faces->face($font);

            if (!is_null($face)) {
                $this->opened[$key] = $face;
            }
        } elseif (!isset($this->opened[$key]) && $driver === 'pango' && $this->pango->addFont($font)) {
            $this->opened[$key] = true;
        }

        return isset($this->opened[$key]);
    }

    /**
     * Drops the reference open() holds to the Cairo face for $font, so Cairo frees it and closes the
     * FreeType face under it. A file Pango's font map holds stays there for the thread.
     */
    public function close(FontSource $font): void
    {
        $key = $font->key();
        $face = $this->opened[$key] ?? null;

        if ($face instanceof cairo_font_face_t) {
            $this->faces->release($face);
        }

        unset($this->opened[$key]);
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function logFailure(string $message, array $context = []): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message, $context);
        }
    }
}

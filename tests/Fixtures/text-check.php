<?php

/*
 * The app, the line of text and the pixel reads the text tests share, the routed-text child included.
 */

use Surface\Fonts\Text;
use Surface\Core\Bootstrap\LoadFonts;
use Voyager\Config\Repository;
use Surface\Drawing\CommandBuffer;
use Voyager\Core\RenderedInstance;
use Surface\Fonts\FontsServiceProvider;
use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Jovian\Graphics\Cairo\Fonts\CairoGlyphRun;
use Jovian\Graphics\Cairo\Providers\CairoServiceProvider;
use Jovian\Fonts\FreeType\Providers\FreeTypeServiceProvider;

const CAIRO_TEXT_WIDTH = 400;
const CAIRO_TEXT_HEIGHT = 64;

/**
 * A variable font file this machine family installs, whose default face is its regular and whose
 * first named instance is another style; null on a machine with neither file.
 */
function cairoVariableFont(): ?string
{
    $results = null;

    foreach (['/System/Library/Fonts/SFNS.ttf', '/usr/share/fonts/opentype/cantarell/Cantarell-VF.otf'] as $file) {
        if (is_null($results) && is_file($file)) {
            $results = $file;
        }
    }

    return $results;
}

/**
 * An application that paints with Cairo and ships one font, from a folder each machine family
 * installs, with the Fonts component, the FreeType package and this package registered and its fonts
 * found and opened as the bootstrapper finds and opens them; $driver is the library that sets and draws Cairo's text.
 */
function makeCairoTextApp(?object $log = null, string $driver = 'cairo'): RenderedInstance
{
    $mac = device_os_family() === 'mac';
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([
        'painting' => ['default' => 'cairo'],
        'fonts' => [
            'paths' => [$mac ? '/System/Library/Fonts' : '/usr/share/fonts/truetype/dejavu'],
            'fonts' => ['body' => ['file' => $mac ? 'Helvetica.ttc' : 'DejaVuSans.ttf']],
        ],
    ]));

    if (!is_null($log)) {
        $app->registerInstance('log', $log);
    }

    $app->register(FontsServiceProvider::class);
    $app->register(FreeTypeServiceProvider::class);
    $app->register(CairoServiceProvider::class);
    $app['config']->set('painting.libraries.cairo.internal_font_driver', $driver);
    (new LoadFonts())->bootstrap($app);

    return $app;
}

/**
 * One line in the font of the app made last, asked of Text as an app asks for it, and set for Cairo.
 */
function cairoTextLine(): ?CairoGlyphRun
{
    return Text::line('Hamburgefonstiv', 'body', 32.0);
}

/**
 * Text too long for a width of 120 at size 12, asked of Text as an app asks for a paragraph, and set
 * for Cairo in lines aligned as $align says.
 */
function cairoTextParagraph(TextAlign $align = TextAlign::LEFT): ?SetParagraph
{
    return Text::paragraph('Hamburgefonstiv is set on more than one line of this box', 'body', 12.0, 120.0, $align);
}

/**
 * A recording that draws the line or paragraph in white, 8 pixels in, its top 8 pixels down.
 */
function cairoTextBuffer(SetLine|SetParagraph $run): CommandBuffer
{
    $buffer = new CommandBuffer();
    $buffer->glyphs($run, 8.0, 8.0 + $run->ascent(), 0xFFFFFFFF);
    $buffer->finish();

    return $buffer;
}

/**
 * The painted rows, read out of the target with ext-posi.
 */
function cairoTextPixels(PixelMemory $memory): string
{
    $pixels = '';

    for ($row = 0; $row < CAIRO_TEXT_HEIGHT; $row++) {
        $pixels .= posi_mem_read($memory->address, CAIRO_TEXT_WIDTH * 4, $row * $memory->pitch);
    }

    return $pixels;
}

/**
 * How many pixels hold ink inside the line's box (its advance, from its ascent above the baseline
 * to its descent below it, one pixel of antialiasing around), and how many outside it.
 *
 * @return array{inside: int, outside: int}
 */
function cairoTextInk(string $pixels, CairoGlyphRun $run): array
{
    $baseline = 8.0 + $run->ascent();
    $x0 = (int) floor(8.0) - 1;
    $x1 = (int) ceil(8.0 + $run->advance()) + 1;
    $y0 = (int) floor($baseline - $run->ascent()) - 1;
    $y1 = (int) ceil($baseline + $run->descent()) + 1;
    $ink = ['inside' => 0, 'outside' => 0];

    for ($y = 0; $y < CAIRO_TEXT_HEIGHT; $y++) {
        for ($x = 0; $x < CAIRO_TEXT_WIDTH; $x++) {
            if (ord($pixels[(($y * CAIRO_TEXT_WIDTH) + $x) * 4 + 3]) !== 0) {
                $inside = $x >= $x0 && $x < $x1 && $y >= $y0 && $y < $y1;
                $ink[$inside ? 'inside' : 'outside']++;
            }
        }
    }

    return $ink;
}

/**
 * How many pixels hold ink inside the paragraph's box (its width across and its height down from its
 * top, one pixel of antialiasing around), how many outside it, how many rows inside it hold ink, and
 * the first column that holds any.
 *
 * @return array{inside: int, outside: int, rows: int, left: int}
 */
function cairoParagraphInk(string $pixels, SetParagraph $paragraph): array
{
    $x0 = 8 - 1;
    $x1 = (int) ceil(8.0 + $paragraph->width()) + 1;
    $y0 = 8 - 1;
    $y1 = (int) ceil(8.0 + $paragraph->height()) + 1;
    $ink = ['inside' => 0, 'outside' => 0, 'rows' => 0, 'left' => CAIRO_TEXT_WIDTH];

    for ($y = 0; $y < CAIRO_TEXT_HEIGHT; $y++) {
        $row_inked = false;

        for ($x = 0; $x < CAIRO_TEXT_WIDTH; $x++) {
            if (ord($pixels[(($y * CAIRO_TEXT_WIDTH) + $x) * 4 + 3]) !== 0) {
                $inside = $x >= $x0 && $x < $x1 && $y >= $y0 && $y < $y1;
                $ink[$inside ? 'inside' : 'outside']++;
                $ink['left'] = min($ink['left'], $x);
                $row_inked = true;
            }
        }

        $ink['rows'] += (int) $row_inked;
    }

    return $ink;
}


<?php

namespace Jovian\Graphics\Cairo\Painting;

use cairo_t;
use cairo_surface_t;
use Surface\Painting\Painter;
use Jovian\Graphics\Cairo\Fonts\CairoPangoAPI;
use Jovian\Graphics\Cairo\Fonts\CairoFontFaces;
use Surface\Painting\PaintingLibraryConnectionBridge;
use Surface\Contracts\Fonts\SetParagraph;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;

class CairoPainter extends Painter
{
    private ?cairo_surface_t $surface = null;

    private ?cairo_t $cr = null;

    private ?cairo_surface_t $previous_surface = null;

    private ?cairo_t $previous_cr = null;

    private ?cairo_surface_t $path_scratch_surface = null;

    private ?cairo_t $path_scratch_cr = null;

    /** @var list<array{opacity: float, blend: BlendMode}> */
    private array $layer_stack = [];

    private CairoFontFaces $faces;

    private CairoPangoAPI $pango;

    /**
     * The library that draws text runs: 'cairo' or 'pango'.
     */
    private string $font_driver;

    public function __construct(string $name, PaintingLibraryConnectionBridge $bridge)
    {
        parent::__construct($name, $bridge);
        $this->faces = new CairoFontFaces();
        $this->pango = new CairoPangoAPI();
        /** @var CairoPaintingBridge $bridge */
        $this->font_driver = $bridge->internalFontDriver();
    }

    private function api(): CairoPaintingAPI
    {
        /** @var CairoPaintingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }

    public function formats(): array
    {
        return [PixelFormat::ARGB8888, PixelFormat::RGB565];
    }

    protected function allocateTarget(SurfaceGeometry $geometry, ?PixelMemory $into): ?PixelMemory
    {
        $api = $this->api();
        $format = $geometry->format ?? PixelFormat::ARGB8888;

        if (!is_null($into)) {
            $surface = $api->createImageSurfaceForData(
                $into->address,
                $format,
                $geometry->width,
                $geometry->height,
                $into->pitch,
            );
        } else {
            $surface = $api->createImageSurface($geometry->width, $geometry->height, $format);
        }

        if (is_null($surface)) {
            return null;
        }

        $cr = $api->createContext($surface);

        if (is_null($cr)) {
            $api->destroySurface($surface);

            return null;
        }

        $address = $api->surfaceAddress($surface);
        $stride = $api->surfaceStride($surface);

        $this->previous_surface = $this->surface;
        $this->previous_cr = $this->cr;
        $this->surface = $surface;
        $this->cr = $cr;

        return new PixelMemory($address, $stride);
    }

    protected function releasePreviousTarget(): void
    {
        $api = $this->api();

        if (!is_null($this->previous_cr)) {
            $api->destroyContext($this->previous_cr);
            $this->previous_cr = null;
        }

        if (!is_null($this->previous_surface)) {
            $api->destroySurface($this->previous_surface);
            $this->previous_surface = null;
        }
    }

    protected function freeTarget(): void
    {
        $api = $this->api();

        if (!is_null($this->cr)) {
            $api->destroyContext($this->cr);
            $this->cr = null;
        }

        if (!is_null($this->surface)) {
            $api->destroySurface($this->surface);
            $this->surface = null;
        }

        if (!is_null($this->path_scratch_cr)) {
            $api->destroyContext($this->path_scratch_cr);
            $this->path_scratch_cr = null;
        }

        if (!is_null($this->path_scratch_surface)) {
            $api->destroySurface($this->path_scratch_surface);
            $this->path_scratch_surface = null;
        }

        $this->layer_stack = [];
    }

    protected function beginFrame(Matrix $base, array $changed_points, array $changed_pixels): bool
    {
        $api = $this->api();
        $cr = $this->cr;
        $this->layer_stack = [];

        $api->resetClip($cr);
        $api->identityMatrix($cr);

        if (empty($changed_points)) {
            $api->setClearOperator($cr);
            $api->paint($cr);
        } else {
            $api->newPath($cr);

            foreach ($changed_pixels as $rect) {
                $api->rectangle($cr, $rect->x, $rect->y, $rect->width, $rect->height);
            }

            $api->clip($cr);
            $api->setClearOperator($cr);
            $api->paint($cr);
        }

        $api->setOperator($cr, BlendMode::NORMAL);
        $api->setMatrix($cr, $base);

        return true;
    }

    protected function endFrame(): bool
    {
        $this->api()->surfaceFlush($this->surface);
        $this->layer_stack = [];

        return true;
    }

    protected function pathBegin(): mixed
    {
        $api = $this->api();

        if (is_null($this->path_scratch_cr)) {
            $this->path_scratch_surface = $api->createImageSurface(1, 1, PixelFormat::ARGB8888);
            $this->path_scratch_cr = $api->createContext($this->path_scratch_surface);
        }

        $api->newPath($this->path_scratch_cr);

        return $this->path_scratch_cr;
    }

    protected function pathMoveTo(mixed $builder, float $x, float $y): void
    {
        $this->api()->moveTo($builder, $x, $y);
    }

    protected function pathLineTo(mixed $builder, float $x, float $y): void
    {
        $this->api()->lineTo($builder, $x, $y);
    }

    protected function pathCubicTo(
        mixed $builder,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void {
        $this->api()->curveTo($builder, $x1, $y1, $x2, $y2, $x, $y);
    }

    protected function pathClose(mixed $builder): void
    {
        $this->api()->closePath($builder);
    }

    protected function pathFinish(mixed $builder): mixed
    {
        $path = $this->api()->copyPath($builder);
        $this->api()->newPath($builder);

        return $path;
    }

    protected function buildSource(Source $source): mixed
    {
        $api = $this->api();

        if ($source instanceof LinearGradient) {
            $stops = array_map(fn($s) => ['offset' => $s->offset, 'color' => $s->color], $source->stops);

            return $api->createLinearGradient(
                $source->x0,
                $source->y0,
                $source->x1,
                $source->y1,
                $source->spread,
                $stops,
            );
        }

        if ($source instanceof RadialGradient) {
            $stops = array_map(fn($s) => ['offset' => $s->offset, 'color' => $s->color], $source->stops);

            return $api->createRadialGradient(
                $source->cx,
                $source->cy,
                $source->radius,
                $source->fx,
                $source->fy,
                $source->focal_radius,
                $source->spread,
                $stops,
            );
        }

        if ($source instanceof ImagePattern) {
            $surface = $this->resolveImage($source->image);

            if (is_null($surface)) {
                return 0x00000000;
            }

            return $api->createSurfacePattern($surface, $source->spread, $source->filter, $source->matrix);
        }

        return 0x00000000;
    }

    protected function buildImage(Image $image): mixed
    {
        $memory = $image->memory();

        return $this->api()->createImageSurfaceForData(
            $memory->address,
            $image->format(),
            $image->width(),
            $image->height(),
            $memory->pitch,
        );
    }

    protected function glyphLibrary(): string
    {
        return 'cairo';
    }

    /**
     * A run Cairo set is its text, shown in its font as drawn, and a paragraph is its text with the
     * width and alignment it is laid out to; a run given as an outline is filled as a path.
     */
    protected function buildGlyphRun(GlyphRun $run): mixed
    {
        if (is_null($run->library())) {
            return ['kind' => 'outline', 'path' => $this->resolvePath($run->outline())];
        }

        $text = $run->text();
        $results = ['kind' => 'none'];

        if ($run->count() > 0 && !is_null($text)) {
            $results = ['kind' => 'text', 'font' => $run->font(), 'size' => $run->size(), 'text' => $text];

            if ($run instanceof SetParagraph) {
                $results = ['kind' => 'paragraph', 'width' => $run->width(), 'align' => $run->align()] + $results;
            }
        }

        return $results;
    }

    protected function drawPaint(mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $api->setOperator($this->cr, $blend);
        $api->setSource($this->cr, $source);
        $api->paint($this->cr);
    }

    protected function drawFillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        mixed $source,
        BlendMode $blend,
    ): void {
        $api = $this->api();
        $api->setOperator($this->cr, $blend);
        $api->setSource($this->cr, $source);
        $api->newPath($this->cr);
        $api->rectangle($this->cr, $x, $y, $width, $height);
        $api->fill($this->cr);
    }

    protected function drawFill(mixed $path, mixed $source, FillRule $rule, BlendMode $blend): void
    {
        $api = $this->api();
        $api->setOperator($this->cr, $blend);
        $api->setFillRule($this->cr, $rule);
        $api->setSource($this->cr, $source);
        $api->newPath($this->cr);
        $api->appendPath($this->cr, $path);
        $api->fill($this->cr);
    }

    protected function drawStroke(mixed $path, mixed $stroke, mixed $source, BlendMode $blend): void
    {
        /** @var Stroke $stroke */
        $api = $this->api();
        $api->setOperator($this->cr, $blend);
        $api->setStroke(
            $this->cr,
            $stroke->width,
            $stroke->cap,
            $stroke->join,
            $stroke->miter_limit,
            $stroke->dashes,
            $stroke->dash_offset,
        );
        $api->setSource($this->cr, $source);
        $api->newPath($this->cr);
        $api->appendPath($this->cr, $path);
        $api->stroke($this->cr);
    }

    /**
     * Draws a Cairo run's text with its baseline starting at $x, $y, with the library the internal font
     * driver names. Cairo shows it in its face over the face FreeType's font loading driver opens,
     * asked for at each draw since Cairo closes the FreeType face once it frees its own. Pango lays it
     * out for this target and draws it onto the context.
     */
    protected function drawGlyphs(mixed $run, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $api = $this->api();

        if ($run['kind'] === 'paragraph' && $this->font_driver !== 'pango') {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not draw a paragraph: internal font driver [{$this->font_driver}] shows one line; Cairo's text is wrapped by internal font driver 'pango'.",
            );
        } elseif (in_array($run['kind'], ['text', 'paragraph'], true) && $this->font_driver === 'pango') {
            $this->drawPangoLine($run, $x, $y, $source, $blend);
        } elseif ($run['kind'] === 'text') {
            $face = $this->faces->face($run['font']);

            if (is_null($face)) {
                $this->bridge->logFailure(
                    "Painter [{$this->name}] did not draw a glyph run: its font [{$run['font']->file}] did not open for Cairo.",
                );
            } else {
                $api->save($this->cr);
                $api->setOperator($this->cr, $blend);
                $api->setSource($this->cr, $source);
                $api->newPath($this->cr);
                $api->showText($this->cr, $face, $run['size'], $run['text'], $x, $y);
                $api->newPath($this->cr);
                $api->restore($this->cr);
                $this->faces->release($face);
            }
        } elseif ($run['kind'] === 'outline') {
            $api->save($this->cr);
            $api->translate($this->cr, $x, $y);
            $api->setOperator($this->cr, $blend);
            $api->setFillRule($this->cr, FillRule::NON_ZERO);
            $api->setSource($this->cr, $source);
            $api->newPath($this->cr);
            $api->appendPath($this->cr, $run['path']);
            $api->fill($this->cr);
            $api->restore($this->cr);
        }
    }

    /**
     * Draws a line, or a paragraph laid out to its width and alignment, with its first baseline
     * starting at $x, $y.
     *
     * @param array{kind: string, font: \Surface\Contracts\Drawing\Commands\FontSource, size: float, text: string, width?: float, align?: \Surface\Contracts\Toolkits\UI\TextAlign} $run
     */
    private function drawPangoLine(array $run, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $description = $this->pango->available() ? $this->pango->description($run['font'], $run['size']) : null;

        if (is_null($description)) {
            $this->bridge->logFailure(
                "Painter [{$this->name}] did not draw a glyph run: Pango is not loaded or its font [{$run['font']->file}] did not open for Pango.",
            );
        } else {
            $cr = $api->address($this->cr);
            $line = $run['kind'] === 'paragraph'
                ? $this->pango->paragraph($cr, $description, $run['text'], $run['width'], $run['align'])
                : $this->pango->line($cr, $description, $run['text']);
            $ascent = $this->pango->measure($line['layout'])['ascent'];

            $api->save($this->cr);
            $api->setOperator($this->cr, $blend);
            $api->setSource($this->cr, $source);
            $api->newPath($this->cr);
            $api->moveTo($this->cr, $x, $y - $ascent);
            $this->pango->show($cr, $line['layout']);
            $api->newPath($this->cr);
            $api->restore($this->cr);
            $this->pango->release($line, $description);
        }
    }

    protected function drawImageNative(
        mixed $image,
        Rect $from,
        Rect $onto,
        float $opacity,
        ImageFilter $filter,
        BlendMode $blend,
    ): void {
        /** @var cairo_surface_t $image */
        $api = $this->api();
        $sx = $from->width > 0.0 ? $onto->width / $from->width : 1.0;
        $sy = $from->height > 0.0 ? $onto->height / $from->height : 1.0;
        $matrix = new Matrix(
            $sx,
            0.0,
            0.0,
            $sy,
            $onto->x - ($from->x * $sx),
            $onto->y - ($from->y * $sy),
        );

        $pattern = $api->createSurfacePattern($image, Spread::PAD, $filter, $matrix);

        $api->save($this->cr);
        $api->newPath($this->cr);
        $api->rectangle($this->cr, $onto->x, $onto->y, $onto->width, $onto->height);
        $api->clip($this->cr);
        $api->setOperator($this->cr, $blend);
        $api->setSource($this->cr, $pattern);
        $api->paintWithAlpha($this->cr, $opacity);
        $api->restore($this->cr);

        $api->destroyPattern($pattern);
    }

    protected function drawMask(mixed $mask, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        /** @var cairo_surface_t $mask */
        $api = $this->api();
        $api->setOperator($this->cr, $blend);
        $api->setSource($this->cr, $source);
        $api->maskSurface($this->cr, $mask, $x, $y);
    }

    protected function drawSave(): void
    {
        $this->api()->save($this->cr);
    }

    protected function drawRestore(): void
    {
        $this->api()->restore($this->cr);
    }

    protected function drawTransform(Matrix $matrix): void
    {
        $this->api()->transform($this->cr, $matrix);
    }

    /**
     * Cairo clips a rectangle as a path under any transform.
     */
    protected function clipsRotatedRects(): bool
    {
        return true;
    }

    protected function drawClipRect(float $x, float $y, float $width, float $height): void
    {
        $api = $this->api();
        $api->newPath($this->cr);
        $api->rectangle($this->cr, $x, $y, $width, $height);
        $api->clip($this->cr);
    }

    protected function drawClipPath(mixed $path, FillRule $rule): void
    {
        $api = $this->api();
        $api->setFillRule($this->cr, $rule);
        $api->newPath($this->cr);
        $api->appendPath($this->cr, $path);
        $api->clip($this->cr);
    }

    protected function drawBeginLayer(float $opacity, BlendMode $blend): void
    {
        $this->layer_stack[] = ['opacity' => $opacity, 'blend' => $blend];
        $this->api()->pushGroup($this->cr);
    }

    protected function drawEndLayer(): void
    {
        if (empty($this->layer_stack)) {
            return;
        }

        $entry = array_pop($this->layer_stack);
        $api = $this->api();
        $api->popGroupToSource($this->cr);
        $api->setOperator($this->cr, $entry['blend']);
        $api->paintWithAlpha($this->cr, $entry['opacity']);
    }
}

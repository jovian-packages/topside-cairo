<?php

namespace Jovian\Graphics\Cairo\Painting;

use cairo_t;
use cairo_path_t;
use cairo_matrix_t;
use cairo_pattern_t;
use cairo_surface_t;
use cairo_font_face_t;
use Surface\Painting\PaintingAPI;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\StrokeJoin;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * Holds every ext-cairo call and reuses its cairo_matrix_t struct across calls.
 */
class CairoPaintingAPI extends PaintingAPI
{
    private ?cairo_matrix_t $matrix = null;

    public function available(): bool
    {
        return extension_loaded('cairo');
    }

    private function initStructs(): void
    {
        if (is_null($this->matrix)) {
            $this->matrix = new cairo_matrix_t();
        }
    }

    public function createImageSurface(int $width, int $height, PixelFormat $format): ?cairo_surface_t
    {
        $this->initStructs();
        $surface = cairo_image_surface_create($this->cairoFormat($format), $width, $height);

        if (is_null($surface) || cairo_surface_status($surface) !== CAIRO_STATUS_SUCCESS) {
            return null;
        }

        return $surface;
    }

    public function createImageSurfaceForData(
        int $address,
        PixelFormat $format,
        int $width,
        int $height,
        int $stride,
    ): ?cairo_surface_t {
        $this->initStructs();
        $surface = cairo_image_surface_create_for_data($address, $this->cairoFormat($format), $width, $height, $stride);

        if (is_null($surface) || cairo_surface_status($surface) !== CAIRO_STATUS_SUCCESS) {
            return null;
        }

        return $surface;
    }

    public function surfaceAddress(cairo_surface_t $surface): int
    {
        cairo_surface_flush($surface);

        return (int) cairo_image_surface_get_data($surface, false);
    }

    public function surfaceStride(cairo_surface_t $surface): int
    {
        return cairo_image_surface_get_stride($surface);
    }

    public function surfaceFlush(cairo_surface_t $surface): void
    {
        cairo_surface_flush($surface);
    }

    public function destroySurface(cairo_surface_t $surface): void
    {
        cairo_surface_destroy($surface);
    }

    public function createContext(cairo_surface_t $surface): ?cairo_t
    {
        $cr = cairo_create($surface);

        if (is_null($cr) || cairo_status($cr) !== CAIRO_STATUS_SUCCESS) {
            return null;
        }

        return $cr;
    }

    public function destroyContext(cairo_t $cr): void
    {
        cairo_destroy($cr);
    }

    public function save(cairo_t $cr): void
    {
        cairo_save($cr);
    }

    public function restore(cairo_t $cr): void
    {
        cairo_restore($cr);
    }

    public function resetClip(cairo_t $cr): void
    {
        cairo_reset_clip($cr);
    }

    public function identityMatrix(cairo_t $cr): void
    {
        cairo_identity_matrix($cr);
    }

    public function setMatrix(cairo_t $cr, Matrix $matrix): void
    {
        $this->initStructs();
        cairo_matrix_init($this->matrix, $matrix->xx, $matrix->yx, $matrix->xy, $matrix->yy, $matrix->x0, $matrix->y0);
        cairo_set_matrix($cr, $this->matrix);
    }

    public function transform(cairo_t $cr, Matrix $matrix): void
    {
        $this->initStructs();
        cairo_matrix_init($this->matrix, $matrix->xx, $matrix->yx, $matrix->xy, $matrix->yy, $matrix->x0, $matrix->y0);
        cairo_transform($cr, $this->matrix);
    }

    public function translate(cairo_t $cr, float $tx, float $ty): void
    {
        cairo_translate($cr, $tx, $ty);
    }

    public function setOperator(cairo_t $cr, BlendMode $blend): void
    {
        cairo_set_operator($cr, match ($blend) {
            BlendMode::NORMAL => CAIRO_OPERATOR_OVER,
            BlendMode::MULTIPLY => CAIRO_OPERATOR_MULTIPLY,
            BlendMode::SCREEN => CAIRO_OPERATOR_SCREEN,
            BlendMode::OVERLAY => CAIRO_OPERATOR_OVERLAY,
            BlendMode::DARKEN => CAIRO_OPERATOR_DARKEN,
            BlendMode::LIGHTEN => CAIRO_OPERATOR_LIGHTEN,
            BlendMode::COLOR_DODGE => CAIRO_OPERATOR_COLOR_DODGE,
            BlendMode::COLOR_BURN => CAIRO_OPERATOR_COLOR_BURN,
            BlendMode::HARD_LIGHT => CAIRO_OPERATOR_HARD_LIGHT,
            BlendMode::SOFT_LIGHT => CAIRO_OPERATOR_SOFT_LIGHT,
            BlendMode::DIFFERENCE => CAIRO_OPERATOR_DIFFERENCE,
            BlendMode::EXCLUSION => CAIRO_OPERATOR_EXCLUSION,
            BlendMode::ADD => CAIRO_OPERATOR_ADD,
        });
    }

    public function setClearOperator(cairo_t $cr): void
    {
        cairo_set_operator($cr, CAIRO_OPERATOR_CLEAR);
    }

    public function setFillRule(cairo_t $cr, FillRule $rule): void
    {
        cairo_set_fill_rule(
            $cr,
            $rule === FillRule::EVEN_ODD ? CAIRO_FILL_RULE_EVEN_ODD : CAIRO_FILL_RULE_WINDING,
        );
    }

    public function setSource(cairo_t $cr, int|cairo_pattern_t $source): void
    {
        if (is_int($source)) {
            $a = (($source >> 24) & 0xFF) / 255.0;
            $r = (($source >> 16) & 0xFF) / 255.0;
            $g = (($source >> 8) & 0xFF) / 255.0;
            $b = ($source & 0xFF) / 255.0;
            cairo_set_source_rgba($cr, $r, $g, $b, $a);
        } else {
            cairo_set_source($cr, $source);
        }
    }

    /**
     * @param list<float> $dashes
     */
    public function setStroke(
        cairo_t $cr,
        float $width,
        StrokeCap $cap,
        StrokeJoin $join,
        float $miter_limit,
        array $dashes,
        float $dash_offset,
    ): void {
        cairo_set_line_width($cr, $width);
        cairo_set_line_cap($cr, match ($cap) {
            StrokeCap::BUTT => CAIRO_LINE_CAP_BUTT,
            StrokeCap::ROUND => CAIRO_LINE_CAP_ROUND,
            StrokeCap::SQUARE => CAIRO_LINE_CAP_SQUARE,
        });
        cairo_set_line_join($cr, match ($join) {
            StrokeJoin::MITER => CAIRO_LINE_JOIN_MITER,
            StrokeJoin::ROUND => CAIRO_LINE_JOIN_ROUND,
            StrokeJoin::BEVEL => CAIRO_LINE_JOIN_BEVEL,
        });
        cairo_set_miter_limit($cr, $miter_limit);
        cairo_set_dash($cr, $dashes, count($dashes), $dash_offset);
    }

    public function newPath(cairo_t $cr): void
    {
        cairo_new_path($cr);
    }

    public function moveTo(cairo_t $cr, float $x, float $y): void
    {
        cairo_move_to($cr, $x, $y);
    }

    public function lineTo(cairo_t $cr, float $x, float $y): void
    {
        cairo_line_to($cr, $x, $y);
    }

    public function curveTo(cairo_t $cr, float $x1, float $y1, float $x2, float $y2, float $x, float $y): void
    {
        cairo_curve_to($cr, $x1, $y1, $x2, $y2, $x, $y);
    }

    public function closePath(cairo_t $cr): void
    {
        cairo_close_path($cr);
    }

    public function rectangle(cairo_t $cr, float $x, float $y, float $w, float $h): void
    {
        cairo_rectangle($cr, $x, $y, $w, $h);
    }

    public function copyPath(cairo_t $cr): cairo_path_t
    {
        return cairo_copy_path($cr);
    }

    public function appendPath(cairo_t $cr, cairo_path_t $path): void
    {
        cairo_append_path($cr, $path);
    }

    public function paint(cairo_t $cr): void
    {
        cairo_paint($cr);
    }

    public function paintWithAlpha(cairo_t $cr, float $alpha): void
    {
        cairo_paint_with_alpha($cr, $alpha);
    }

    public function fill(cairo_t $cr): void
    {
        cairo_fill($cr);
    }

    /**
     * Shows the UTF-8 $text in $face at $size, its baseline starting at $x, $y: Cairo maps each
     * character to its glyph and advance. The context keeps its own reference to the face.
     */
    public function showText(
        cairo_t $cr,
        cairo_font_face_t $face,
        float $size,
        string $text,
        float $x,
        float $y,
    ): void {
        cairo_set_font_face($cr, $face);
        cairo_set_font_size($cr, $size);
        cairo_move_to($cr, $x, $y);
        cairo_show_text($cr, $text);
    }

    /**
     * The context's address, for a library that draws onto it, such as Pango.
     */
    public function address(cairo_t $cr): int
    {
        return $cr->pointer();
    }

    public function stroke(cairo_t $cr): void
    {
        cairo_stroke($cr);
    }

    public function clip(cairo_t $cr): void
    {
        cairo_clip($cr);
    }

    public function maskSurface(cairo_t $cr, cairo_surface_t $surface, float $x, float $y): void
    {
        cairo_mask_surface($cr, $surface, $x, $y);
    }

    public function pushGroup(cairo_t $cr): void
    {
        cairo_push_group($cr);
    }

    public function popGroupToSource(cairo_t $cr): void
    {
        cairo_pop_group_to_source($cr);
    }

    /**
     * @param list<array{offset: float, color: int}> $stops
     */
    public function createLinearGradient(
        float $x0,
        float $y0,
        float $x1,
        float $y1,
        Spread $spread,
        array $stops,
    ): cairo_pattern_t {
        $pat = cairo_pattern_create_linear($x0, $y0, $x1, $y1);
        $this->configurePatternStops($pat, $spread, $stops);

        return $pat;
    }

    /**
     * @param list<array{offset: float, color: int}> $stops
     */
    public function createRadialGradient(
        float $cx,
        float $cy,
        float $radius,
        float $fx,
        float $fy,
        float $focal_radius,
        Spread $spread,
        array $stops,
    ): cairo_pattern_t {
        $pat = cairo_pattern_create_radial($fx, $fy, $focal_radius, $cx, $cy, $radius);
        $this->configurePatternStops($pat, $spread, $stops);

        return $pat;
    }

    public function createSurfacePattern(
        cairo_surface_t $surface,
        Spread $spread,
        ImageFilter $filter,
        ?Matrix $matrix = null,
    ): cairo_pattern_t {
        $this->initStructs();
        $pat = cairo_pattern_create_for_surface($surface);
        cairo_pattern_set_extend($pat, $this->extend($spread));
        cairo_pattern_set_filter(
            $pat,
            $filter === ImageFilter::NEAREST ? CAIRO_FILTER_NEAREST : CAIRO_FILTER_BILINEAR,
        );

        if (!is_null($matrix)) {
            cairo_matrix_init(
                $this->matrix,
                $matrix->xx,
                $matrix->yx,
                $matrix->xy,
                $matrix->yy,
                $matrix->x0,
                $matrix->y0,
            );

            if (cairo_matrix_invert($this->matrix) === CAIRO_STATUS_SUCCESS) {
                cairo_pattern_set_matrix($pat, $this->matrix);
            }
        }

        return $pat;
    }

    public function destroyPattern(cairo_pattern_t $pattern): void
    {
        cairo_pattern_destroy($pattern);
    }

    /**
     * @param list<array{offset: float, color: int}> $stops
     */
    private function configurePatternStops(cairo_pattern_t $pat, Spread $spread, array $stops): void
    {
        cairo_pattern_set_extend($pat, $this->extend($spread));

        foreach ($stops as $stop) {
            $c = $stop['color'];
            cairo_pattern_add_color_stop_rgba(
                $pat,
                $stop['offset'],
                (($c >> 16) & 0xFF) / 255.0,
                (($c >> 8) & 0xFF) / 255.0,
                ($c & 0xFF) / 255.0,
                (($c >> 24) & 0xFF) / 255.0,
            );
        }
    }

    private function extend(Spread $spread): int
    {
        return match ($spread) {
            Spread::PAD => CAIRO_EXTEND_PAD,
            Spread::REPEAT => CAIRO_EXTEND_REPEAT,
            Spread::REFLECT => CAIRO_EXTEND_REFLECT,
        };
    }

    private function cairoFormat(PixelFormat $format): int
    {
        return match ($format) {
            PixelFormat::RGB565 => CAIRO_FORMAT_RGB16_565,
            PixelFormat::R8 => CAIRO_FORMAT_A8,
            default => CAIRO_FORMAT_ARGB32,
        };
    }
}

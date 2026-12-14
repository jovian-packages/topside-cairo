<?php

use Surface\Fonts\Text;
use Surface\Fonts\FontLoading;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Painting\Testing\WatchedScript;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Painting\Testing\SceneLog as RecordingLog;
use Jovian\Graphics\Cairo\Fonts\CairoText;
use Jovian\Graphics\Cairo\Painting\CairoPaintingBridge;

require_once dirname(__DIR__).'/Fixtures/text-check.php';

/**
 * The line painted by a Cairo painter in this process, as read out of its target, set and drawn by
 * the library $driver names; with $paragraph, the paragraph aligned that way in place of the line.
 */
function paintCairoLineHere(string $driver = 'cairo', ?TextAlign $paragraph = null): array
{
    $log = new RecordingLog();
    $app = makeCairoTextApp($log, $driver);
    $run = is_null($paragraph) ? cairoTextLine() : cairoTextParagraph($paragraph);
    $bridge = new CairoPaintingBridge($app);
    $pitch = CAIRO_TEXT_WIDTH * 4;
    $target = posi_mem_alloc($pitch * CAIRO_TEXT_HEIGHT);
    $result = ['run' => $run, 'log' => $log, 'painted' => false, 'pixels' => ''];

    expect($bridge->bringOnline())->toBeTrue();
    $painter = $bridge->painter('text');

    try {
        $prepared = $painter->prepare(
            new SurfaceGeometry(CAIRO_TEXT_WIDTH, CAIRO_TEXT_HEIGHT),
            PixelFormat::ARGB8888,
            new PixelMemory($target, $pitch),
        );

        if ($prepared && !is_null($run)) {
            $result['painted'] = $painter->render(cairoTextBuffer($run));
            $result['pixels'] = cairoTextPixels($painter->memory());
        }
    } finally {
        $painter->release();
        $bridge->takeOffline();
        posi_mem_free($target);
    }

    return $result;
}

it('sets a line in the app\'s font with cairo over freetype, and its painter draws it inside the line\'s box', function () {
    $here = paintCairoLineHere();
    $run = $here['run'];

    expect($run)->not->toBeNull()
        ->and($run->library())->toBe('cairo')
        ->and($run->outline())->toBeNull()
        ->and($run->text())->toBe('Hamburgefonstiv')
        ->and($run->count())->toBe(strlen('Hamburgefonstiv'))
        ->and($run->advance())->toBeGreaterThan(0.0)
        ->and($run->ascent())->toBeGreaterThan(0.0)
        ->and($run->descent())->toBeGreaterThan(0.0)
        ->and($here['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([]);

    $ink = cairoTextInk($here['pixels'], $run);

    expect($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0);
});

it('paints the line through the thread route as it paints it here', function () {
    $here = md5(paintCairoLineHere()['pixels']);
    $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', ['thread'], 60.0);

    expect($run['timed_out'])->toBeFalse('The thread route hung.')
        ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
});

it('paints the line through the process route as it paints it here', function () {
    $here = md5(paintCairoLineHere()['pixels']);
    $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', ['process'], 60.0);

    expect($run['timed_out'])->toBeFalse('The process route hung.')
        ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
});

it('sets a line in the app\'s font with pango, and the cairo painter draws it with pango inside the line\'s box', function () {
    $here = paintCairoLineHere('pango');
    $run = $here['run'];

    expect($run)->not->toBeNull()
        ->and($run->library())->toBe('cairo')
        ->and($run->text())->toBe('Hamburgefonstiv')
        ->and($run->advance())->toBeGreaterThan(0.0)
        ->and($run->ascent())->toBeGreaterThan(0.0)
        ->and($run->descent())->toBeGreaterThan(0.0)
        ->and($here['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([]);

    $ink = cairoTextInk($here['pixels'], $run);

    expect($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0);
})->skip(fn (): bool => !extension_loaded('pango') || !extension_loaded('fontconfig'), 'ext-pango and ext-fontconfig set and draw text for the pango driver');

it('paints the pango line through the thread and process routes as it paints it here', function () {
    $here = md5(paintCairoLineHere('pango')['pixels']);

    foreach (['thread', 'process'] as $route) {
        $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', [$route, 'pango'], 60.0);

        expect($run['timed_out'])->toBeFalse("The {$route} route hung.")
            ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
    }
})->skip(fn (): bool => !extension_loaded('pango') || !extension_loaded('fontconfig'), 'ext-pango and ext-fontconfig set and draw text for the pango driver');

it('sets a paragraph to a width with pango, and the cairo painter draws its lines inside the paragraph\'s box, aligned', function () {
    $here = paintCairoLineHere('pango', TextAlign::LEFT);
    $right = paintCairoLineHere('pango', TextAlign::RIGHT);
    $paragraph = $here['run'];

    expect($paragraph)->not->toBeNull()
        ->and($paragraph->library())->toBe('cairo')
        ->and($paragraph->width())->toBe(120.0)
        ->and($paragraph->align())->toBe(TextAlign::LEFT)
        ->and($paragraph->lines())->toBeGreaterThan(2)
        ->and($paragraph->ascent())->toBeGreaterThan(0.0)
        ->and($paragraph->height())->toBeGreaterThan($paragraph->lines() * 12.0)
        ->and($right['run']->lines())->toBe($paragraph->lines())
        ->and($here['painted'])->toBeTrue()
        ->and($right['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([]);

    $ink = cairoParagraphInk($here['pixels'], $paragraph);
    $right_ink = cairoParagraphInk($right['pixels'], $right['run']);

    // Each line's glyphs ink rows of their own, and a right-aligned line starts further in.
    expect($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0)
        ->and($ink['rows'])->toBeGreaterThan($paragraph->lines() * 6)
        ->and($right_ink['outside'])->toBe(0)
        ->and($right_ink['left'])->toBeGreaterThan($ink['left']);
})->skip(fn (): bool => !extension_loaded('pango') || !extension_loaded('fontconfig'), 'ext-pango and ext-fontconfig set and draw text for the pango driver');

it('paints the pango paragraph through the thread and process routes as it paints it here', function () {
    $here = md5(paintCairoLineHere('pango', TextAlign::LEFT)['pixels']);

    foreach (['thread', 'process'] as $route) {
        $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', [$route, 'pango', 'paragraph'], 60.0);

        expect($run['timed_out'])->toBeFalse("The {$route} route hung.")
            ->and($run['result'])->toBe(['error' => null, 'pixels' => $here, 'ink' => true], $run['output']);
    }
})->skip(fn (): bool => !extension_loaded('pango') || !extension_loaded('fontconfig'), 'ext-pango and ext-fontconfig set and draw text for the pango driver');

it('sets no paragraph with cairo\'s own text calls, which show one line, and says so', function () {
    $log = new RecordingLog();
    makeCairoTextApp($log, 'cairo');

    expect(cairoTextParagraph())->toBeNull()
        ->and($log->logged("Text was not set in a paragraph: internal font driver [cairo] sets lines only; Cairo's text is wrapped by internal font driver 'pango'."))->toBeTrue();
});

it('sets a variable font\'s default face and a named instance of it as different faces', function (string $driver) {
    $log = new RecordingLog();
    $text = new CairoText(makeCairoTextApp($log, $driver));
    $file = cairoVariableFont();

    $regular = $text->line('Hamburgefonstiv', new FontSource($file), 32.0);
    $first = $text->line('Hamburgefonstiv', new FontSource($file, 0, [], 1), 32.0);

    // The first named instance of each file is a style far from its regular: narrower, or thinner.
    expect($log->warnings())->toBe([])
        ->and($regular->advance())->toBeGreaterThan(0.0)
        ->and($first->advance())->toBeGreaterThan(0.0)
        ->and(abs($regular->advance() - $first->advance()))->toBeGreaterThan(4.0);
})->with([
    'cairo' => ['cairo'],
    'pango' => ['pango'],
])->skip(fn (): bool => is_null(cairoVariableFont()) || !extension_loaded('pango') || !extension_loaded('fontconfig'), 'a variable font file at a known path, and ext-pango and ext-fontconfig for the pango driver');

it('sets no line when the font\'s file is not there, and says why', function () {
    $log = new RecordingLog();
    $text = new CairoText(makeCairoTextApp($log));

    expect($text->line('Hamburgefonstiv', new FontSource('/no/such/font.ttf'), 32.0))->toBeNull()
        ->and($log->logged('Font [/no/such/font.ttf] was not loaded: there is no file there.'))->toBeTrue()
        ->and($log->logged('Text was not set: font [/no/such/font.ttf] did not open for Cairo.'))->toBeTrue();
});

it('opens the app\'s font in cairo, through freetype, as the app boots, before any line is set, and lets it go on close', function () {
    $log = new RecordingLog();
    makeCairoTextApp($log);
    $loader = FontLoading::driver('freetype');

    // A font loading driver with a font open refuses to go offline.
    expect($loader->takeOffline())->toBeFalse()
        ->and($log->logged('FreeType font library refused to go offline: a font is still open.'))->toBeTrue();

    // Cairo frees its face once the last reference is dropped, and closes the FreeType face with it.
    Text::close();

    expect($loader->takeOffline())->toBeTrue();
});

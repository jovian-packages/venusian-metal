<?php

declare(strict_types=1);

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Core\Providers\TopsideServiceProvider;
use Jovian\Engines\Metal\Providers\VenusianMetalServiceProvider;

/*
| A real framework core with topside and this package's provider: the device is reached through topside's GPU
| manager. Every test draws on the card; none presents and none opens a window. ext-posi, the suite's alone, writes the
| memory a test hands over and reads the pixels read() answers.
*/

extension_loaded('metal') || throw new RuntimeException('ext-metal is not loaded in this PHP; these tests need it.');

pest()->beforeEach(function (): void {
    if (is_null(MTLCreateSystemDefaultDevice())) {
        $this->markTestSkipped('This machine has no Metal device.');
    }
    $this->app = core();
})->afterEach(function (): void {
    freeMemory();
})->in('Unit');

/** A booted framework core with topside's providers and this package's, its GPU driver 'metal'. */
function core(): RenderedInstance
{
    $app = new RenderedInstance(sys_get_temp_dir());
    $app->registerInstance('config', new Repository([
        'app' => ['name' => 'venusian-metal-tests'],
        'main' => ['title' => 'Metal Tests'],
        'gpu' => ['default' => 'metal'],
    ]));
    $app->register(TopsideServiceProvider::class);
    $app->register(VenusianMetalServiceProvider::class);
    $app->boot();

    return $app;
}

require_once __DIR__.'/Support/card.php';

<?php

namespace Jovian\Engines\Metal\Providers;

use Surface\Gpu\Gpu;
use Jovian\Engines\Metal\MetalDriver;
use Voyager\NutsAndBolts\ServiceProvider;

/** Registers the 'metal' GPU driver with topside's GPU component. Registering builds nothing. */
class VenusianMetalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gpu::extend('metal', fn () => new MetalDriver());
    }
}

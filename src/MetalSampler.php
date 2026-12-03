<?php

namespace Jovian\Engines\Metal;

use MTLSamplerState;
use Surface\Contracts\Gpu\Sampler;

/** A Metal sampler state. */
class MetalSampler implements Sampler
{
    public function __construct(
        public readonly MetalDevice $device,
        public readonly MTLSamplerState $state,
    ) {}

    public function release(): void {}
}

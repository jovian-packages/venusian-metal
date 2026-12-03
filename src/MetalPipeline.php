<?php

namespace Jovian\Engines\Metal;

use MTLDepthStencilState;
use MTLRenderPipelineState;
use Surface\Gpu\PipelineSpec;
use Surface\Contracts\Gpu\Pipeline;

/** A Metal render pipeline state, its depth-stencil state, and the spec it was made for. */
class MetalPipeline implements Pipeline
{
    public function __construct(
        public readonly MetalDevice $device,
        public readonly MTLRenderPipelineState $state,
        public readonly MTLDepthStencilState $stencil,
        public readonly PipelineSpec $spec,
    ) {}

    public function release(): void {}
}

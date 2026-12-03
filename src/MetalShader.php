<?php

namespace Jovian\Engines\Metal;

use MTLFunction;
use Surface\Gpu\ShaderCode;
use Surface\Contracts\Gpu\Shader;

/** A Metal function compiled from a shader's Metal shading language text. */
class MetalShader implements Shader
{
    public function __construct(
        public readonly MetalDevice $device,
        public readonly MTLFunction $function,
        public readonly ShaderCode $code,
    ) {}

    public function release(): void {}
}

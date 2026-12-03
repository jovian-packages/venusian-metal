<?php

namespace Jovian\Engines\Metal;

use MTLTexture;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\TextureFormat;

/** A Metal texture the device made. */
class MetalTexture implements Texture
{
    public function __construct(
        public readonly MetalDevice $device,
        public readonly MTLTexture $texture,
        protected readonly TextureFormat $format,
    ) {}

    public function size(): array
    {
        return [$this->texture->width(), $this->texture->height()];
    }

    public function format(): TextureFormat
    {
        return $this->format;
    }

    public function samples(): int
    {
        return $this->texture->sampleCount();
    }

    public function release(): void {}
}

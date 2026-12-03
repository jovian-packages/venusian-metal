<?php

namespace Jovian\Engines\Metal;

use MTLSize;
use MTLOrigin;
use CAMetalLayer;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/** A CAMetalLayer the driver presents into: its device and BGRA8 pixel format are the driver's, and it is not framebuffer-only. */
class MetalSwapTarget implements SwapTarget
{
    public function __construct(
        protected readonly MetalDevice $device,
        public readonly CAMetalLayer $layer,
    ) {}

    public function device(): Device
    {
        return $this->device;
    }

    public function format(): TextureFormat
    {
        return MetalFormats::texture($this->layer->pixelFormat()) ?? TextureFormat::BGRA8;
    }

    /** The layer's image keeps the size its owner gave the layer; the copy takes what fits, from the first row's first texel. */
    public function present(Texture $texture): bool
    {
        if (! $texture instanceof MetalTexture || $texture->device !== $this->device) {
            throw GpuException::anotherDevice();
        }
        if ($texture->format() !== $this->format()) {
            throw GpuException::formatNotPresented($texture->format(), $this->format());
        }
        [$width, $height] = $texture->size();
        $drawable = $this->layer->nextDrawable();
        if (is_null($drawable)) {
            return false;
        }
        $image = $drawable->texture();
        $commands = $this->device->queue->commandBuffer() ?? throw new GpuException('Metal made no command buffer to present with.');
        $blit = $commands->blitCommandEncoder() ?? throw new GpuException('Metal made no copy encoder to present with.');
        $blit->copyFromTextureSourceSliceSourceLevelSourceOriginSourceSizeToTextureDestinationSliceDestinationLevelDestinationOrigin(
            $texture->texture, 0, 0, new MTLOrigin(0, 0, 0), new MTLSize(min($width, $image->width()), min($height, $image->height()), 1), $image, 0, 0, new MTLOrigin(0, 0, 0),
        );
        $blit->endEncoding();
        $commands->presentDrawable($drawable);
        $commands->commit();

        return true;
    }

    public function release(): void {}
}

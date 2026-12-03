<?php

namespace Jovian\Engines\Metal;

use MTLSize;
use MTLBuffer;
use MTLOrigin;
use MTLResourceOptions;
use MTLBlitCommandEncoder;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\CopyPass;
use Surface\Contracts\Gpu\GpuException;

/**
 * A Metal blit encoder. Each copy reads the caller's bytes into a buffer in shared memory, which the card then copies
 * into the buffer or the texture; the batch keeps that buffer until it completes. Pixels are read to the end of the last
 * row's last pixel, not to the end of its stride.
 */
class MetalCopyPass implements CopyPass
{
    public function __construct(
        protected readonly MetalDevice $device,
        protected readonly MetalCommands $commands,
        protected readonly MTLBlitCommandEncoder $encoder,
    ) {}

    public function upload(int $address, int $length, Buffer $into, int $offset = 0): void
    {
        if ($length % 4 !== 0 || $offset % 4 !== 0) {
            throw GpuException::uploadNotInFours($length, $offset);
        }
        $this->device->mine($into);
        /** @var MetalBuffer $into */
        $staging = $this->staging($address, $length);
        $this->encoder->copyFromBufferSourceOffsetToBufferDestinationOffsetSize($staging, 0, $into->buffer, $offset, $length);
    }

    public function pixels(PixelMemory $from, Texture $into, int $x = 0, int $y = 0): void
    {
        if ($from->stride % 4 !== 0) {
            throw GpuException::strideNotInPixels($from->stride);
        }
        $this->device->mine($into);
        /** @var MetalTexture $into */
        if (! $this->device->reads($into->format(), $from->format)) {
            throw GpuException::pixelsNotInOrder($from->format, $into->format());
        }
        [$width, $height] = $into->size();
        if ($x < 0 || $y < 0 || $x + $from->width > $width || $y + $from->height > $height) {
            throw GpuException::pixelsDoNotFit($from->width, $from->height, $x, $y, $width, $height);
        }
        $length = $from->stride * ($from->height - 1) + $from->width * 4;
        $staging = $this->staging($from->address, $length);
        $this->encoder->copyFromBufferSourceOffsetSourceBytesPerRowSourceBytesPerImageSourceSizeToTextureDestinationSliceDestinationLevelDestinationOrigin(
            $staging, 0, $from->stride, $length, new MTLSize($from->width, $from->height, 1), $into->texture, 0, 0, new MTLOrigin($x, $y, 0),
        );
    }

    public function end(): void
    {
        $this->encoder->endEncoding();
    }

    protected function staging(int $address, int $length): MTLBuffer
    {
        $buffer = $this->device->device->newBufferWithBytesLengthOptions($address, $length, MTLResourceOptions::STORAGE_MODE_SHARED)
            ?? throw new GpuException("Metal made no buffer of {$length} bytes to copy from.");
        $this->commands->kept[] = $buffer;

        return $buffer;
    }
}

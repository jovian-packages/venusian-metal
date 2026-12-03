<?php

namespace Jovian\Engines\Metal;

use CAMetalLayer;
use WeakReference;
use MTLPixelFormat;
use MTLBlitCommandEncoder;
use MTLRenderCommandEncoder;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\GpuDriver;
use Surface\Contracts\Gpu\SwapTarget;
use Surface\Contracts\Gpu\GpuException;

/**
 * The 'metal' GPU driver: the Mac's default Metal device, one for the process, and the CAMetalLayers it presents into,
 * known by their native handle.
 */
class MetalDriver implements GpuDriver
{
    protected static ?MetalDevice $device = null;

    /** @var array<int, WeakReference<MetalSwapTarget>> */
    protected array $targets = [];

    public function __construct()
    {
        $this->validateInstallation();
    }

    public function takes(): array
    {
        return [CAMetalLayer::class];
    }

    public function device(): Device
    {
        return self::$device ??= new MetalDevice(MTLCreateSystemDefaultDevice() ?? throw new GpuException('This Mac has no Metal device.'));
    }

    public function target(object $lent): SwapTarget
    {
        if (! $lent instanceof CAMetalLayer) {
            throw new GpuException('The metal driver presents into a '.CAMetalLayer::class.', not a '.$lent::class.'.');
        }
        foreach ($this->targets as $handle => $kept) {
            if (is_null($kept->get())) {
                unset($this->targets[$handle]);
            }
        }
        $handle = $lent->pointer();
        $target = ($this->targets[$handle] ?? null)?->get();
        if (is_null($target)) {
            /** @var MetalDevice $device */
            $device = $this->device();
            $lent->setDevice($device->device);
            $lent->setPixelFormat(MTLPixelFormat::BGRA8_UNORM);
            $lent->setFramebufferOnly(false);
            $target = new MetalSwapTarget($device, $lent);
            $this->targets[$handle] = WeakReference::create($target);
        }

        return $target;
    }

    protected function validateInstallation(): void
    {
        if (! function_exists('MTLCreateSystemDefaultDevice')
            || ! method_exists(MTLBlitCommandEncoder::class, 'copyFromBufferSourceOffsetToBufferDestinationOffsetSize')
            || ! method_exists(MTLRenderCommandEncoder::class, 'drawIndexedPrimitivesIndexCountIndexTypeIndexBufferIndexBufferOffsetInstanceCount')) {
            throw new GpuException("Missing ext-metal with copyFromBufferSourceOffsetToBufferDestinationOffsetSize() and drawIndexedPrimitivesIndexCountIndexTypeIndexBufferIndexBufferOffsetInstanceCount(): install it using 'pie install php-io-extensions/metal'");
        }
    }
}

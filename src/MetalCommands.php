<?php

namespace Jovian\Engines\Metal;

use MTLClearColor;
use MTLLoadAction;
use MTLStoreAction;
use MTLCommandBuffer;
use Surface\Gpu\PassSpec;
use MTLCommandBufferStatus;
use MTLRenderPassDescriptor;
use Surface\Contracts\Gpu\CopyPass;
use Surface\Contracts\Gpu\Commands;
use Surface\Contracts\Gpu\RenderPass;
use Surface\Contracts\Gpu\GpuException;

/** One Metal command buffer; submit() commits it and waits for the card to finish it. */
class MetalCommands implements Commands
{
    /** @var list<object> what the batch's passes read from until it completes */
    public array $kept = [];

    public function __construct(
        protected readonly MetalDevice $device,
        public readonly MTLCommandBuffer $buffer,
    ) {}

    public function render(PassSpec $spec): RenderPass
    {
        foreach ([$spec->color, $spec->resolve, $spec->stencil] as $texture) {
            if (! is_null($texture)) {
                $this->device->mine($texture);
            }
        }
        /** @var MetalTexture $color */
        $color = $spec->color;
        $pass = MTLRenderPassDescriptor::renderPassDescriptor();
        $attachment = $pass->colorAttachments()->objectAtIndexedSubscript(0);
        $attachment->setTexture($color->texture);
        $attachment->setLoadAction(MetalFormats::load($spec->load));
        $attachment->setClearColor(new MTLClearColor($spec->clear->red, $spec->clear->green, $spec->clear->blue, $spec->clear->alpha));
        if (is_null($spec->resolve)) {
            $attachment->setStoreAction(MTLStoreAction::STORE);
        } else {
            /** @var MetalTexture $resolve */
            $resolve = $spec->resolve;
            $attachment->setResolveTexture($resolve->texture);
            $attachment->setStoreAction(MTLStoreAction::STORE_AND_MULTISAMPLE_RESOLVE);
        }
        if (! is_null($spec->stencil)) {
            /** @var MetalTexture $stencil */
            $stencil = $spec->stencil;
            $depth = $pass->depthAttachment();
            $depth->setTexture($stencil->texture);
            $depth->setLoadAction(MTLLoadAction::CLEAR);
            $depth->setClearDepth(1.0);
            $depth->setStoreAction(MTLStoreAction::DONT_CARE);
            $attachment = $pass->stencilAttachment();
            $attachment->setTexture($stencil->texture);
            $attachment->setLoadAction(MetalFormats::load($spec->stencilLoad));
            $attachment->setClearStencil($spec->stencilClear);
            $attachment->setStoreAction(MTLStoreAction::STORE);
        }
        $encoder = $this->buffer->renderCommandEncoderWithDescriptor($pass) ?? throw new GpuException('Metal made no render encoder for the pass.');

        return new MetalRenderPass($this->device, $encoder, $spec);
    }

    public function copy(): CopyPass
    {
        $encoder = $this->buffer->blitCommandEncoder() ?? throw new GpuException('Metal made no copy encoder.');

        return new MetalCopyPass($this->device, $this, $encoder);
    }

    /** @throws GpuException When the card did not complete the batch. */
    public function submit(): void
    {
        $this->buffer->commit();
        $this->buffer->waitUntilCompleted();
        $this->kept = [];
        if ($this->buffer->status() !== MTLCommandBufferStatus::COMPLETED) {
            throw new GpuException('The batch did not complete: '.($this->buffer->error()?->localizedDescription() ?? 'Metal gave no text.'));
        }
    }
}

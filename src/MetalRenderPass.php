<?php

namespace Jovian\Engines\Metal;

use MTLCullMode;
use MTLViewport;
use MTLScissorRect;
use MTLPrimitiveType;
use Surface\Gpu\PassSpec;
use MTLRenderCommandEncoder;
use InvalidArgumentException;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Sampler;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\Pipeline;
use Surface\Contracts\Gpu\RenderPass;
use Surface\Contracts\Gpu\IndexFormat;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\GpuException;

/**
 * A Metal render encoder. Metal's own orientation is topside's: +Y of clip space is up, a target's first row is its
 * top. A texture and its sampler are at the slot's index, a uniform block at the slot's buffer index, and vertex
 * buffer 0 at buffer index 14.
 */
class MetalRenderPass implements RenderPass
{
    protected ?MetalPipeline $pipeline = null;

    protected ?MetalBuffer $indices = null;

    protected IndexFormat $indexFormat = IndexFormat::UINT16;

    protected int $indexOffset = 0;

    public function __construct(
        protected readonly MetalDevice $device,
        protected readonly MTLRenderCommandEncoder $encoder,
        protected readonly PassSpec $spec,
    ) {}

    public function pipeline(Pipeline $pipeline): void
    {
        $this->device->mine($pipeline);
        /** @var MetalPipeline $pipeline */
        $wanted = $pipeline->spec;
        /** @var MetalTexture $color */
        $color = $this->spec->color;
        if ($wanted->format !== $color->format()) {
            throw GpuException::pipelineNotForPass('color format', $wanted->format->name, $color->format()->name);
        }
        if ($wanted->samples !== $color->samples()) {
            throw GpuException::pipelineNotForPass('sample count', (string) $wanted->samples, (string) $color->samples());
        }
        if (is_null($wanted->stencil) !== is_null($this->spec->stencil)) {
            throw GpuException::pipelineNotForPass('stencil target', is_null($wanted->stencil) ? 'none' : 'one', is_null($this->spec->stencil) ? 'none' : 'one');
        }
        $this->encoder->setRenderPipelineState($pipeline->state);
        $this->encoder->setDepthStencilState($pipeline->stencil);
        $this->encoder->setCullMode(MTLCullMode::NONE);
        $this->encoder->setFrontFacingWinding(MetalFormats::front());
        $this->pipeline = $pipeline;
    }

    public function viewport(float $x, float $y, float $width, float $height): void
    {
        $this->encoder->setViewport(new MTLViewport($x, $y, $width, $height, 0.0, 1.0));
    }

    public function scissor(int $x, int $y, int $width, int $height): void
    {
        [$targetWidth, $targetHeight] = $this->spec->color->size();
        $left = min($targetWidth, max(0, $x));
        $top = min($targetHeight, max(0, $y));
        $right = max($left, min($targetWidth, $x + $width));
        $bottom = max($top, min($targetHeight, $y + $height));
        $this->encoder->setScissorRect(new MTLScissorRect($left, $top, $right - $left, $bottom - $top));
    }

    public function stencilReference(int $reference): void
    {
        if ($reference < 0 || $reference > 0xFF) {
            throw new InvalidArgumentException("A stencil reference is 0 to 255, got {$reference}.");
        }
        $this->encoder->setStencilReferenceValue($reference);
    }

    public function vertices(int $slot, Buffer $buffer, int $offset = 0): void
    {
        $this->device->mine($buffer);
        /** @var MetalBuffer $buffer */
        $this->encoder->setVertexBufferOffsetAtIndex($buffer->buffer, $offset, 14 + $slot);
    }

    public function indices(Buffer $buffer, IndexFormat $format, int $offset = 0): void
    {
        $this->device->mine($buffer);
        /** @var MetalBuffer $buffer */
        $this->indices = $buffer;
        $this->indexFormat = $format;
        $this->indexOffset = $offset;
    }

    public function textures(ShaderStage $stage, int $slot, Texture $texture, Sampler $sampler): void
    {
        $this->device->mine($texture);
        $this->device->mine($sampler);
        /** @var MetalTexture $texture */
        /** @var MetalSampler $sampler */
        match ($stage) {
            ShaderStage::VERTEX => [$this->encoder->setVertexTextureAtIndex($texture->texture, $slot), $this->encoder->setVertexSamplerStateAtIndex($sampler->state, $slot)],
            ShaderStage::FRAGMENT => [$this->encoder->setFragmentTextureAtIndex($texture->texture, $slot), $this->encoder->setFragmentSamplerStateAtIndex($sampler->state, $slot)],
        };
    }

    public function uniforms(ShaderStage $stage, int $slot, string $values): void
    {
        match ($stage) {
            ShaderStage::VERTEX => $this->encoder->setVertexBytesLengthAtIndex($values, strlen($values), $slot),
            ShaderStage::FRAGMENT => $this->encoder->setFragmentBytesLengthAtIndex($values, strlen($values), $slot),
        };
    }

    public function draw(int $vertices, int $instances = 1, int $firstVertex = 0): void
    {
        $this->encoder->drawPrimitivesVertexStartVertexCountInstanceCount($this->primitive(), $firstVertex, $vertices, $instances);
    }

    public function drawIndexed(int $indices, int $instances = 1, int $firstIndex = 0): void
    {
        $buffer = $this->indices ?? throw new GpuException('A pass draws indexed only after indices() names the buffer.');
        $this->encoder->drawIndexedPrimitivesIndexCountIndexTypeIndexBufferIndexBufferOffsetInstanceCount(
            $this->primitive(),
            $indices,
            MetalFormats::index($this->indexFormat),
            $buffer->buffer,
            $this->indexOffset + $firstIndex * MetalFormats::indexSize($this->indexFormat),
            $instances,
        );
    }

    public function end(): void
    {
        $this->encoder->endEncoding();
    }

    protected function primitive(): MTLPrimitiveType
    {
        $pipeline = $this->pipeline ?? throw new GpuException('A pass draws only after pipeline() names one.');

        return MetalFormats::primitive($pipeline->spec->primitive);
    }
}

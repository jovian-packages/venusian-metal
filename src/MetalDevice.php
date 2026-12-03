<?php

namespace Jovian\Engines\Metal;

use MTLSize;
use MTLDevice;
use MTLOrigin;
use MTLStorageMode;
use MTLTextureType;
use MTLPixelFormat;
use MTLCommandQueue;
use MTLTextureUsage;
use MTLColorWriteMask;
use MTLCompileOptions;
use MTLResourceOptions;
use MTLCompareFunction;
use MTLVertexDescriptor;
use MTLDepthStencilState;
use MTLTextureDescriptor;
use MTLStencilDescriptor;
use MTLSamplerDescriptor;
use MTLCommandBufferStatus;
use Surface\Gpu\BufferSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\StencilFace;
use Surface\Gpu\SamplerSpec;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\StencilSpec;
use Surface\Gpu\PipelineSpec;
use MTLDepthStencilDescriptor;
use MTLRenderPipelineDescriptor;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Shader;
use Surface\Contracts\Gpu\Feature;
use Surface\Contracts\Gpu\Sampler;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\Commands;
use Surface\Contracts\Gpu\Pipeline;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\TextureUse;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

/**
 * The Mac's default Metal device and one command queue. Textures are in the card's private memory; a read goes
 * through a buffer in shared memory, which the PixelMemory it answers owns.
 */
class MetalDevice implements Device
{
    public readonly MTLCommandQueue $queue;

    public function __construct(public readonly MTLDevice $device)
    {
        $this->queue = $device->newCommandQueue() ?? throw new GpuException('Metal made no command queue.');
    }

    /** ext-metal binds no compute pipeline. */
    public function supports(Feature $feature): bool
    {
        return false;
    }

    /** Every Mac GPU family renders to RGBA8Unorm, BGRA8Unorm and Depth32Float_Stencil8, by Apple's pixel format capabilities. */
    public function renders(TextureFormat $format): bool
    {
        return true;
    }

    /** The most samples the device takes, the same for every format. */
    public function samples(TextureFormat $format): int
    {
        foreach ([8, 4, 2] as $count) {
            if ($this->device->supportsTextureSampleCount($count)) {
                return $count;
            }
        }

        return 1;
    }

    /** A copy keeps a texture's bytes as they are: a color texture is read in its own byte order. */
    public function reads(TextureFormat $format, FormatSpec $memory): bool
    {
        $orders = match ($format) {
            TextureFormat::RGBA8 => [FormatSpec::rgba8Premultiplied(), FormatSpec::rgba8Straight()],
            TextureFormat::BGRA8 => [FormatSpec::bgra8Premultiplied(), FormatSpec::bgra8Straight()],
            TextureFormat::DEPTH_STENCIL => [],
        };
        foreach ($orders as $order) {
            if ($order->equals($memory)) {
                return true;
            }
        }

        return false;
    }

    public function languages(): array
    {
        return ['msl'];
    }

    public function texture(TextureSpec $spec): Texture
    {
        if ($spec->samples > $this->samples($spec->format)) {
            throw GpuException::textureNotMade($spec, "the device takes at most {$this->samples($spec->format)} samples.");
        }
        $descriptor = MTLTextureDescriptor::new();
        $descriptor->setTextureType($spec->samples > 1 ? MTLTextureType::TYPE_2D_MULTISAMPLE : MTLTextureType::TYPE_2D);
        $descriptor->setPixelFormat(MetalFormats::pixel($spec->format));
        $descriptor->setWidth($spec->width);
        $descriptor->setHeight($spec->height);
        $descriptor->setSampleCount($spec->samples);
        $usage = 0;
        if ($spec->uses(TextureUse::TARGET)) {
            $usage |= MTLTextureUsage::RENDER_TARGET->value;
        }
        if ($spec->uses(TextureUse::SAMPLED)) {
            $usage |= MTLTextureUsage::SHADER_READ->value;
        }
        $descriptor->setUsage($usage);
        $descriptor->setStorageMode(MTLStorageMode::PRIVATE);
        $texture = $this->device->newTextureWithDescriptor($descriptor);
        if (is_null($texture)) {
            throw GpuException::textureNotMade($spec, 'Metal made none.');
        }

        return new MetalTexture($this, $texture, $spec->format);
    }

    public function buffer(BufferSpec $spec): Buffer
    {
        $buffer = $this->device->newBufferWithLengthOptions($spec->length, MTLResourceOptions::STORAGE_MODE_PRIVATE)
            ?? throw new GpuException("Metal made no buffer of {$spec->length} bytes.");

        return new MetalBuffer($this, $buffer);
    }

    public function sampler(SamplerSpec $spec): Sampler
    {
        $descriptor = MTLSamplerDescriptor::new();
        $descriptor->setMinFilter(MetalFormats::filter($spec->shrunk));
        $descriptor->setMagFilter(MetalFormats::filter($spec->enlarged));
        $descriptor->setSAddressMode(MetalFormats::address($spec->across));
        $descriptor->setTAddressMode(MetalFormats::address($spec->down));
        $state = $this->device->newSamplerStateWithDescriptor($descriptor) ?? throw new GpuException('Metal made no sampler.');

        return new MetalSampler($this, $state);
    }

    public function shader(ShaderCode $code): Shader
    {
        $source = $code->sources['msl'] ?? throw GpuException::noLanguage($code->languages(), $this->languages());
        $error = null;
        $library = $this->device->newLibraryWithSourceOptionsError($source->code, MTLCompileOptions::new(), $error);
        if (is_null($library)) {
            throw GpuException::shaderRefused(is_null($error) ? 'Metal gave no text.' : $error->localizedDescription());
        }
        $function = $library->newFunctionWithName($source->entryPoint)
            ?? throw GpuException::shaderRefused("the code has no function named '{$source->entryPoint}'.");

        return new MetalShader($this, $function, $code);
    }

    public function pipeline(PipelineSpec $spec): Pipeline
    {
        $this->mine($spec->vertex);
        $this->mine($spec->fragment);
        /** @var MetalShader $vertex */
        $vertex = $spec->vertex;
        /** @var MetalShader $fragment */
        $fragment = $spec->fragment;
        $descriptor = MTLRenderPipelineDescriptor::new();
        $descriptor->setVertexFunction($vertex->function);
        $descriptor->setFragmentFunction($fragment->function);
        $descriptor->setRasterSampleCount($spec->samples);
        if ($spec->layout->buffers !== []) {
            $layout = MTLVertexDescriptor::vertexDescriptor();
            foreach ($spec->layout->buffers as $slot => $buffer) {
                $entry = $layout->layouts()->objectAtIndexedSubscript(14 + $slot);
                $entry->setStride($buffer->stride);
                $entry->setStepFunction(MetalFormats::step($buffer->rate));
            }
            foreach ($spec->layout->attributes as $attribute) {
                $entry = $layout->attributes()->objectAtIndexedSubscript($attribute->location);
                $entry->setFormat(MetalFormats::vertex($attribute->format));
                $entry->setOffset($attribute->offset);
                $entry->setBufferIndex(14 + $attribute->buffer);
            }
            $descriptor->setVertexDescriptor($layout);
        }
        $color = $descriptor->colorAttachments()->objectAtIndexedSubscript(0);
        $color->setPixelFormat(MetalFormats::pixel($spec->format));
        $color->setWriteMask($spec->writesColor ? MTLColorWriteMask::ALL : MTLColorWriteMask::NONE);
        if (! is_null($spec->blend)) {
            $color->setBlendingEnabled(true);
            $color->setSourceRGBBlendFactor(MetalFormats::blendFactor($spec->blend->colorSource));
            $color->setDestinationRGBBlendFactor(MetalFormats::blendFactor($spec->blend->colorDestination));
            $color->setSourceAlphaBlendFactor(MetalFormats::blendFactor($spec->blend->alphaSource));
            $color->setDestinationAlphaBlendFactor(MetalFormats::blendFactor($spec->blend->alphaDestination));
            $color->setRgbBlendOperation(MetalFormats::blendOperation($spec->blend->operation));
            $color->setAlphaBlendOperation(MetalFormats::blendOperation($spec->blend->operation));
        }
        if (! is_null($spec->stencil)) {
            $descriptor->setDepthAttachmentPixelFormat(MTLPixelFormat::DEPTH32_FLOAT_STENCIL8);
            $descriptor->setStencilAttachmentPixelFormat(MTLPixelFormat::DEPTH32_FLOAT_STENCIL8);
        }
        $error = null;
        $state = $this->device->newRenderPipelineStateWithDescriptorError($descriptor, $error);
        if (is_null($state)) {
            throw GpuException::pipelineRefused(is_null($error) ? 'Metal gave no text.' : $error->localizedDescription());
        }

        return new MetalPipeline($this, $state, $this->stencil($spec->stencil), $spec);
    }

    public function commands(): Commands
    {
        $buffer = $this->queue->commandBuffer() ?? throw new GpuException('Metal made no command buffer.');

        return new MetalCommands($this, $buffer);
    }

    public function read(Texture $texture, FormatSpec $format): PixelMemory
    {
        $this->mine($texture);
        if (! $this->reads($texture->format(), $format)) {
            throw GpuException::formatNotRead($texture->format(), $format);
        }
        if ($texture->samples() > 1) {
            throw new GpuException("A texture of {$texture->samples()} samples is not read; resolve it into one that is.");
        }
        [$width, $height] = $texture->size();
        $memory = $this->device->newBufferWithLengthOptions($width * $height * 4, MTLResourceOptions::STORAGE_MODE_SHARED)
            ?? throw new GpuException("Metal made no buffer of {$width} by {$height} pixels to read into.");
        $commands = $this->queue->commandBuffer() ?? throw new GpuException('Metal made no command buffer.');
        $blit = $commands->blitCommandEncoder() ?? throw new GpuException('Metal made no copy encoder.');
        $blit->copyFromTextureSourceSliceSourceLevelSourceOriginSourceSizeToBufferDestinationOffsetDestinationBytesPerRowDestinationBytesPerImage(
            $texture->texture, 0, 0, new MTLOrigin(0, 0, 0), new MTLSize($width, $height, 1), $memory, 0, $width * 4, $width * $height * 4,
        );
        $blit->endEncoding();
        $commands->commit();
        $commands->waitUntilCompleted();
        if ($commands->status() !== MTLCommandBufferStatus::COMPLETED) {
            throw new GpuException('The read did not complete: '.($commands->error()?->localizedDescription() ?? 'Metal gave no text.'));
        }

        return new PixelMemory($memory->contents(), $width, $height, $width * 4, $format, $memory);
    }

    /**
     * Refuses a texture, buffer, sampler, shader or pipeline another device made.
     *
     * @throws GpuException When $handle is not this device's.
     */
    public function mine(object $handle): void
    {
        $ours = ($handle instanceof MetalTexture || $handle instanceof MetalBuffer || $handle instanceof MetalSampler
            || $handle instanceof MetalShader || $handle instanceof MetalPipeline) && $handle->device === $this;
        if (! $ours) {
            throw GpuException::anotherDevice();
        }
    }

    /**
     * The pipeline's depth-stencil state: depth compared ALWAYS and never written, with the stencil's faces when the
     * pipeline has a StencilSpec and no stencil descriptors when it has none, which is Metal's state of no test.
     */
    protected function stencil(?StencilSpec $spec): MTLDepthStencilState
    {
        $descriptor = MTLDepthStencilDescriptor::new();
        $descriptor->setDepthCompareFunction(MTLCompareFunction::ALWAYS);
        $descriptor->setDepthWriteEnabled(false);
        if (! is_null($spec)) {
            $descriptor->setFrontFaceStencil($this->face($spec, $spec->front));
            $descriptor->setBackFaceStencil($this->face($spec, $spec->back));
        }

        return $this->device->newDepthStencilStateWithDescriptor($descriptor) ?? throw new GpuException('Metal made no stencil state.');
    }

    protected function face(StencilSpec $spec, StencilFace $face): MTLStencilDescriptor
    {
        $descriptor = MTLStencilDescriptor::new();
        $descriptor->setStencilCompareFunction(MetalFormats::compare($spec->compare));
        $descriptor->setStencilFailureOperation(MetalFormats::stencil($face->fail));
        $descriptor->setDepthFailureOperation(MetalFormats::stencil($face->depthFail));
        $descriptor->setDepthStencilPassOperation(MetalFormats::stencil($face->pass));
        $descriptor->setReadMask($spec->readMask);
        $descriptor->setWriteMask($spec->writeMask);

        return $descriptor;
    }
}

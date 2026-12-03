<?php

declare(strict_types=1);

use Surface\Gpu\PassSpec;
use Surface\Gpu\BlendSpec;
use Surface\Gpu\SamplerSpec;
use Surface\Gpu\StencilFace;
use Surface\Gpu\StencilSpec;
use Surface\Gpu\PipelineSpec;
use Surface\Gpu\VertexLayout;
use Surface\NutsAndBolts\Color;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\BufferUse;
use Surface\Contracts\Gpu\TextureUse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\BlendFactor;
use Surface\Contracts\Gpu\IndexFormat;
use Surface\Contracts\Gpu\RenderPass;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\TextureFormat;
use Surface\Contracts\Gpu\SamplerFilter;
use Surface\Contracts\Gpu\CompareFunction;
use Surface\Contracts\Gpu\StencilOperation;

beforeEach(fn () => needsPosi());

/** A pipeline of 'placed' and 'solid' into RGBA8, with what $options name. */
function solidPipeline(mixed ...$options): Surface\Contracts\Gpu\Pipeline
{
    return device()->pipeline(new PipelineSpec(shader(ShaderStage::VERTEX, 'placed'), shader(ShaderStage::FRAGMENT, 'solid', uniformSlots: 1), placedLayout(), TextureFormat::RGBA8, ...$options));
}

/** Draws the triangles at $positions in one color, with one instance at no offset unless $offsets says more. */
function drawSolid(RenderPass $pass, string $positions, Color $color, string $offsets = ''): void
{
    $offsets = $offsets === '' ? floats(0.0, 0.0) : $offsets;
    $pass->vertices(0, bufferOf($positions));
    $pass->vertices(1, bufferOf($offsets));
    $pass->uniforms(ShaderStage::FRAGMENT, 0, floats($color->red, $color->green, $color->blue, $color->alpha));
    $pass->draw(intdiv(strlen($positions), 8), intdiv(strlen($offsets), 8));
}

function read(Surface\Contracts\Gpu\Texture $texture): PixelMemory
{
    return device()->read($texture, FormatSpec::rgba8Premultiplied());
}

it('draws a triangle in the color of its uniform block, with +Y of clip space up', function (): void {
    $target = target(8, 8);
    pass(new PassSpec($target, clear: new Color(0.0, 0.0, 0.0, 1.0)), function (RenderPass $pass): void {
        $pass->pipeline(solidPipeline());
        drawSolid($pass, floats(-1.0, 1.0, 1.0, 1.0, -1.0, 0.0), new Color(1.0, 0.0, 0.0, 1.0));
    });
    $memory = read($target);

    expect(pixel($memory, 1, 0))->toBe('ff0000ff')
        ->and(pixel($memory, 1, 6))->toBe('000000ff');
});

it('samples what one pass drew in a second, its first row the top in both', function (): void {
    $drawn = target(8, 8, uses: [TextureUse::TARGET, TextureUse::SAMPLED]);
    pass(new PassSpec($drawn, clear: new Color(0.0, 0.0, 1.0, 1.0)), function (RenderPass $pass): void {
        $pass->pipeline(solidPipeline());
        drawSolid($pass, floats(-1.0, 1.0, 3.0, 1.0, -1.0, 0.0), new Color(1.0, 0.0, 0.0, 1.0));
    });
    $copy = target(8, 8);
    $sampler = device()->sampler(new SamplerSpec(SamplerFilter::NEAREST, SamplerFilter::NEAREST));
    pass(new PassSpec($copy), function (RenderPass $pass) use ($drawn, $sampler): void {
        $pass->pipeline(device()->pipeline(new PipelineSpec(shader(ShaderStage::VERTEX, 'covering'), shader(ShaderStage::FRAGMENT, 'sampled', textureSlots: 1), new VertexLayout(), TextureFormat::RGBA8)));
        $pass->textures(ShaderStage::FRAGMENT, 0, $drawn, $sampler);
        $pass->draw(3);
    });
    $memory = read($copy);

    expect(pixel($memory, 4, 0))->toBe('ff0000ff')
        ->and(pixel($memory, 4, 7))->toBe('0000ffff');
});

it('samples NEAREST and LINEAR as the sampler says', function (string $filter, int $width, int $x, string $middle): void {
    $source = target(2, 1, uses: [TextureUse::SAMPLED]);
    $commands = device()->commands();
    $copy = $commands->copy();
    $copy->pixels(new PixelMemory(memoryOf(pack('C8', 0, 0, 0, 255, 254, 254, 254, 255)), 2, 1, 8, FormatSpec::rgba8Straight(), new stdClass()), $source);
    $copy->end();
    $commands->submit();
    $wide = target($width, 1);
    $sampler = device()->sampler(new SamplerSpec(SamplerFilter::{$filter}, SamplerFilter::{$filter}));
    pass(new PassSpec($wide), function (RenderPass $pass) use ($source, $sampler): void {
        $pass->pipeline(device()->pipeline(new PipelineSpec(shader(ShaderStage::VERTEX, 'covering'), shader(ShaderStage::FRAGMENT, 'sampled', textureSlots: 1), new VertexLayout(), TextureFormat::RGBA8)));
        $pass->textures(ShaderStage::FRAGMENT, 0, $source, $sampler);
        $pass->draw(3);
    });

    expect(pixel(read($wide), $x, 0))->toBe($middle)
        ->and(pixel(read($wide), 0, 0))->toBe('000000ff');
})->with([
    'nearest, past the middle of a 4-wide target' => ['NEAREST', 4, 2, 'fefefeff'],
    'linear, at the middle of a 3-wide target' => ['LINEAR', 3, 1, '7f7f7fff'],
]);

it('draws a buffer read for each instance with an instanced draw', function (): void {
    $target = target(8, 8);
    pass(new PassSpec($target), function (RenderPass $pass): void {
        $pass->pipeline(solidPipeline());
        drawSolid($pass, floats(-1.0, 1.0, -0.5, 1.0, -1.0, 0.5), new Color(0.0, 1.0, 0.0, 1.0), floats(0.0, 0.0, 1.0, -1.0));
    });
    $memory = read($target);

    expect(pixel($memory, 0, 0))->toBe('00ff00ff')
        ->and(pixel($memory, 4, 4))->toBe('00ff00ff')
        ->and(pixel($memory, 6, 1))->toBe('00000000');
});

it('draws through an index buffer from the first index asked', function (): void {
    $target = target(8, 8);
    pass(new PassSpec($target), function (RenderPass $pass): void {
        $pass->pipeline(solidPipeline());
        $pass->vertices(0, bufferOf(floats(-1.0, 1.0, 1.0, 1.0, 1.0, -1.0, -1.0, -1.0)));
        $pass->vertices(1, bufferOf(floats(0.0, 0.0)));
        $pass->uniforms(ShaderStage::FRAGMENT, 0, floats(0.0, 0.0, 1.0, 1.0));
        $pass->indices(bufferOf(pack('v6', 0, 1, 2, 0, 2, 3), BufferUse::INDEX), IndexFormat::UINT16);
        $pass->drawIndexed(3, 1, 3);
    });
    $memory = read($target);

    expect(pixel($memory, 1, 6))->toBe('0000ffff')
        ->and(pixel($memory, 6, 1))->toBe('00000000');
});

it('blends a draw over what the target holds', function (): void {
    $target = target(4, 4);
    pass(new PassSpec($target, clear: new Color(1.0, 0.0, 0.0, 1.0)), function (RenderPass $pass): void {
        $pass->pipeline(solidPipeline(blend: new BlendSpec(BlendFactor::ONE, BlendFactor::ONE, BlendFactor::ONE, BlendFactor::ONE)));
        drawSolid($pass, floats(-1.0, 1.0, 3.0, 1.0, -1.0, -3.0), new Color(0.0, 0.0, 1.0, 1.0));
    });

    expect(pixel(read($target), 2, 2))->toBe('ff00ffff');
});

it('marks the stencil by face, counter-clockwise as seen with the first row at the top being the front, writing no color', function (): void {
    $target = target(8, 8);
    $stencil = target(8, 8, TextureFormat::DEPTH_STENCIL);
    pass(new PassSpec($target, stencil: $stencil), function (RenderPass $pass): void {
        $pass->pipeline(solidPipeline(stencil: new StencilSpec(CompareFunction::ALWAYS, front: new StencilFace(pass: StencilOperation::REPLACE), back: new StencilFace(pass: StencilOperation::KEEP)), writesColor: false));
        $pass->stencilReference(1);
        drawSolid($pass, floats(-1.0, 0.5, -1.0, -1.0, 0.5, -1.0, -0.5, 1.0, 1.0, 1.0, 1.0, -0.5), new Color(1.0, 1.0, 1.0, 1.0));
        $pass->pipeline(solidPipeline(stencil: new StencilSpec(CompareFunction::EQUAL, writeMask: 0)));
        drawSolid($pass, floats(-1.0, 1.0, 3.0, 1.0, -1.0, -3.0), new Color(0.0, 1.0, 0.0, 1.0));
    });
    $memory = read($target);

    expect(pixel($memory, 1, 6))->toBe('00ff00ff')
        ->and(pixel($memory, 6, 1))->toBe('00000000')
        ->and(pixel($memory, 6, 6))->toBe('00000000');
});

it('resolves a multisampled target into one it reads', function (): void {
    $samples = device()->samples(TextureFormat::RGBA8);
    $target = target(4, 4, samples: $samples);
    $resolved = target(4, 4);
    pass(new PassSpec($target, resolve: $resolved), function (RenderPass $pass) use ($samples): void {
        $pass->pipeline(solidPipeline(samples: $samples));
        drawSolid($pass, floats(-1.0, 1.0, 3.0, 1.0, -1.0, -3.0), new Color(0.0, 1.0, 0.0, 1.0));
    });

    expect($samples)->toBeGreaterThan(1)
        ->and(pixel(read($resolved), 2, 2))->toBe('00ff00ff');
});

it('uploads into a buffer at an offset, leaving what is before it', function (): void {
    $buffer = bufferOf(floats(5.0, 5.0, 5.0, 5.0, 5.0, 5.0, 5.0, 5.0));
    $commands = device()->commands();
    $copy = $commands->copy();
    $copy->upload(memoryOf(floats(-1.0, 1.0, 1.0, 1.0, -1.0, -1.0)), 24, $buffer, 8);
    $copy->end();
    $commands->submit();
    $target = target(8, 8);
    pass(new PassSpec($target), function (RenderPass $pass) use ($buffer): void {
        $pass->pipeline(solidPipeline());
        $pass->vertices(0, $buffer, 8);
        $pass->vertices(1, bufferOf(floats(0.0, 0.0)));
        $pass->uniforms(ShaderStage::FRAGMENT, 0, floats(1.0, 1.0, 0.0, 1.0));
        $pass->draw(3);
    });
    $memory = read($target);

    expect(pixel($memory, 1, 1))->toBe('ffff00ff')
        ->and(pixel($memory, 6, 6))->toBe('00000000');
});

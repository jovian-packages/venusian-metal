<?php

declare(strict_types=1);

use Surface\Gpu\Gpu;
use Surface\Gpu\PassSpec;
use Surface\Gpu\BufferSpec;
use Surface\Gpu\ShaderCode;
use Surface\Gpu\TextureSpec;
use Surface\Gpu\VertexBuffer;
use Surface\Gpu\VertexLayout;
use Surface\Gpu\ShaderSource;
use Surface\Gpu\VertexAttribute;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\Buffer;
use Surface\Contracts\Gpu\Device;
use Surface\Contracts\Gpu\Shader;
use Surface\Contracts\Gpu\Texture;
use Surface\Contracts\Gpu\BufferUse;
use Surface\Contracts\Gpu\TextureUse;
use Surface\Contracts\Gpu\VertexRate;
use Surface\Contracts\Gpu\ShaderStage;
use Surface\Contracts\Gpu\VertexFormat;
use Surface\Contracts\Gpu\TextureFormat;

/*
| What the tests share: the device, the suite's shaders, buffers filled from memory ext-posi writes, and pixels read
| back through ext-posi. A test that reads or writes memory is skipped where ext-posi is not loaded.
*/

function device(): Device
{
    return Gpu::device();
}

/** Skips the running test, by name, where ext-posi is not loaded. */
function needsPosi(): void
{
    if (! extension_loaded('posi')) {
        test()->markTestSkipped('ext-posi is not loaded: the suite writes and reads memory with it.');
    }
}

/** A shader of the suite's own file, tests/Shaders/suite.metal, by its function's name. */
function shader(ShaderStage $stage, string $function, int $textureSlots = 0, int $uniformSlots = 0): Shader
{
    return device()->shader(new ShaderCode($stage, $textureSlots, $uniformSlots, [
        'msl' => new ShaderSource(file_get_contents(__DIR__.'/../Shaders/suite.metal'), $function),
    ]));
}

/** The layout 'placed' reads: positions in buffer 0 for each vertex, an offset in buffer 1 for each instance. */
function placedLayout(): VertexLayout
{
    return new VertexLayout(
        [new VertexBuffer(8), new VertexBuffer(8, VertexRate::INSTANCE)],
        [new VertexAttribute(0, 0, VertexFormat::FLOAT2), new VertexAttribute(1, 1, VertexFormat::FLOAT2)],
    );
}

/** @var list<int> */
$GLOBALS['suite-memory'] = [];

/** The address of memory ext-posi allocates and fills with $bytes, freed after the test. */
function memoryOf(string $bytes): int
{
    $address = posi_mem_alloc(strlen($bytes));
    posi_mem_write($address, $bytes);
    $GLOBALS['suite-memory'][] = $address;

    return $address;
}

function freeMemory(): void
{
    foreach ($GLOBALS['suite-memory'] as $address) {
        posi_mem_free($address);
    }
    $GLOBALS['suite-memory'] = [];
}

/** A buffer on the card holding $bytes, uploaded from memory ext-posi wrote. */
function bufferOf(string $bytes, BufferUse $use = BufferUse::VERTEX): Buffer
{
    $buffer = device()->buffer(new BufferSpec(strlen($bytes), $use));
    $commands = device()->commands();
    $copy = $commands->copy();
    $copy->upload(memoryOf($bytes), strlen($bytes), $buffer);
    $copy->end();
    $commands->submit();

    return $buffer;
}

/** Floats as the card reads them. */
function floats(float ...$values): string
{
    return pack('g*', ...$values);
}

/** A target of $width by $height in $format, made to be drawn into and read. */
function target(int $width, int $height, TextureFormat $format = TextureFormat::RGBA8, int $samples = 1, array $uses = [TextureUse::TARGET]): Texture
{
    return device()->texture(new TextureSpec($width, $height, $format, $uses, $samples));
}

/** The four bytes of the pixel at ($x, $y), in memory order, as hex: copied into memory ext-posi holds and read there. */
function pixel(PixelMemory $memory, int $x, int $y): string
{
    $copy = memoryOf("\0\0\0\0");
    memcpy($copy, $memory->address + $y * $memory->stride + $x * 4, 4);

    return bin2hex(posi_mem_read($copy, 4));
}

/** Runs one pass into $spec's targets: $draw is handed the pass, and the batch is submitted. */
function pass(PassSpec $spec, Closure $draw): void
{
    $commands = device()->commands();
    $pass = $commands->render($spec);
    $draw($pass);
    $pass->end();
    $commands->submit();
}

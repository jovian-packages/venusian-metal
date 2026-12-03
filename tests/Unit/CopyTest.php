<?php

declare(strict_types=1);

use Surface\Gpu\PassSpec;
use Surface\Gpu\BufferSpec;
use Surface\Gpu\TextureSpec;
use Surface\NutsAndBolts\Color;
use Surface\Engines\PixelMemory;
use Surface\Contracts\Gpu\BufferUse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Gpu\TextureUse;
use Jovian\Engines\Metal\MetalDevice;
use Surface\Contracts\Gpu\GpuException;
use Surface\Contracts\Gpu\TextureFormat;

beforeEach(fn () => needsPosi());

it('copies pixels into a texture at a place, at the memory\'s stride, and reads them back', function (): void {
    $texture = target(4, 4, uses: [TextureUse::TARGET, TextureUse::SAMPLED]);
    pass(new PassSpec($texture, clear: new Color(0.0, 0.0, 0.0, 1.0)), fn () => null);
    $commands = device()->commands();
    $copy = $commands->copy();
    $copy->pixels(new PixelMemory(memoryOf(pack('C12', 255, 0, 0, 255, 9, 9, 9, 9, 0, 0, 255, 255)), 1, 2, 8, FormatSpec::rgba8Straight(), new stdClass()), $texture, 2, 1);
    $copy->end();
    $commands->submit();
    $memory = device()->read($texture, FormatSpec::rgba8Straight());

    expect(pixel($memory, 2, 1))->toBe('ff0000ff')
        ->and(pixel($memory, 2, 2))->toBe('0000ffff')
        ->and(pixel($memory, 3, 1))->toBe('000000ff');
});

it('refuses pixels at a stride that is not whole pixels, in another byte order, or that do not fit', function (): void {
    $texture = target(4, 4, uses: [TextureUse::SAMPLED]);
    $address = memoryOf(str_repeat("\0", 64));
    $commands = device()->commands();
    $copy = $commands->copy();

    try {
        expect(fn () => $copy->pixels(new PixelMemory($address, 2, 2, 10, FormatSpec::rgba8Straight(), new stdClass()), $texture))
            ->toThrow(GpuException::class, 'A stride of 10 bytes is not a whole number of pixels.')
            ->and(fn () => $copy->pixels(new PixelMemory($address, 2, 2, 8, FormatSpec::bgra8Premultiplied(), new stdClass()), $texture))
            ->toThrow(GpuException::class, "Pixels in '".FormatSpec::bgra8Premultiplied()->describe()."' are not in the byte order of a RGBA8 texture.")
            ->and(fn () => $copy->pixels(new PixelMemory($address, 2, 2, 8, FormatSpec::rgba8Straight(), new stdClass()), $texture, 3, 0))
            ->toThrow(GpuException::class, '2 by 2 pixels at 3, 0 do not fit in a 4 by 4 texture.');
    } finally {
        $copy->end();
        $commands->submit();
    }
});

it('refuses an upload whose length or offset is not whole fours of bytes', function (): void {
    $buffer = device()->buffer(new BufferSpec(64, BufferUse::VERTEX));
    $address = memoryOf(str_repeat("\0", 64));
    $commands = device()->commands();
    $copy = $commands->copy();

    try {
        expect(fn () => $copy->upload($address, 6, $buffer))
            ->toThrow(GpuException::class, "An upload's length and offset are multiples of four bytes, got a length of 6 at an offset of 0.")
            ->and(fn () => $copy->upload($address, 8, $buffer, 2))
            ->toThrow(GpuException::class, "An upload's length and offset are multiples of four bytes, got a length of 8 at an offset of 2.");
    } finally {
        $copy->end();
        $commands->submit();
    }
});

it('reads a texture in each format it says it reads, top row first, and refuses another', function (): void {
    $rgba = target(2, 2);
    $bgra = target(2, 2, TextureFormat::BGRA8);
    pass(new PassSpec($rgba, clear: new Color(1.0, 0.0, 0.0, 1.0)), fn () => null);
    pass(new PassSpec($bgra, clear: new Color(1.0, 0.0, 0.0, 1.0)), fn () => null);

    expect(pixel(device()->read($rgba, FormatSpec::rgba8Premultiplied()), 1, 1))->toBe('ff0000ff')
        ->and(pixel(device()->read($rgba, FormatSpec::rgba8Straight()), 0, 0))->toBe('ff0000ff')
        ->and(pixel(device()->read($bgra, FormatSpec::bgra8Premultiplied()), 1, 0))->toBe('0000ffff')
        ->and(pixel(device()->read($bgra, FormatSpec::bgra8Straight()), 0, 1))->toBe('0000ffff')
        ->and(device()->read($rgba, FormatSpec::rgba8Straight())->stride)->toBe(8)
        ->and(fn () => device()->read($rgba, FormatSpec::bgra8Premultiplied()))
        ->toThrow(GpuException::class, "The RGBA8 texture is not read back as '".FormatSpec::bgra8Premultiplied()->describe()."'.");
});

it('refuses in a copy what another device made', function (): void {
    $other = new MetalDevice(MTLCreateSystemDefaultDevice());
    $address = memoryOf(str_repeat("\0", 16));
    $commands = device()->commands();
    $copy = $commands->copy();

    try {
        expect(fn () => $copy->upload($address, 16, $other->buffer(new BufferSpec(16, BufferUse::VERTEX))))
            ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.')
            ->and(fn () => $copy->pixels(new PixelMemory($address, 2, 2, 8, FormatSpec::rgba8Straight(), new stdClass()), $other->texture(new TextureSpec(4, 4, TextureFormat::RGBA8, [TextureUse::SAMPLED]))))
            ->toThrow(GpuException::class, 'A texture, buffer, sampler, shader or pipeline made by another device was given to this one.');
    } finally {
        $copy->end();
        $commands->submit();
    }
});

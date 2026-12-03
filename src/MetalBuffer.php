<?php

namespace Jovian\Engines\Metal;

use MTLBuffer;
use Surface\Contracts\Gpu\Buffer;

/** A Metal buffer in the card's own memory. */
class MetalBuffer implements Buffer
{
    public function __construct(
        public readonly MetalDevice $device,
        public readonly MTLBuffer $buffer,
    ) {}

    public function length(): int
    {
        return $this->buffer->length();
    }

    public function release(): void {}
}

// The suite's shaders, in Metal's shading language, compiled from this text when each shader is made.
// Slots as the driver spells them: a texture and its sampler at the slot's index, a uniform block at the slot's
// buffer index, vertex buffer 0 at buffer index 14 and vertex buffer 1 at 15.

#include <metal_stdlib>
using namespace metal;

struct Placed {
    float2 position [[attribute(0)]];
    float2 offset [[attribute(1)]];
};

struct Covered {
    float4 position [[position]];
    float2 uv;
};

// A vertex at its position, moved by its instance's offset.
vertex float4 placed(Placed in [[stage_in]]) {
    return float4(in.position + in.offset, 0.0, 1.0);
}

// One triangle over the whole target, with the texture coordinate (0, 0) at the first texel of the first row.
vertex Covered covering(uint id [[vertex_id]]) {
    float2 corner = float2(id == 1 ? 3.0 : -1.0, id == 2 ? 3.0 : -1.0);
    Covered out;
    out.position = float4(corner, 0.0, 1.0);
    out.uv = float2(corner.x * 0.5 + 0.5, 0.5 - corner.y * 0.5);
    return out;
}

// The color in uniform block 0.
fragment float4 solid(constant float4 &color [[buffer(0)]]) {
    return color;
}

// The texture at slot 0, read with the sampler at slot 0.
fragment float4 sampled(Covered in [[stage_in]], texture2d<float> picture [[texture(0)]], sampler reader [[sampler(0)]]) {
    return picture.sample(reader, in.uv);
}

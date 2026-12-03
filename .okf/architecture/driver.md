---
type: Module
title: Driver
description: The 'metal' GPU driver on topside's GPU contracts - MetalDriver, MetalDevice and what it makes, the passes, the swap target over a CAMetalLayer, the slot spelling, the formats, the shaders of the suite, and what was measured.
resource: src/
tags: [metal, gpu, macos]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-03T04:30:47Z }
sources:
  - id: driver
    resource: src/MetalDriver.php
    title: MetalDriver
  - id: device
    resource: src/MetalDevice.php
    title: MetalDevice
  - id: pass
    resource: src/MetalRenderPass.php
    title: MetalRenderPass
  - id: copy
    resource: src/MetalCopyPass.php
    title: MetalCopyPass
  - id: target
    resource: src/MetalSwapTarget.php
    title: MetalSwapTarget
  - id: apple
    resource: https://developer.apple.com/metal/Metal-Feature-Set-Tables.pdf
    title: Apple's Metal feature set tables, pixel format capabilities
---

# The pieces

| Piece | What it is |
|---|---|
| `MetalDriver` | registered as `metal` with `Gpu::extend()` from `VenusianMetalServiceProvider`; checks ext-metal and its buffer copy and instanced indexed draw when it is made; one `MetalDevice` for the process; takes `CAMetalLayer`[^driver] |
| `MetalDevice` | `MTLCreateSystemDefaultDevice()` and one command queue; makes `MetalTexture`, `MetalBuffer`, `MetalSampler`, `MetalShader` and `MetalPipeline`; `commands()`; `read()`[^device] |
| `MetalCommands` | one `MTLCommandBuffer`; `submit()` commits it and waits for the card |
| `MetalRenderPass` | one render encoder[^pass] |
| `MetalCopyPass` | one blit encoder[^copy] |
| `MetalSwapTarget` | a `CAMetalLayer`[^target] |
| `MetalFormats` | each case of topside's GPU enums as Metal names it |

# The device

* **What it renders:** `RGBA8` as `RGBA8Unorm`, `BGRA8` as `BGRA8Unorm`, `DEPTH_STENCIL` as `Depth32Float_Stencil8`, renderable on every Mac GPU family by Apple's pixel format capabilities table; Metal has no call that answers it, so `renders()` answers true for the three.[^apple] Apple silicon has no 24-bit depth with stencil.
* **`samples()`** is the largest of 8, 4, 2 and 1 that `supportsTextureSampleCount()` takes: a device-wide answer, the same for every format.
* **`reads()`**: a copy keeps a texture's bytes, so a color texture is read in its own byte order, premultiplied or straight as the caller states, and a stencil texture is not read.
* **No compute:** ext-metal binds no compute pipeline.
* **Textures** are in the card's private memory, of type 2D or 2D multisample; `TARGET` is render-target usage and `SAMPLED` shader-read.
* **A shader** is the `msl` source, compiled by `newLibraryWithSourceOptionsError`, and its entry point's function. A refusal is `GpuException::shaderRefused()` with Metal's text.
* **A pipeline** is made in `pipeline()`, with its depth-stencil state: depth compared `ALWAYS` and never written, with the stencil's faces when it has a `StencilSpec` and no stencil descriptors when it has none, which is Metal's state of no test. A pipeline with a stencil states `Depth32Float_Stencil8` for depth and stencil. A refusal is `GpuException::pipelineRefused()` with Metal's text.
* **`read()`** copies the texture into a buffer in shared memory, rows of width × 4 bytes, top row first, and answers its `contents()` as a `PixelMemory` owned by that buffer. A multisampled texture is not read.

# Slots and orientation

Metal's own orientation is topside's: +Y of clip space is up, a target's first row is its top, and the texture coordinate (0, 0) is the first texel of the first row. The front face is counter-clockwise as seen on the target with its first row at the top (`MTLWinding::COUNTER_CLOCKWISE`); there is no culling.

| What a shader binds | Where it is in `msl` |
|---|---|
| texture slot n, with its sampler | `[[texture(n)]]` and `[[sampler(n)]]` |
| uniform-block slot n | `[[buffer(n)]]`, filled with `setVertexBytes` / `setFragmentBytes` from the string given |
| vertex buffer n | `[[buffer(14 + n)]]` |

This is SDL's GPU API's spelling for Metal's language, so one file serves both drivers.

# The passes

* **Another device's handles are refused** with `GpuException::anotherDevice()`: a pipeline's two shaders in `pipeline()`; the pass's textures in `render()`; the pipeline, buffers, textures and samplers a pass binds; the buffer or texture a copy writes.
* **A render pass** sets the color target, its load action, clear color and store; a resolve texture with store-and-resolve; and a stencil target as both the depth and the stencil attachment. `pipeline()` refuses a pipeline for a pass of another color format, sample count or stencil, by `GpuException::pipelineNotForPass()`. A scissor is cut to the target. `drawIndexed()` folds its first index into the index buffer's offset.
* **A copy pass**: `upload()` makes a shared buffer over the caller's bytes (`newBufferWithBytesLengthOptions`) and copies it into the buffer at the offset (`copyFromBufferSourceOffsetToBufferDestinationOffsetSize`); `pixels()` does the same into the texture at the place, at the memory's stride, reading to the last row's last pixel (stride × (height − 1) + width × 4 bytes) and handing Metal that length as the bytes per image. The batch keeps each shared buffer until it completes.

# The swap target

`Gpu::target($layer)` sets the driver's device, `BGRA8Unorm` and framebuffer-only off on the layer, and answers one `MetalSwapTarget` for each layer while it lives, kept by the layer's native handle, weakly. `present()` refuses a texture of another device or format, leaves the layer's drawable size to the layer's owner, answers false when `nextDrawable()` gives none, and otherwise copies what fits of the texture into the drawable's texture on the card, from the first row's first texel, presents the drawable and commits. No suite presents.

# Shaders

| File | Language | Belongs to | Compiled |
|---|---|---|---|
| `tests/Shaders/suite.metal` | Metal's shading language (`msl`) | the test suite | from its text, by Metal, when each shader is made |

Its functions: `placed` (a vertex at its position plus its instance's offset, vertex buffers 0 and 1), `covering` (one triangle over the target with texture coordinates), `solid` (the color in uniform block 0), `sampled` (texture slot 0 with its sampler).

# Measured

`read()` of a whole 1024 × 768 `RGBA8` texture: best 0.300 ms, median 0.334 ms of 20, zhp with pcov off.

[^driver]: src/MetalDriver.php
[^device]: src/MetalDevice.php
[^pass]: src/MetalRenderPass.php
[^copy]: src/MetalCopyPass.php
[^target]: src/MetalSwapTarget.php
[^apple]: Apple's Metal feature set tables, pixel format capabilities

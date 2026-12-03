<?php

namespace Jovian\Engines\Metal;

use MTLWinding;
use MTLIndexType;
use MTLLoadAction;
use MTLBlendFactor;
use MTLPixelFormat;
use MTLVertexFormat;
use MTLPrimitiveType;
use MTLBlendOperation;
use MTLCompareFunction;
use MTLStencilOperation;
use MTLSamplerAddressMode;
use MTLVertexStepFunction;
use MTLSamplerMinMagFilter;
use Surface\Contracts\Gpu\VertexRate;
use Surface\Contracts\Gpu\LoadAction;
use Surface\Contracts\Gpu\IndexFormat;
use Surface\Contracts\Gpu\BlendFactor;
use Surface\Contracts\Gpu\VertexFormat;
use Surface\Contracts\Gpu\TextureFormat;
use Surface\Contracts\Gpu\PrimitiveKind;
use Surface\Contracts\Gpu\SamplerFilter;
use Surface\Contracts\Gpu\BlendOperation;
use Surface\Contracts\Gpu\SamplerAddress;
use Surface\Contracts\Gpu\CompareFunction;
use Surface\Contracts\Gpu\StencilOperation;

/** Each case of topside's GPU enums as Metal names it. */
class MetalFormats
{
    public static function pixel(TextureFormat $format): MTLPixelFormat
    {
        return match ($format) {
            TextureFormat::RGBA8 => MTLPixelFormat::RGBA8_UNORM,
            TextureFormat::BGRA8 => MTLPixelFormat::BGRA8_UNORM,
            TextureFormat::DEPTH_STENCIL => MTLPixelFormat::DEPTH32_FLOAT_STENCIL8,
        };
    }

    /** The texture format of a Metal pixel format, or null for one topside has no case for. */
    public static function texture(MTLPixelFormat $format): ?TextureFormat
    {
        return match ($format) {
            MTLPixelFormat::RGBA8_UNORM => TextureFormat::RGBA8,
            MTLPixelFormat::BGRA8_UNORM => TextureFormat::BGRA8,
            MTLPixelFormat::DEPTH32_FLOAT_STENCIL8 => TextureFormat::DEPTH_STENCIL,
            default => null,
        };
    }

    public static function load(LoadAction $action): MTLLoadAction
    {
        return match ($action) {
            LoadAction::CLEAR => MTLLoadAction::CLEAR,
            LoadAction::LOAD => MTLLoadAction::LOAD,
        };
    }

    public static function blendFactor(BlendFactor $factor): MTLBlendFactor
    {
        return MTLBlendFactor::{$factor->name};
    }

    public static function blendOperation(BlendOperation $operation): MTLBlendOperation
    {
        return MTLBlendOperation::{$operation->name};
    }

    public static function compare(CompareFunction $function): MTLCompareFunction
    {
        return match ($function) {
            CompareFunction::NEVER => MTLCompareFunction::NEVER,
            CompareFunction::LESS => MTLCompareFunction::LESS,
            CompareFunction::EQUAL => MTLCompareFunction::EQUAL,
            CompareFunction::LESS_OR_EQUAL => MTLCompareFunction::LESS_EQUAL,
            CompareFunction::GREATER => MTLCompareFunction::GREATER,
            CompareFunction::NOT_EQUAL => MTLCompareFunction::NOT_EQUAL,
            CompareFunction::GREATER_OR_EQUAL => MTLCompareFunction::GREATER_EQUAL,
            CompareFunction::ALWAYS => MTLCompareFunction::ALWAYS,
        };
    }

    public static function stencil(StencilOperation $operation): MTLStencilOperation
    {
        return MTLStencilOperation::{$operation->name};
    }

    public static function primitive(PrimitiveKind $kind): MTLPrimitiveType
    {
        return match ($kind) {
            PrimitiveKind::TRIANGLE_LIST => MTLPrimitiveType::TRIANGLE,
            PrimitiveKind::TRIANGLE_STRIP => MTLPrimitiveType::TRIANGLE_STRIP,
        };
    }

    public static function vertex(VertexFormat $format): MTLVertexFormat
    {
        return match ($format) {
            VertexFormat::FLOAT => MTLVertexFormat::FLOAT,
            VertexFormat::FLOAT2 => MTLVertexFormat::FLOAT2,
            VertexFormat::FLOAT3 => MTLVertexFormat::FLOAT3,
            VertexFormat::FLOAT4 => MTLVertexFormat::FLOAT4,
            VertexFormat::UBYTE4_NORMALIZED => MTLVertexFormat::UCHAR4_NORMALIZED,
        };
    }

    public static function step(VertexRate $rate): MTLVertexStepFunction
    {
        return match ($rate) {
            VertexRate::VERTEX => MTLVertexStepFunction::PER_VERTEX,
            VertexRate::INSTANCE => MTLVertexStepFunction::PER_INSTANCE,
        };
    }

    public static function index(IndexFormat $format): MTLIndexType
    {
        return MTLIndexType::{$format->name};
    }

    /** Bytes in one index. */
    public static function indexSize(IndexFormat $format): int
    {
        return match ($format) {
            IndexFormat::UINT16 => 2,
            IndexFormat::UINT32 => 4,
        };
    }

    public static function filter(SamplerFilter $filter): MTLSamplerMinMagFilter
    {
        return MTLSamplerMinMagFilter::{$filter->name};
    }

    public static function address(SamplerAddress $address): MTLSamplerAddressMode
    {
        return match ($address) {
            SamplerAddress::CLAMP_TO_EDGE => MTLSamplerAddressMode::CLAMP_TO_EDGE,
            SamplerAddress::REPEAT => MTLSamplerAddressMode::REPEAT,
            SamplerAddress::MIRRORED_REPEAT => MTLSamplerAddressMode::MIRROR_REPEAT,
        };
    }

    /** The front face topside names: counter-clockwise as seen on the target with its first row at the top. */
    public static function front(): MTLWinding
    {
        return MTLWinding::COUNTER_CLOCKWISE;
    }
}

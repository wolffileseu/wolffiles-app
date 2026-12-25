<?php

namespace Tests\Unit\Services;

use App\Http\Controllers\TexProxyController;
use App\Services\ShaderResolver;
use PHPUnit\Framework\TestCase;

class ShaderParseTest extends TestCase
{
    private const SRC = <<<'SHADER'
textures/metal_misc/ametal_m03
{
	surfaceparm metalsteps
	implicitMap -
}

textures/metal_misc/ametal_m03_slick
{
	surfaceparm slick
	implicitMap textures/metal_misc/ametal_m03.tga
}

models/mapobjects/props_sd/snowrock_clip
{
	qer_editorimage models/mapobjects/props_sd/snowrock_clip.tga
	implicitMap models/mapobjects/rocks_sd/rock_snow_big.tga
	q3map_clipModel
}

textures/battery/fog_water
{
	qer_editorimage textures/common/fog_water.tga
	surfaceparm nodraw
	surfaceparm water
}

textures/sfx/fog_x
{
	qer_editorimage textures/sfx/fog.tga
	surfaceparm fog
	fogparms ( 0.5 0.5 0.5 ) 512
}

textures/x/glow
{
	qer_editorimage textures/x/editor.jpg
	surfaceparm nodraw
	{
		map textures/x/glow.jpg
	}
}
SHADER;

    public function test_implicit_map_nodraw_and_fog(): void
    {
        $s = ShaderResolver::parseShaderFile(self::SRC);

        $this->assertSame('textures/metal_misc/ametal_m03', $s['textures/metal_misc/ametal_m03']);
        $this->assertSame('textures/metal_misc/ametal_m03', $s['textures/metal_misc/ametal_m03_slick']);
        $this->assertSame('models/mapobjects/rocks_sd/rock_snow_big', $s['models/mapobjects/props_sd/snowrock_clip']);
        $this->assertSame(ShaderResolver::NODRAW, $s['textures/battery/fog_water']);
        $this->assertSame(ShaderResolver::NODRAW, $s['textures/sfx/fog_x']);
        $this->assertSame('textures/x/glow', $s['textures/x/glow'], 'eine Stage gewinnt vor nodraw');
        $this->assertTrue(TexProxyController::isToolTexture(ShaderResolver::NODRAW));
    }
}

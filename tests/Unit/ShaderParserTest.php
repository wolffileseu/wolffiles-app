<?php

namespace Tests\Unit;

use App\Services\ShaderResolver;
use PHPUnit\Framework\TestCase;

class ShaderParserTest extends TestCase
{
    public function test_parses_common_layouts(): void
    {
        $src = <<<'SH'
// comment
textures/Foo/Bar
{
    qer_editorimage textures/foo/bar_ed.tga
    {
        map $lightmap
    }
    {
        map textures/foo/bar_diffuse.tga
    }
}
textures/foo/inline {
    { map maps/somemap/lm_0003.tga }
    { clampMap textures/foo/inline_img.jpg }
}
textures/foo/anim
{
    {
        animMap 8 textures/foo/a1.tga textures/foo/a2.tga
    }
}
textures/foo/editoronly
{
    qer_editorimage textures/foo/ed.jpg
    surfaceparm nodraw
}
/* block
   comment */
textures/foo/bar
{
    { map textures/foo/second_definition.tga }
}
SH;
        $r = ShaderResolver::parseShaderFile($src);

        $this->assertSame('textures/foo/bar_diffuse', $r['textures/foo/bar']); // erste Definition gewinnt, klein
        $this->assertSame('textures/foo/inline_img', $r['textures/foo/inline']); // Lightmap übersprungen
        $this->assertSame('textures/foo/a1', $r['textures/foo/anim']);
        $this->assertSame(ShaderResolver::NODRAW, $r['textures/foo/editoronly']); // nodraw ohne Stage: im Spiel unsichtbar
        $this->assertCount(4, $r);
    }

    public function test_separator_lines_do_not_start_block_comments(): void
    {
        // "//*****" enthält "/*" – darf nicht den Rest der Datei verschlucken (le_lac.shader)
        $src = "a/one\n{\n implicitmap a/one_img.tga\n}\n//**********\n//***  x  ***\n//**********\nb/two\n{\n { map b/two_img.jpg }\n}\n/* echt */\nc/three\n{\n { map c/three.tga }\n}\n";
        $r = ShaderResolver::parseShaderFile($src);

        $this->assertSame('a/one_img', $r['a/one']);
        $this->assertSame('b/two_img', $r['b/two']);
        $this->assertSame('c/three', $r['c/three']);
    }

    public function test_skyparms_wins_over_editor_image(): void
    {
        $src = "textures/s/sky\n{\n qer_editorimage textures/s/galaxy.jpg\n skyparms env/galaga/galaga - -\n surfaceparm sky\n}\n";
        $this->assertSame('env/galaga/galaga_ft', ShaderResolver::parseShaderFile($src)['textures/s/sky']);
    }

    public function test_whiteimage_const_color_shader(): void
    {
        $src = "textures/moes/x\n{\nqer_editorimage textures/simpsonscolors/x.jpg\n{\nmap \$lightmap\nrgbGen identity\n}\n{\nmap \$whiteimage\nblendFunc GL_DST_COLOR GL_ZERO\nrgbGen const ( 0.16470588235294 0.30588235294118 0.50980392156863 )\n}\n}\n";
        $r = ShaderResolver::parseShaderFile($src)['textures/moes/x'];

        $this->assertSame('color:2a4e82', $r);
        $this->assertSame([42, 78, 130], ShaderResolver::colorOf($r));
        $this->assertNull(ShaderResolver::colorOf('textures/foo/bar'));
    }

    public function test_q3map_rgbgen_const_without_stages(): void
    {
        // Simpsons q3: nur Editorbild + q3map_rgbGen, keine Stage
        $src = "textures/simpsons_house2/bankblockup02\n{\nqer_editorimage\ttextures/simpsonscolors/bankblockup02.jpg\nq3map_remapShader\ttextures/simpsons/generic_white\nq3map_rgbGen\tconst\t(\t0.486274508\t0.423529412\t0.42745098\t)\n}\n";

        $this->assertSame('color:7c6c6d', ShaderResolver::parseShaderFile($src)['textures/simpsons_house2/bankblockup02']);
    }

    public function test_backslash_paths_are_normalised(): void
    {
        $src = "textures/mydiv/plastic1\n{\nqer_editorimage textures\\atex_metal\\metal_1(bright-50).tga\n}\n";

        $this->assertSame('textures/atex_metal/metal_1(bright-50)', ShaderResolver::parseShaderFile($src)['textures/mydiv/plastic1']);
    }

    public function test_solid_png_is_valid(): void
    {
        $png = \App\Http\Controllers\TexProxyController::solidPng(42, 78, 130);
        $info = getimagesizefromstring($png);

        $this->assertSame([4, 4], [$info[0], $info[1]]);
        if (function_exists('imagecreatefromstring')) {
            $img = imagecreatefromstring($png);
            $this->assertSame(0x2a4e82, imagecolorat($img, 1, 1) & 0xffffff);
        }
    }
}

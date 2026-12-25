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
}

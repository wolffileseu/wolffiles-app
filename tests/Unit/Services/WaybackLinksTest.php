<?php

namespace Tests\Unit\Services;

use App\Console\Commands\WaybackImportRaw;
use App\Services\Wayback\LinkFinder;
use App\Services\Wayback\SiteClassifier;
use App\Services\Wayback\Throttle;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\TestCase;

class WaybackLinksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::swap(new Repository(new ArrayStore()));
    }

    protected function tearDown(): void
    {
        Cache::clearResolvedInstances();
        parent::tearDown();
    }

    public function test_findet_banner_frames_und_weiterleitungen(): void
    {
        $html = '<a target=_blank href="http://www.rtcw-city.de/index.php"><img src="http://banner.wolfmap.de/b.gif"></a>'
            . "<frame src='http://rtcw-prison.planet-multiplayer.de/prison/'>"
            . '<meta http-equiv="refresh" content="0; URL=http://www.new-etmaps.de/">'
            . '<a href="/out.php?url=http%3A%2F%2Fwww.et-scene.de%2Fforum%2F&amp;id=3">ET-Scene</a>'
            . '<a href="http://forum.egnclan.de/x">eigene</a> <a href="news.php">intern</a> <a href="mailto:a@b.de">Mail</a>'
            . '<a href="http://www.youtube.com/watch">fremd</a>';
        $found = LinkFinder::external($html, 'http://www.egnclan.de/page03/index.php', 'egnclan.de');
        $this->assertEqualsCanonicalizing(['rtcw-city.de', 'banner.wolfmap.de', 'rtcw-prison.planet-multiplayer.de', 'new-etmaps.de', 'et-scene.de'], array_keys($found));
    }

    public function test_versteht_von_archive_org_umgeschriebene_links(): void
    {
        $html = '<a href="https://web.archive.org/web/20041030024137/http://www.wolftour.com/">WolfTour</a>';
        $this->assertSame(['wolftour.com'], array_keys(LinkFinder::external($html, 'http://a.de/', 'a.de')));
    }

    public function test_starke_und_schwache_spuren(): void
    {
        $this->assertTrue(LinkFinder::strong('wolftour.com', '/forum/viewtopic.php?t=3', 'Re: hi'));
        $this->assertTrue(LinkFinder::strong('irgendwas.de', '/links.php', null));
        $this->assertTrue(LinkFinder::strong('irgendwas.de', '/', null));
        $this->assertFalse(LinkFinder::strong('irgendwas.de', '/forum/viewtopic.php?t=3', 'Re: hi'));
    }

    public function test_strenges_thema(): void
    {
        $this->assertTrue(SiteClassifier::wolfenstein('<title>Return to Castle Wolfenstein France</title>'));
        $this->assertTrue(SiteClassifier::wolfenstein('<img alt="GtkRadiant Tutorials">'));
        $this->assertFalse(SiteClassifier::wolfenstein('<title>Game server hosting</title><p>maps, mods, clans and more games</p>'));
    }

    public function test_bremse_waechst_und_lockert_sich_langsam(): void
    {
        $this->assertSame(Throttle::MIN_GAP, Throttle::gap());
        $this->assertSame(600, Throttle::hit());
        $this->assertTrue(Throttle::paused());
        $gap = Throttle::gap();
        $this->assertGreaterThan(Throttle::MIN_GAP, $gap);
        Throttle::hit(); // dieselbe Sperre, von einem zweiten Programm gemeldet
        $this->assertSame($gap, Throttle::gap());
        Cache::forget('wayback:throttled-until');
        $this->assertSame(1200, Throttle::hit());
        $gap = Throttle::gap();
        Throttle::ok(Throttle::RELAX_AFTER - 1);
        $this->assertSame($gap, Throttle::gap());
        Throttle::ok();
        $this->assertLessThan($gap, Throttle::gap());
        for ($i = 0; $i < 20; $i++) {
            Cache::forget('wayback:throttled-until');
            $pause = Throttle::hit();
        }
        $this->assertSame(7200, $pause);
        $this->assertSame(Throttle::MAX_GAP, Throttle::gap());
    }

    public function test_pruefsumme_wie_archive_org(): void
    {
        $this->assertSame('3I42H3S6NNFQ2MSVX7XZKYAYSCX5QBYJ', WaybackImportRaw::digest('')); // bekannter Wert für leeren Inhalt
    }
}

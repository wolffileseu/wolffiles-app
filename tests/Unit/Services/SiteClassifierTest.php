<?php

namespace Tests\Unit\Services;

use App\Services\Wayback\SiteClassifier;
use PHPUnit\Framework\TestCase;

class SiteClassifierTest extends TestCase
{
    private function page(string $title, string $body): string
    {
        return "<html><head><title>{$title}</title></head><body>{$body}</body></html>";
    }

    private string $real = 'Welcome to our clan! We play Wolfenstein: Enemy Territory every evening on our server. '
        . 'Check out the news, the forums and the downloads section with our custom maps and the latest mod releases.';

    public function test_real_community_page_is_good(): void
    {
        $this->assertSame('good', SiteClassifier::classify($this->page('ETnam # Enemy Territory Vietnam MOD #', $this->real)));
        // "coming soon" in einer News-Meldung einer langen Seite ist kein Ende
        $this->assertSame('good', SiteClassifier::classify($this->page('Jaymod :: Home', $this->real . ' Version 2.2 coming soon! ' . str_repeat($this->real, 5))));
    }

    public function test_parking_and_sale_pages_are_bad(): void
    {
        foreach ([
            ['www.etfgame.com', 'Welcome to: etfgame.com This Web page is parked for FREE, courtesy of GoDaddy.com.'],
            ['truecombat.com', 'TrueCombat.com This domain is for sale. Please contact us for more information.'],
            ['Default Parallels Plesk Panel Page', 'Parallels Plesk Panel'],
            ['koomid.com - Registered at Namecheap.com', 'This domain is registered at Namecheap'],
            ['tibetclan.com Coming soon...', 'Congratulations on your new site'],
            ['Hier entsteht eine neue Homepage', 'Hier entsteht eine neue Homepage'],
            ['STRATO', 'STRATO'],
        ] as [$t, $b]) {
            $this->assertSame('bad', SiteClassifier::classify($this->page($t, $b)), $t);
        }
    }

    public function test_spam_takeovers_are_bad(): void
    {
        $this->assertSame('bad', SiteClassifier::classify($this->page('SLOT88: Situs Judi Slot Online Terbaru', str_repeat('Daftar slot online gacor ', 20))));
        $this->assertSame('bad', SiteClassifier::classify($this->page('在线av观看大香蕉伊人-首页', str_repeat('網站地圖 聯系我們 紐威首頁 關于我們 ', 20))));
        $this->assertSame('bad', SiteClassifier::classify($this->page('Cash Advance', 'Debt Consolidation and cash advance loans ' . str_repeat('info ', 40))));
    }

    public function test_empty_or_redirect_is_neutral(): void
    {
        $this->assertSame('neutral', SiteClassifier::classify('<html><head><title>Redirecting...</title></head><body></body></html>'));
        $this->assertSame('neutral', SiteClassifier::classify(''));
    }

    public function test_frameset_with_title_is_good(): void
    {
        $this->assertSame('good', SiteClassifier::classify('<html><head><title>[UJE]clan Wolfenstein ET site</title></head><frameset><frame src="menu.html"></frameset></html>'));
    }

    public function test_latin1_is_handled(): void
    {
        $this->assertSame('good', SiteClassifier::classify(mb_convert_encoding($this->page('Clan Übersicht', $this->real . ' Grüße'), 'Windows-1252', 'UTF-8')));
    }

    public function test_guess_category(): void
    {
        $this->assertSame('clan', SiteClassifier::guessCategory('ujeclan.com', '[UJE]clan Wolfenstein ET site'));
        $this->assertSame('mapping', SiteClassifier::guessCategory('drakir.tk', "Drakirs Map Lair"));
        $this->assertSame('mod', SiteClassifier::guessCategory('etpro.anime.net', 'ET Pro - The Enemy Territory Competition Mod'));
        $this->assertSame('server', SiteClassifier::guessCategory('et.d1p.de', 'Wolfenstein: Enemy Territory Statistics'));
        $this->assertSame('community', SiteClassifier::guessCategory('planetwolfenstein.com', 'Planet Wolfenstein - News'));
    }

    public function test_relevance_and_archive_errors(): void
    {
        $this->assertTrue(SiteClassifier::relevant($this->page('Clan', $this->real), 'ujeclan.com'));
        // Russischer Blog auf übernommener Domain: der Domainname allein zählt nicht
        $this->assertFalse(SiteClassifier::relevant($this->page('Интересненько! :)', 'wolfensteinx.com Обо всем с пользой Новая статья'), 'wolfensteinx.com'));
        $this->assertTrue(SiteClassifier::isArchiveError('<html><head><title>Internet Archive: Temporarily Offline</title></head></html>'));
        $this->assertSame('bad', SiteClassifier::classify($this->page('PHP version not supported', 'PHP version not supported')));
    }
}

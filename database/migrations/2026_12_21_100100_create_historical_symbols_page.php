<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CMS-Seite /page/historische-symbole: wie Wolffiles mit zeitgeschichtlichen Symbolen in archivierten Inhalten umgeht.
 * Danach im Admin unter Seiten frei bearbeitbar; wird nur angelegt, wenn es sie noch nicht gibt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('pages')->where('slug', 'historische-symbole')->exists()) return;

        $c = [
            'de' => ['Umgang mit zeitgeschichtlichen Symbolen', <<<'H'
<p>Wolffiles.eu bewahrt seit 2001 Karten, Mods und andere Inhalte für die Wolfenstein-Spiele auf – vor allem für <em>Return to Castle Wolfenstein</em> und <em>Wolfenstein: Enemy Territory</em>. Diese Spiele spielen im Zweiten Weltkrieg.</p>
<p>Einige ältere Inhalte enthalten deshalb Symbole aus der Zeit des Nationalsozialismus, zum Beispiel auf Fahnen oder Plakaten in einer Karte. Teilweise stammen sie aus dem Originalspiel selbst: Die internationale Fassung von <em>Return to Castle Wolfenstein</em> enthielt solche Symbole.</p>
<h2>Warum wir diese Inhalte nicht verändern</h2>
<p>Wolffiles versteht sich als Archiv der Spielgeschichte. Archivierte Inhalte bleiben im Originalzustand, so wie sie von der Community erstellt wurden. Die Symbole dienen ausschließlich der historischen Darstellung des Spielsettings.</p>
<h2>Unsere Haltung</h2>
<p>Wir distanzieren uns ausdrücklich von der Ideologie des Nationalsozialismus und jeder Form von Extremismus, Rassismus und Menschenfeindlichkeit.</p>
<ul>
<li>Betroffene Inhalte sind auf ihrer Seite mit einem Hinweis gekennzeichnet.</li>
<li>Wir zeigen solche Symbole nicht in Vorschaubildern, auf der Startseite oder in sozialen Medien.</li>
<li>Inhalte, bei denen ein Symbol nicht dem Spielsetting dient, sondern der Verherrlichung oder Propaganda, entfernen wir.</li>
</ul>
<h2>Etwas melden</h2>
<p>Wenn dir ein Inhalt auffällt, der nicht in diesen Rahmen passt, nutze bitte die Melden-Funktion auf der jeweiligen Seite oder kontaktiere uns über das Impressum. Wir prüfen jeden Hinweis.</p>
H],
            'en' => ['How we handle historical symbols', <<<'H'
<p>Since 2001, Wolffiles.eu has preserved maps, mods and other content for the Wolfenstein games – above all <em>Return to Castle Wolfenstein</em> and <em>Wolfenstein: Enemy Territory</em>. These games are set in the Second World War.</p>
<p>Some older content therefore contains symbols from the Nazi era, for example on flags or posters inside a map. Some of them come from the original game itself: the international release of <em>Return to Castle Wolfenstein</em> contained such symbols.</p>
<h2>Why we do not alter this content</h2>
<p>Wolffiles sees itself as an archive of gaming history. Archived content stays in its original state, as it was created by the community. The symbols serve solely to depict the historical setting of the game.</p>
<h2>Our position</h2>
<p>We expressly distance ourselves from Nazi ideology and from every form of extremism, racism and hatred.</p>
<ul>
<li>Affected content is marked with a notice on its page.</li>
<li>We do not show such symbols in preview images, on the home page or on social media.</li>
<li>Content in which a symbol does not serve the game setting but glorification or propaganda is removed.</li>
</ul>
<h2>Report something</h2>
<p>If you notice content that does not fit this framework, please use the report function on its page or contact us via the imprint. We review every report.</p>
H],
            'fr' => ['Notre approche des symboles historiques', <<<'H'
<p>Depuis 2001, Wolffiles.eu conserve des cartes, mods et autres contenus pour les jeux Wolfenstein – surtout <em>Return to Castle Wolfenstein</em> et <em>Wolfenstein: Enemy Territory</em>. Ces jeux se déroulent pendant la Seconde Guerre mondiale.</p>
<p>Certains contenus anciens contiennent donc des symboles de l'époque nazie, par exemple sur des drapeaux ou des affiches dans une carte. Certains proviennent du jeu original lui-même : la version internationale de <em>Return to Castle Wolfenstein</em> contenait de tels symboles.</p>
<h2>Pourquoi nous ne modifions pas ces contenus</h2>
<p>Wolffiles se considère comme une archive de l'histoire du jeu vidéo. Les contenus archivés restent dans leur état d'origine, tels que la communauté les a créés. Les symboles servent uniquement à représenter le cadre historique du jeu.</p>
<h2>Notre position</h2>
<p>Nous nous distançons expressément de l'idéologie nazie et de toute forme d'extrémisme, de racisme et de haine.</p>
<ul>
<li>Les contenus concernés sont signalés par un avertissement sur leur page.</li>
<li>Nous ne montrons pas ces symboles dans les aperçus, sur la page d'accueil ni sur les réseaux sociaux.</li>
<li>Les contenus dans lesquels un symbole ne sert pas le cadre du jeu mais la glorification ou la propagande sont supprimés.</li>
</ul>
<h2>Signaler un contenu</h2>
<p>Si vous remarquez un contenu qui ne correspond pas à ce cadre, utilisez la fonction de signalement de la page ou contactez-nous via les mentions légales. Nous examinons chaque signalement.</p>
H],
            'nl' => ['Hoe we omgaan met historische symbolen', <<<'H'
<p>Sinds 2001 bewaart Wolffiles.eu maps, mods en andere content voor de Wolfenstein-games – vooral <em>Return to Castle Wolfenstein</em> en <em>Wolfenstein: Enemy Territory</em>. Deze games spelen zich af in de Tweede Wereldoorlog.</p>
<p>Sommige oudere content bevat daarom symbolen uit de nazitijd, bijvoorbeeld op vlaggen of posters in een map. Een deel ervan komt uit de originele game zelf: de internationale versie van <em>Return to Castle Wolfenstein</em> bevatte zulke symbolen.</p>
<h2>Waarom we deze content niet aanpassen</h2>
<p>Wolffiles ziet zichzelf als archief van de gamegeschiedenis. Gearchiveerde content blijft in de oorspronkelijke staat, zoals de community hem heeft gemaakt. De symbolen dienen uitsluitend om de historische setting van de game weer te geven.</p>
<h2>Ons standpunt</h2>
<p>Wij nemen uitdrukkelijk afstand van de nazi-ideologie en van elke vorm van extremisme, racisme en haat.</p>
<ul>
<li>Betrokken content is op de eigen pagina gemarkeerd met een melding.</li>
<li>We tonen zulke symbolen niet in voorbeeldafbeeldingen, op de homepage of op sociale media.</li>
<li>Content waarin een symbool niet de spelsetting dient maar verheerlijking of propaganda, verwijderen we.</li>
</ul>
<h2>Iets melden</h2>
<p>Zie je content die niet in dit kader past, gebruik dan de meldfunctie op de betreffende pagina of neem contact met ons op via het impressum. We bekijken elke melding.</p>
H],
            'pl' => ['Jak postępujemy z symbolami historycznymi', <<<'H'
<p>Od 2001 roku Wolffiles.eu przechowuje mapy, mody i inne treści do gier z serii Wolfenstein – przede wszystkim <em>Return to Castle Wolfenstein</em> i <em>Wolfenstein: Enemy Territory</em>. Akcja tych gier toczy się podczas II wojny światowej.</p>
<p>Dlatego niektóre starsze treści zawierają symbole z czasów nazizmu, na przykład na flagach lub plakatach w mapie. Część z nich pochodzi z samej oryginalnej gry: międzynarodowa wersja <em>Return to Castle Wolfenstein</em> zawierała takie symbole.</p>
<h2>Dlaczego nie zmieniamy tych treści</h2>
<p>Wolffiles jest archiwum historii gier. Zarchiwizowane treści pozostają w stanie oryginalnym, takim, w jakim stworzyła je społeczność. Symbole służą wyłącznie przedstawieniu historycznego tła gry.</p>
<h2>Nasze stanowisko</h2>
<p>Wyraźnie odcinamy się od ideologii nazistowskiej oraz od wszelkich form ekstremizmu, rasizmu i nienawiści.</p>
<ul>
<li>Takie treści są oznaczone informacją na swojej stronie.</li>
<li>Nie pokazujemy takich symboli na obrazach podglądu, na stronie głównej ani w mediach społecznościowych.</li>
<li>Usuwamy treści, w których symbol nie służy realiom gry, lecz gloryfikacji lub propagandzie.</li>
</ul>
<h2>Zgłoś coś</h2>
<p>Jeśli zauważysz treść, która nie mieści się w tych ramach, użyj funkcji zgłaszania na jej stronie lub skontaktuj się z nami przez stopkę redakcyjną. Sprawdzamy każde zgłoszenie.</p>
H],
            'tr' => ['Tarihî sembollerle nasıl ilgileniyoruz', <<<'H'
<p>Wolffiles.eu, 2001'den beri Wolfenstein oyunları için haritaları, modları ve diğer içerikleri saklamaktadır – özellikle <em>Return to Castle Wolfenstein</em> ve <em>Wolfenstein: Enemy Territory</em>. Bu oyunlar İkinci Dünya Savaşı'nda geçer.</p>
<p>Bu nedenle bazı eski içerikler, örneğin bir haritadaki bayrak veya afişlerde, Nazi dönemine ait semboller içerir. Bunların bir kısmı orijinal oyunun kendisinden gelir: <em>Return to Castle Wolfenstein</em>'ın uluslararası sürümü bu tür semboller içeriyordu.</p>
<h2>Bu içerikleri neden değiştirmiyoruz</h2>
<p>Wolffiles kendini bir oyun tarihi arşivi olarak görür. Arşivlenen içerikler, topluluk tarafından oluşturuldukları orijinal hâlleriyle kalır. Semboller yalnızca oyunun tarihî ortamını yansıtmaya hizmet eder.</p>
<h2>Tutumumuz</h2>
<p>Nazi ideolojisinden ve her türlü aşırıcılık, ırkçılık ve nefretten açıkça uzak duruyoruz.</p>
<ul>
<li>İlgili içerikler kendi sayfalarında bir notla işaretlenir.</li>
<li>Bu tür sembolleri önizleme görsellerinde, ana sayfada veya sosyal medyada göstermeyiz.</li>
<li>Bir sembolün oyun ortamına değil, yüceltme veya propagandaya hizmet ettiği içerikleri kaldırırız.</li>
</ul>
<h2>Bildirim yap</h2>
<p>Bu çerçeveye uymayan bir içerik fark edersen, lütfen ilgili sayfadaki bildirme işlevini kullan veya künye üzerinden bizimle iletişime geç. Her bildirimi inceliyoruz.</p>
H],
            'cs' => ['Jak zacházíme s historickými symboly', <<<'H'
<p>Wolffiles.eu od roku 2001 uchovává mapy, mody a další obsah pro hry Wolfenstein – především <em>Return to Castle Wolfenstein</em> a <em>Wolfenstein: Enemy Territory</em>. Tyto hry se odehrávají za druhé světové války.</p>
<p>Některý starší obsah proto obsahuje symboly z doby nacismu, například na vlajkách nebo plakátech v mapě. Část z nich pochází přímo z původní hry: mezinárodní verze <em>Return to Castle Wolfenstein</em> takové symboly obsahovala.</p>
<h2>Proč tento obsah neměníme</h2>
<p>Wolffiles chápe sebe jako archiv herní historie. Archivovaný obsah zůstává v původním stavu, tak jak ho vytvořila komunita. Symboly slouží výhradně k zobrazení historického prostředí hry.</p>
<h2>Náš postoj</h2>
<p>Výslovně se distancujeme od nacistické ideologie a od jakékoli formy extremismu, rasismu a nenávisti.</p>
<ul>
<li>Dotčený obsah je na své stránce označen upozorněním.</li>
<li>Takové symboly nezobrazujeme v náhledových obrázcích, na úvodní stránce ani na sociálních sítích.</li>
<li>Obsah, v němž symbol neslouží hernímu prostředí, ale oslavě nebo propagandě, odstraňujeme.</li>
</ul>
<h2>Nahlásit obsah</h2>
<p>Pokud narazíš na obsah, který do tohoto rámce nezapadá, použij prosím funkci nahlášení na jeho stránce nebo nás kontaktuj přes tiráž. Každé nahlášení prověříme.</p>
H],
            'fi' => ['Miten käsittelemme historiallisia symboleja', <<<'H'
<p>Wolffiles.eu on vuodesta 2001 säilyttänyt karttoja, modeja ja muuta sisältöä Wolfenstein-peleihin – ennen kaikkea <em>Return to Castle Wolfensteiniin</em> ja <em>Wolfenstein: Enemy Territoryyn</em>. Pelit sijoittuvat toiseen maailmansotaan.</p>
<p>Siksi osa vanhemmasta sisällöstä sisältää natsiajan symboleja, esimerkiksi kartan lipuissa tai julisteissa. Osa niistä on peräisin itse alkuperäisestä pelistä: <em>Return to Castle Wolfensteinin</em> kansainvälinen versio sisälsi tällaisia symboleja.</p>
<h2>Miksi emme muuta tätä sisältöä</h2>
<p>Wolffiles on pelihistorian arkisto. Arkistoitu sisältö säilyy alkuperäisessä muodossaan, sellaisena kuin yhteisö sen loi. Symbolit palvelevat ainoastaan pelin historiallisen ympäristön kuvaamista.</p>
<h2>Kantamme</h2>
<p>Sanoudumme nimenomaisesti irti natsi-ideologiasta sekä kaikesta ääriajattelusta, rasismista ja vihasta.</p>
<ul>
<li>Asianomainen sisältö on merkitty ilmoituksella omalla sivullaan.</li>
<li>Emme näytä tällaisia symboleja esikatselukuvissa, etusivulla tai sosiaalisessa mediassa.</li>
<li>Poistamme sisällön, jossa symboli ei palvele pelin ympäristöä vaan ihannointia tai propagandaa.</li>
</ul>
<h2>Ilmoita sisällöstä</h2>
<p>Jos huomaat sisältöä, joka ei sovi näihin raameihin, käytä sivun ilmoitustoimintoa tai ota meihin yhteyttä tietosuoja- ja yhteystietojen kautta. Tarkistamme jokaisen ilmoituksen.</p>
H],
        ];

        $userId = DB::table('users')->orderBy('id')->value('id');
        if (! $userId) return;

        DB::table('pages')->insert([
            'user_id' => $userId,
            'type' => 'info',
            'content_type' => 'richtext',
            'title' => $c['de'][0],
            'slug' => 'historische-symbole',
            'content' => $c['de'][1],
            'title_translations' => json_encode(array_map(fn ($x) => $x[0], $c), JSON_UNESCAPED_UNICODE),
            'content_translations' => json_encode(array_map(fn ($x) => $x[1], $c), JSON_UNESCAPED_UNICODE),
            'is_published' => false, // Text erst prüfen, dann im Admin veröffentlichen
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('pages')->where('slug', 'historische-symbole')->delete();
    }
};

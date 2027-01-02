# Changelog – Wolffiles CMS

Versionsschema:
- **Bugfix oder kleines Feature:** +0.0.1 (1.1.0 → 1.1.1)
- **Framework-/Paket-Update:** +0.1.0 (1.1.x → 1.2.0)
- **Großes Upgrade / große Änderung:** +1.0.0 (1.x → 2.0.0)

Ein veröffentlichtes GitHub-Release `vX.Y.Z` wird automatisch deployt (siehe `DEPLOY.md`).

## 2.1.108 – 2027-01-02

### Behoben
- 3D-Ansicht: Maps werden jetzt auch gefunden, wenn das Archiv eine 7z-Datei ist, mehrere pk3 enthält, Klammern im Namen hat, unter Windows gepackt wurde oder die Map lose darin liegt.

## 2.1.107 – 2027-01-02

### Geändert
- Löscht jemand das eigene Konto, bleiben Uploads, Kommentare, Beiträge, private Nachrichten und öffentliche Listen stehen und zeigen „User Deleted“. Uploads gehen nicht mehr an das Hauptkonto.
- Sperrt oder löscht ein Admin ein Konto, bleiben die Inhalte ebenfalls stehen und zeigen „User Blocked“. Profil, Avatar und Nachrichtenknopf sind dann weg, in der Verwaltung steht weiter der echte Name.

### Behoben
- Gesperrte Konten werden sofort abgemeldet, auch in der API. Bisher half die Sperre erst beim nächsten Login.

## 2.1.106 – 2027-01-02

### Behoben
- Konto löschen geht wieder auf beiden Seiten und hält, was dort steht: Name, E-Mail, Avatar, Profil, Favoriten, Listen und private Nachrichten werden gelöscht. Uploads und Artikel gehen an das Hauptkonto, Beiträge und Kommentare zeigen „Gelöschter Nutzer“.
- Der Export der eigenen Daten enthält jetzt auch die selbst geschriebenen privaten Nachrichten.

## 2.1.105 – 2027-01-02

### Neu
- Eigene Listen mit Dateien, zum Beispiel Maps für deinen Server. Der Stern und deine Favoriten bleiben, wie sie sind.
- Eine Liste ist zuerst privat. Du kannst sie mit einem Link teilen oder auf deinem Profil zeigen.
- Dateien ordnen, verschieben und mit einer Notiz versehen. „Rückgängig“ holt eine entfernte Datei zurück.
- Öffentliche Listen von anderen in die eigenen kopieren oder melden. Moderatoren können sie ausblenden.
- Die Map-Namen einer Liste für den Server kopieren oder im Kampagnen-Ersteller öffnen.

### Behoben
- Lange Namen ohne Leerzeichen machen die Dateiseite auf dem Handy nicht mehr zu breit.
- Der Export der eigenen Daten fragte nach einer Spalte, die es nicht gibt.

## 2.1.104 – 2027-01-02

### Behoben
- Etwa jeder hundertste Seitenaufruf hing bis zu 25 Sekunden, weil dabei alte Sitzungen aufgeräumt wurden. Das passiert jetzt nachts im Hintergrund, und Suchroboter legen keine Sitzungen mehr an.

## 2.1.103 – 2027-01-02

### Neu
- Jede Seite hat einen eigenen Titel und eine eigene Beschreibung, in allen Sprachen der Website.
- Dateien ohne Beschreibung bekommen eine kurze Zusammenfassung aus dem, was wirklich bekannt ist.
- Dateiseiten zeigen verwandte Dateien und den passenden Wiki-Artikel, Wiki-Artikel die passenden Dateien.

### Verbessert
- Suchmaschinen finden auch die anderen Sprachen, nicht nur Englisch.
- Die Sitemap ist in Teile geteilt, enthält Bilder, Videos, Forum, Demos und bespielte Server, nennt echte Änderungsdaten und wird stündlich im Hintergrund gebaut.
- Google, Bing und DuckDuckGo lesen ohne Wartezeit. Sortierungen, Tag-Filter, Suche und Einbettungen sind für sie gesperrt, damit sie die Dateien und das Wiki finden.
- Bewertungen von Maps sind so angegeben, dass Google sie als Sterne anzeigen kann.
- www.wolffiles.eu und /index.php führen zur Hauptadresse. Jeder Wiki-Artikel und jeder Clan hat nur noch eine.

### Behoben
- Die Adresse einer Datei, Demo, News, Seite oder eines Lua-Skripts bleibt gleich, auch nach einer Bewertung oder Umbenennung.
- Ein Dateititel konnte aus dem Datenblock für Suchmaschinen ausbrechen.
- Leere Listen, Filter, ausgeblendete Kategorien und noch nicht erschienene News kommen nicht mehr in Suchmaschinen.

## 2.1.102 – 2027-01-02

### Neu
- Hide & Seek ist ein eigener Map-Typ, wie Trickjump und Sniper. Neue Maps mit „hns“ oder „Hide & Seek“ im Namen werden automatisch erkannt.

## 2.1.101 – 2027-01-02

### Behoben
- YouTube-Videos: Sind in der Beschreibung die Map und ihre Bot-Dateien verlinkt, kommt das Video jetzt zur Map. Neue Videos sucht die Website alle 10 Minuten statt jede Stunde.

## 2.1.100 – 2027-01-02

### Behoben
- Wiki: „bearbeiten“ steht wieder hinter der Überschrift.
- Wiki: Breite Tabellen zeigen auf dem Handy, dass es rechts weitergeht.

## 2.1.99 – 2027-01-02

### Verbessert
- Prüfung von Bildern mit historischen Symbolen: reagiert sofort, speichert im Hintergrund, fasst fast gleiche Bilder zu Stapeln zusammen und entscheidet ganze Seiten auf einmal. Mit Tastatur, großer Ansicht und Rückgängig.

## 2.1.98 – 2027-01-02

### Neu
- Wiki in mehreren Sprachen: Artikel, Listen, Suche und Kategorien erscheinen in der Sprache des Besuchers. Englisch ist die Hauptsprache, Deutsch steht gleichwertig daneben.
- Änderungen an veröffentlichten Artikeln warten auf die Freigabe, der bisherige Text bleibt so lange online.
- Übersicht aller Kategorien, eigene Seite für fehlende Artikel, Weiterleitung nach dem Umbenennen, alle Sprachen in der Sitemap.
- `wiki:import` legt Artikel und Bilder aus Dateien an, mit Probelauf und Rücknahme.

### Verbessert
- Bilder stehen am PC neben dem Text.

### Behoben
- Eingaben im Wiki werden strenger geprüft; Entwürfe sieht nur noch, wer sie sehen darf.
- Links auf neue Seiten sind nicht mehr rot, sobald es die Seite gibt.

## 2.1.97 – 2027-01-02

### Neu
- Handbuch für Moderatoren im Admin-Bereich: 11 Kapitel auf Deutsch, Englisch und Französisch, mit echten Bildern, Pfeilen, Suche und Druckansicht. Moderatoren können es selbst bearbeiten, jede Änderung lässt sich zurückholen.
- „Upload prüfen“: Virenprüfung, gleiche Namen, Inhalt, Readme und Bilder einer wartenden Datei auf einen Blick, mit Download zum Ansehen.
- Fertige Ablehnungsgründe in der Sprache der Person, die hochgeladen hat.

### Verbessert
- Datei-Liste: Freigeben und Ablehnen stehen jetzt am Anfang der Zeile.
- „Meine Uploads“ zeigt den Ablehnungsgrund als Text.

### Behoben
- Dateien mit Virenfund lassen sich nirgends mehr freigeben.
- Die Kästen auf der Startseite des Admin-Bereichs öffnen die richtige Auswahl.

## 2.1.96 – 2027-01-02

### Behoben
- Mehrere Verwaltungsbereiche prüfen Rechte jetzt strenger.

## 2.1.95 – 2027-01-02

### Verbessert
- 3D-Ansicht: Maps sehen jetzt fast aus wie im Spiel, mit richtigem Licht, Himmel, Nebel, Bewuchs, Lampen, Kisten und anderen Modellen.
- 3D-Ansicht: Laufen ohne Noclip fühlt sich an wie im Spiel, mit gleichem Tempo, Springen, Ducken, Leitern, Schwimmen und Ausdauer.
- 3D-Ansicht: Blickwinkel und Augenhöhe wie in ET: Legacy; am PC reicht die Sicht so weit wie die Map.
- 3D-Ansicht: Die Bilder einer Map werden meist schneller geladen.

### Behoben
- 3D-Ansicht: Blickrichtung am Start stimmt; niemand bleibt mehr außerhalb der Map stecken.
- 3D-Ansicht: Sehr alte Geräte bekommen eine Meldung statt eines leeren Bildes.

### Neu
- `bsp:refresh-assets --light` liest nur Lichtkarten, Modelle und Shader neu ein.

## 2.1.94 – 2027-01-02

### Behoben
- Wiki auf dem Handy: Das Menü klappt jetzt über dem Artikel auf und liegt nicht mehr halb durchsichtig auf dem Text.

## 2.1.93 – 2027-01-02

### Neu
- Omni-Bot-Seite neu: Suche, Filter, der echte Zustand jeder Map, eine Liste der meistgesuchten Maps ohne Bots und Anleitungen für ET: Legacy, ET 2.60b und RtCW.
- Wegpunkte aus Uploads kommen erst nach Freigabe durch einen Admin auf die Seite und zu GitHub.

### Behoben
- Sicherheit: Verknüpfungen in 7z- und rar-Archiven können keine fremden Dateien mehr ausliefern.
- Die Bot-Schnittstelle antwortet viel schneller, und die Omni-Bot-Seite ist viermal kleiner.

## 2.1.92 – 2027-01-02

### Neu
- Kampagnen-Ersteller komplett neu: Maps suchen und ziehen, Texte mit Vorschau, fertiges Paket mit pk3, Server-Config und Liste der nötigen Dateien. Für ET gibt es Kampagne, Objective, Stopwatch und LMS, für RtCW Objective, Stopwatch und Checkpoint.
- Vorhandene Kampagnen lassen sich einlesen und per Link teilen.

### Behoben
- Der Server startete oft die eingebaute Kampagne statt der eigenen.
- Neue Uploads und Anhänge kommen im Zeitplan zuerst an die Virenprüfung.

## 2.1.91 – 2027-01-02

### Neu
- Dateien in privaten Nachrichten: per Knopf, Ziehen oder Einfügen, bis 10 Dateien, 60 MB je Datei und 95 MB je Nachricht. Erlaubt sind Bilder, Dokumente, Archive und Spieldateien.
- Die Dateien liegen nicht öffentlich: Laden können sie nur die Teilnehmer, der Empfänger erst nach der Virenprüfung.

### Behoben
- Nachrichten-Seiten stürzen nicht mehr ab, wenn das Konto des Absenders gelöscht ist.

## 2.1.90 – 2027-01-02

### Behoben
- Virenprüfung neuer Uploads: Sie brach oft mit „clamscan stopped without a message“ ab, weil die Arbeitsprozesse zu wenig Speicher haben. Neue Dateien prüft jetzt ein eigener Lauf jede Minute, mehrere auf einmal.
- Wird eine Datei während der Prüfung ersetzt, bekommt die neue Datei nicht mehr das Ergebnis der alten.

## 2.1.89 – 2027-01-02

### Neu
- Abzeichen komplett überarbeitet: 41 Medaillen in Bronze, Silber, Gold, Platin und Diamant, mit eigener Übersichtsseite, Fortschritt und nächsten Zielen.
- Die besten Abzeichen stehen im Profil und im Forum, in allen acht Sprachen.
- Admins können besondere Abzeichen von Hand vergeben.

### Behoben
- Bisher wurde fast nur „First Upload“ vergeben, weil die Vergabe nach Namen suchte, die es nicht gab.

### Hinweis
- Vor einer späteren Rückkehr zu 2.1.88 oder älter zuerst mit dem neuen Code `php artisan migrate:rollback --step=1` ausführen. Das passt nur, solange `rework_badges` die letzte Migration ist.

## 2.1.88 – 2027-01-02

### Behoben
- Wiki: Die Sprachauswahl in der Seitenleiste hatte keine Wirkung. Auch alte Links mit `?locale=en` funktionieren jetzt.

## 2.1.87 – 2027-01-02

### Geändert
- Discord-Nachrichten fürs Team kommen sofort statt erst nach 3 Minuten. Treffen mehr als 5 einer Art kurz hintereinander ein, wird der Rest zu einer Nachricht zusammengefasst.
- Startseite, Hall of Fame: Die Listen „Meiste Downloads“ und „Top bewertet“ zeigen 10 Dateien. Für „Top bewertet“ zählt schon die erste Bewertung; viele gute Bewertungen stehen vor einer einzelnen.

### Behoben
- Eine private Nachricht wurde gar nicht auf Discord gemeldet, wenn man sie in den ersten 3 Minuten schon auf der Website geöffnet hatte.

## 2.1.86 – 2027-01-02

### Neu
- Forum: Beim Bearbeiten eines Beitrags gibt es dieselbe BBCode-Leiste mit Vorschau wie beim Schreiben. Nach dem Speichern geht es zurück zum Beitrag.

### Behoben
- Forum: Die geteilte Ansicht zeigt auch, was über die Knöpfe eingefügt wird.
- Forum: Die Vorschau sichert Anführungszeichen ab. Fremder Text konnte sonst beim Zitieren Code in die Vorschau bringen.

## 2.1.85 – 2027-01-02

### Neu
- Forum: Neben jedem Beitrag stehen jetzt Profilbild, Rolle, Abzeichen, Themenstarter, Zahl der Beiträge und Dateien, Mitglied seit, Clan und ein grüner Punkt, wenn jemand online ist. Name und Bild führen zum Profil.
- Forum: Zitieren-Knopf, Nummer am Beitrag und Knopf für eine private Nachricht.

### Behoben
- Forum: Der Hauptaccount (super_admin) wird als Admin angezeigt und kann Themen moderieren.
- Forum: Beiträge gelöschter Nutzer führen nicht mehr zu einer Fehlerseite.
- Profil: Der grüne Online-Punkt wurde nie angezeigt.

## 2.1.84 – 2027-01-02

### Neu
- Discord-Nachrichten fürs Team: Der Bot meldet auf Wunsch auch private Nachrichten auf Wolffiles. Es kommt eine Meldung je Unterhaltung mit Absender und Zahl der ungelesenen, nie der Text. Wer schon gelesen oder stummgeschaltet hat, bekommt nichts.

## 2.1.83 – 2027-01-02

### Verbessert
- 3D-Ansicht der Maps für Handy und Tablet neu: Hoch- und Querformat, linker Daumen bewegt, rechter schaut, Knöpfe für hoch, runter und schneller, Menü und eine kurze Erklärung beim ersten Start.
- 3D-Ansicht: schärferes Bild auf feinen Bildschirmen, automatisch gröber auf langsamen Geräten; Vollbild-Knopf; alle Texte in 8 Sprachen.

### Behoben
- 3D-Ansicht: Im Laufmodus fällt man nicht mehr durch den Boden, und Wände stehen dort, wo man sie sieht.
- 3D-Ansicht: Schließen beendet sie wirklich. Bei Ladefehlern oder zu wenig Speicher kommt eine Meldung mit „Erneut versuchen“ statt eines endlosen Ladebalkens.
- 3D-Ansicht: Flächen sind beim Laden grau statt pink; Cmd-Kürzel am Mac lassen keine Taste mehr hängen; im schmalen Fenster bleibt der Schließen-Knopf sichtbar.
- Deploy: Der Build nutzt keinen gemeinsamen Zwischenspeicher in `/tmp` mehr; eine fremde Datei dort ließ ihn abbrechen.

## 2.1.82 – 2027-01-02

### Neu
- Private Discord-Nachrichten fürs Team: Admins und Moderatoren wählen im Profil, worüber der Bot ihnen schreibt (wartende Uploads, Kommentare, Forum, Demos, Lua, Tutorials und Wiki, Meldungen, Clans, Kontakt, Fehlerberichte, Support-Tickets, Virenfunde). Am Anfang ist alles aus.
- Kommen viele Ereignisse auf einmal, gibt es eine Zusammenfassung; Importe melden nichts (außer Virenfunden).
- Kann der Bot jemandem nicht schreiben, steht der Grund in den Einstellungen; mit „Testnachricht senden“ geht es wieder an.

### Geändert
- Profil-Einstellungen: neue Seitenleiste, die den gelesenen Abschnitt markiert, am Handy als Zeile zum Wischen.
- Alle Flaggen kommen vom eigenen Server statt von flagcdn.com.

### Behoben
- Flaggen in Auswahllisten und im Admin-Bereich werden auch unter Windows angezeigt (vorher nur „GB“).
- Spieler- und Server-Banner zeigen wieder die Flagge; die Bilder dafür fehlten.
- Ein neues Profilbild ersetzt das alte; vorher wurde nur das alte gelöscht.

## 2.1.81 – 2027-01-02

### Sicherheit
- Anmeldung mit Discord strenger geprüft: Die Antwort muss zum Besucher gehören, und nur bestätigte E-Mail-Adressen zählen.

### Behoben
- Ein Discord-Konto, das schon mit einem anderen Konto verbunden ist, ergab einen Serverfehler. Jetzt steht dort, was zu tun ist.

## 2.1.80 – 2027-01-02

### Neu
- API: `GET /api/v1/files` mit Filtern (Spielart, Video, Autor, Jahr, Spiel, Kategorie), 10 Sortierungen und Blättern; dieselben Filter in Suche, latest, top, trending und random.
- API-Seite in 8 Sprachen mit Beispielen für curl, JavaScript und PHP, „Ausprobieren“ und Filter. Dazu eine OpenAPI-3.1-Beschreibung unter `/api/v1/openapi.json`. Seite, Datei und Speicherzeiten kommen aus einer Quelle (`resources/docs/api.php`), Tests rufen jede beschriebene Adresse auf.

### Verbessert
- API-Antworten werden kurz gespeichert (ETag, Age, Cache-Control), Bestenlisten, Spielersuche, Matches und zufällige Datei sind schneller.
- Map-Seiten warten beim ersten Aufruf nicht mehr auf den Dateispeicher (bis zu 17 s): Die Shader-Liste kommt erst mit der 3D-Ansicht. Auch die Seiten vieler Spieler öffnen schneller.
- Eigene Limits je Bereich, mit 429 und Retry-After. Suchen: 120 je Minute.

### Sicherheit
- Große Uploads (Dateien, Demos, Clan-FastDL und API) lassen sich nur noch von dem Konto eintragen, das sie hochgeladen hat.
- Clan-FastDL: Ordner- und Dateinamen dürfen nicht mehr aus dem Ordner des Clans herausführen.
- Eine vergessene Test-Adresse für den Omni-Bot-Scan ist entfernt.

### Behoben
- `/api/v1/files/my` war nicht erreichbar, Fehler kamen teils als HTML, und `limit=-1` lieferte ganze Listen.
- Die Clan-Liste der API enthielt E-Mail-Adressen und Verwaltungsfelder; versteckte Profile und Bots standen in Spielerlisten, Ranglisten und Clans.
- Blättern in Bestenlisten ohne doppelte oder fehlende Spieler.
- Virenprüfung: Ein abgebrochener Lauf galt als erledigt und wurde nie wiederholt. Jetzt wird stündlich neu geprüft, und die Meldung nennt den Grund.
- Admin: Speichern machte aus „noch nicht geprüft“ einen Virusfund. Dazu neu: Knopf „Neu auf Viren prüfen“.

### Geändert
- `players_online` ist eine Zahl, ungültige Filterwerte geben 422, `limit` ist höchstens 500.

## 2.1.79 – 2027-01-02

### Verbessert
- Dateiseiten: „Meiste Spieler“ einer Map wird gespeichert statt bei jedem Aufruf aus allen Sitzungen gerechnet (vorher rund 1,6 s). Gleicher Wert, höchstens 5 Minuten alt. Direkt nach dem Update steht dort kurz „–“, bis der erste volle Lauf fertig ist.
- Einstellungen werden je Aufruf einmal aus dem Cache geholt statt mit 33 einzelnen Abfragen. Änderungen im Admin gelten sofort.
- Dateiliste, Suche, Kategorien, Startseite und Statistik brauchen deutlich weniger Datenbankzeit: passende Indizes, und sortiert werden nur noch Nummern statt ganzer Einträge. Beliebte Tags, die Bestenlisten und die Zahlen der Statistikseite sind rund 10 Minuten alt, nach ruhigen Zeiten bis zu 30. Gesperrte Dateien verschwinden weiterhin sofort.
- 30-Tage-Rangliste: nach einem Match höchstens alle 10 Minuten neu statt jede Minute, und nie mehr kurz leer.
- Bestenlisten der Server werden nur noch neu gerechnet, wenn dort gespielt wurde. Umbenannte Spieler erscheinen dort spätestens nach einem Tag.
- Admin „Analytics“: Länder in Sekunden statt rund 40 s. 7 Tage werden alle 30 Minuten, 30 Tage alle 2 Stunden neu gerechnet, der Stand steht auf der Seite.
- Wayback: Seiten werden für die Hintergrundläufe einmal gezählt statt dreimal je Minute.
- Updates: Blade-Dateien werden geprüft vorab übersetzt und die wichtigsten Seiten noch während der Wartung aufgerufen, damit nicht der erste Besucher wartet.

## 2.1.78 – 2027-01-02

### Neu
- Die öffentlichen Seiten sind jetzt durchgehend übersetzt (Englisch, Deutsch, Französisch, Niederländisch, Polnisch, Tschechisch, Finnisch, Türkisch): rund 1.300 Texte, die fest auf Deutsch oder Englisch im Code standen, dazu Meldungen nach dem Absenden, Formularfehler, Anmeldung und Passwort, Seitenwechsel, Datumsangaben und Ländernamen.
- E-Mails und Benachrichtigungen kommen in der Sprache, die der Empfänger im Profil eingestellt hat.
- `files:translate-objectives` ergänzt fehlende Sprachen der Spielziele aus Wörterlisten, mit Probelauf und Sicherung. Eine Sprache kommt nur dazu, wenn jede Zeile übersetzt ist; vorhandene bleiben unverändert.
- Hat nur eine andere Version derselben Map ein Video, erscheint es auch auf dieser Seite, mit Hinweis auf die Version. Der Filter „mit Video“ und das Zeichen auf der Karte zählen es mit.

### Verbessert
- Spielziele: „Primary Objective:“ und Ähnliches steht als kleines Schild vor der Zeile, in der Sprache der Seite.
- Klassen heißen in allen Sprachen Medic, Field Ops und Covert Ops, wie im Spiel.
- Neue Konten merken sich die Sprache der Seite, schon die Willkommensmail kommt darin.
- Hunderte fehlende oder noch englische Übersetzungen ergänzt, vor allem in Tschechisch, Türkisch, Französisch und Polnisch. Auf der englischen Seite standen noch deutsche Texte.

### Behoben
- Fehlerseiten für unbekannte Adressen und gelöschte Einträge waren immer auf Englisch.
- Bewerbungen bei einem Clan endeten mit einem Fehler und wurden nicht gespeichert.
- Text oder eine viel zu große Zahl statt einer Nummer in der Adresse ergab einen Serverfehler statt „nicht gefunden“ (Wiki-Vergleich, 3D-Ansicht, Tracker-API und weitere).
- Banner zum Einbetten und der Engine-Filter der Serverliste richten sich nach der Sprache des Besuchers, nicht nach der des vorigen.
- Spielziele mit kurzer Vorsilbe („Primary: …“) bekommen beim Übersetzen das Wort der Website; `files:translate-objectives` lässt Dateien in Ruhe, die während des Laufs bearbeitet wurden.

### Intern
- Ein Test schlägt fehl, wenn ein Text in einer Sprache fehlt, ein Platzhalter abweicht oder ein Schlüssel verwendet wird, den es nicht gibt. Weitere Tests prüfen ungefüllte Platzhalter und Adressen mit Nummern.

## 2.1.77 – 2027-01-02

### Neu
- Statistik-Seite: Größe der Datenbank und des Dateispeichers, aufgeteilt in Maps und Dateien, Vorschaubilder und Komplett-Archive. Gezählt wird einmal täglich im Hintergrund (`stats:storage`).

### Behoben
- Der Bericht über Server, die offline sind, lief doppelt im Zeitplan.

## 2.1.76 – 2027-01-02

### Neu
- Neue Maps füllen sich selbst: Beim Prüfen des Uploads kommen Spielziele (aus der `.objdata`), das ungefähre Erscheinungsdatum (Monat der neuesten BSP) und die Spielart aus der Datei. Nur leere Felder, und nur wenn es eindeutig ist (Spielart: CTF, Trickjump, reines Last Man Standing).
- Neue Versionen werden erkannt: Heißt ein Upload ohne Versionsangabe wie eine vorhandene Map derselben Kategorie, steht in der Dateiliste im Admin „Als neue Version von … übernehmen“. Im Upload-Formular kann der Hochlader es selbst ankreuzen. Zusammengefasst wird erst, wenn ein Admin zustimmt.
- Admin-Seite „Versionen prüfen“: schlägt vor, welche vorhandenen Dateien Versionen derselben Map sind. Mit einem Klick zusammenfassen oder „Nicht zusammengehörig“, das wird gemerkt.

### Verbessert
- API-Listen und -Suche, RSS, Telegram-Bot und die hervorgehobenen Dateien der Startseite zeigen je Map nur die neueste Version, wie die Dateilisten. Abfragen einer einzelnen Datei bleiben gleich.
- Die API-Listen brauchen nur noch eine Handvoll Datenbankabfragen statt zwei bis drei je Datei.

### Behoben
- Datei löschen: Ohne `MISTRAL_API_KEY` brach es mittendrin ab, die Datei war im Speicher schon weg, der Eintrag noch da. Jetzt verschwindet zuerst der Eintrag, ganz oder gar nicht, und erst danach die gespeicherte Datei. Gehört sie noch zu einem anderen Eintrag, bleibt sie.

## 2.1.75 – 2027-01-02

### Behoben
- Dateiliste, Suche und Kategorien waren mit zusammengefassten Versionen auf MariaDB 10.5 minutenlang blockiert. Die neueste Version wird jetzt direkt verglichen statt je Zeile neu sortiert.

## 2.1.74 – 2027-01-02

### Neu
- Versionen einer Map gehören jetzt zusammen: In den Listen und in der Suche steht nur noch eine Karte mit der neuesten Version („3 Versionen“), auf der Dateiseite stehen alle Versionen mit eigenem Download. Ältere Seiten verweisen auf die neueste. Jede Datei behält ihre Adresse, Kommentare, Bewertungen und Downloads.
- Die Suche nach einer älteren Version führt zur Karte der neuesten.
- Admin: Dateien auswählen und „Als Versionen zusammenfassen“, mit „Aus Versionen lösen“ wieder trennen. `files:group` macht das aus einer Liste, mit Probelauf und Sicherung.
- API: Die Dateiansicht nennt alle Versionen (`family_id`, `versions`).
- `youtube:sync` trägt die Map-Videos des YouTube-Kanals stündlich bei den passenden Maps ein: über den Link in der Videobeschreibung oder den genau gleichen Namen. Vorhandene Videos bleiben. Läuft nur mit `YOUTUBE_API_KEY` in der `.env`.

## 2.1.73 – 2027-01-02

### Neu
- Spielart bei Maps (Objective, TDM, CTF, Trickjump, Sniper …): auf der Karte, auf der Dateiseite und als Schnellfilter.
- YouTube-Video einer Map bei den Bildern. Es lädt erst nach dem Klick. Eintragen im Admin unter „File Info“.
- Spielziele mit den Flaggen aus dem Spiel.
- Eigene Seite während eines Updates statt „503 Service Unavailable“, in acht Sprachen; sie lädt von selbst neu.

### Verbessert
- Eine gemeinsame Suche für alle Dateilisten: Jedes Wort muss passen, egal ob in Titel, Mapname, Dateiname, Autor, Tags oder Beschreibung. Beste Treffer zuerst. Filter nach Erscheinungsjahr und „mit Video“, Sortierung nach Erscheinung.
- Hauptkategorien zeigen auch die Dateien ihrer Unterkategorien. Vorher waren sie leer.

### Behoben
- Komplett-Archiv: Scheitert ein Teil des Uploads, wird nur dieser Teil neu geladen. Misslungene Uploads blieben bisher unsichtbar im Speicher liegen, rund 190 GB je Versuch.

## 2.1.72 – 2027-01-02

### Neu
- Dateien zeigen das Erscheinungsdatum der Map oder Mod (geschätzte mit „ca.“) und die Spielziele von Achse und Alliierten. Beides steht auch in der API.
- `files:apply-details` ergänzt fehlende Autoren, Daten und Spielziele aus einer Liste. Vorhandene Angaben bleiben, alte Werte werden vorher gesichert.

### Behoben
- Ohne eingetragenen Autor stand auf der Dateiseite und im Telegram-Bot der Hochlader als Autor. Jetzt steht dort „Unbekannt“.

## 2.1.71 – 2027-01-01

### Sicherheit
- Virenscan: Seit dem 16.02.2026 galten neue Dateien als „sauber“, obwohl der Scanner ausgeschaltet war. Jetzt gilt nichts mehr als sauber, was nicht wirklich geprüft wurde. Die betroffenen Dateien stehen auf „noch nicht geprüft“ und werden nachgescannt.
- Ein Fehler des Scanners lehnt eine Datei nicht mehr als „Virus“ ab.

### Verbessert
- `wolffiles:virus-scan` prüft viele Dateien mit einem Start, Programme und Archive zuerst, und läuft stündlich für alles noch Ungeprüfte (`--budget`, `--part=1/3`).

## 2.1.70 – 2027-01-01

### Behoben
- API-Dateisuche: beste Treffer zuerst. Vorher kamen die Dateien unsortiert, „goldrush“ ergab zuerst ein Lua-Skript. Das betraf `/search`, `/mapinfo` und die Link-Vorschau des Discord-Bots.
- API-Dateisuche findet Dateien auch über den Namen in der Adresse (Slug).
- `/api/v1/files/{…}` nimmt jetzt auch die Nummer, die die API selbst ausgibt.

## 2.1.69 – 2027-01-01

### Sicherheit
- Telegram-Bot: Der Eingang prüft jetzt `TELEGRAM_WEBHOOK_SECRET` und bleibt ohne Secret zu. Vorher wurde es nie gelesen. `wolffiles:telegram-setup` meldet das Secret bei Telegram an.
- Telegram: Namen, Titel und Texte von Nutzern werden maskiert, das Bot-Token steht nicht mehr in Fehlermeldungen.

### Behoben
- Telegram-Bot: `/player` suchte in Spalten, die es nicht gibt, und antwortete nie. Befehle in Gruppen (`/search@wolffileseu_bot`) gehen jetzt, ebenso Admin-Befehle bei mehreren eingetragenen Chats.
- Telegram-Bot: Der Knopf „Search“ und `/help` versprachen die Inline-Suche, die beim Bot nicht eingeschaltet ist (`TELEGRAM_INLINE=true`, sobald sie es ist).
- Telegram-Bot: Abgelehnte Nachrichten stehen im Log, statt still zu verschwinden.

## 2.1.68 – 2027-01-01

### Neu
- Wayback: `wayback:find-sites --links` durchsucht archivierte Seiten nach Linklisten, Partnern, Bannern und Frames und schlägt so weitere alte Websites vor. Nur über Links gefundene Websites kommen automatisch ins Archiv, wenn ihre Startseite eindeutig zu Wolfenstein/Mapping gehört.
- Wayback: `wayback:find-sites --want=adresse,adresse` merkt gewünschte Websites vor; sie kommen zuerst dran.
- Wayback: `wayback:import-raw` übernimmt anderswo geladene Originalseiten von archive.org ins Archiv, ohne sie nochmal abzurufen.

### Behoben
- Wayback: archive.org hat den Server dauerhaft gesperrt, weil das Programm nach jeder Sperre schon nach 5 Minuten weitermachte (zuletzt nur noch rund 400 Seiten am Tag). Pause und Abstand wachsen jetzt mit jeder Sperre und werden erst nach vielen gelungenen Abrufen wieder kürzer. Alle Programme teilen sich diese Bremse.

## 2.1.67 – 2027-01-01

### Neu
- Wayback-API (`/api/v1/wayback/sites`, `/sites/{id}/pages`, `/pages/{id}`): eigene Programme können archivierte Textseiten lesen. Nur mit Token, nur öffentliche und vom Virenscanner geprüfte Seiten. Ohne `WAYBACK_API_TOKEN_HASH` in der `.env` ist sie aus.

## 2.1.66 – 2027-01-01

### Neu
- `files:approve-batch --from= --to= --user=`: viele wartende Dateien still freigeben, ohne Discord- und Social-Media-Beitrag je Datei, mit einer Telegram-Zusammenfassung. Nicht geprüfte oder auffällige Dateien bleiben liegen.

## 2.1.65 – 2027-01-01

### Neu
- `files:import-manifest --leise`: statt einer Telegram-Meldung je Datei nur eine Zusammenfassung am Ende. Das Manifest kann jetzt auch Version und Autor enthalten.

## 2.1.64 – 2026-12-30

### Behoben
- 3D-Viewer: Texturen, die als „fehlend“ gemeldet wurden, während eine neue Map noch entpackt wurde, blieben dauerhaft in der Liste. Nach dem Entpacken der Assets werden die fehlenden Texturen der Map jetzt automatisch neu geprüft (und der Shader-Cache der Map geleert).

## 2.1.63 – 2026-12-29

### Neu
- 3D-Viewer: Regler für die Helligkeit (50–250 %) in der Leiste. Wirkt sofort auf das ganze Bild, der Browser merkt sich die Einstellung.

## 2.1.62 – 2026-12-28

### Behoben
- 3D-Viewer: Shader-Ordner in Großschreibung (`Scripts/`) wurden nicht gelesen – S3 unterscheidet Groß/klein. Betraf u. a. MarsBase, Lost Dimension, EJ, Holly Secrets.
- 3D-Viewer: Shader mit Windows-Pfaden (`textures\ordner\bild`) werden jetzt aufgelöst.
- 3D-Viewer: Farb-Shader mit `q3map_rgbGen const` (ohne Stage, z. B. Simpsons q3) werden als Farbfläche gezeigt.
- Basis-Pool: Import aus pak0–pak2 übernimmt jetzt alle Ordner (auch `ui/`, `levelshots/`), nicht nur Texturen/Modelle.
- Shader-Cache wurde nach Datei-Austausch und Textur-Upload nicht geleert (veralteter Cache-Schlüssel).

## 2.1.61 – 2026-12-28

### Neu
- Dateien: Hinweis der Redaktion je Sprache (`notice_translations`), im Admin unter „Notice“ pflegbar. Erscheint als gelber Kasten über der Beschreibung; Datei, Beschreibung und Readme bleiben unverändert.

## 2.1.60 – 2026-12-28

### Behoben
- 3D-Map-Viewer: Shader-Dateien mit Trennzeilen wie `//*****` wurden nur zum Teil gelesen (das `/*` darin galt als Kommentaranfang), viele Texturen fehlten (z. B. Le Lac).
- 3D-Map-Viewer: Himmel-Shader nutzen jetzt die Skybox aus `skyparms` statt des oft fehlenden Editorbilds (z. B. Gamma Mill).
- 3D-Map-Viewer: reine Farb-Shader (`map $whiteimage` + `rgbGen const`) werden als Farbe angezeigt statt als fehlende Textur (z. B. Springfield, Simpsons).

## 2.1.59 – 2026-12-27

### Neu
- Datei-API liefert zusätzlich `original_author` und `uploader` getrennt (bisher nur `author` = Autor oder ersatzweise Uploader).

## 2.1.58 – 2026-12-27

### Geändert
- Wegpunkt-API: Einzel-Map-Uploads vor großen Omni-Bot-Komplettpaketen (kleinstes Archiv zuerst); ausgepackte Wegpunkte werden einen Tag zwischengespeichert.

## 2.1.57 – 2026-12-27

### Neu
- API für Omni-Bot-Wegpunkte: `GET /api/v1/bots/{mapname}` listet Uploads, deren Archiv `<mapname>.way` enthält (Bots-Kategorie zuerst); `GET /api/v1/bots/{mapname}/download` liefert nur die Wegpunkt-Dateien (`.way`, `_goals.gm`, `.gm`) als zip – auch aus RAR/7z, serverseitig entpackt. Für das Map-Video-Tool.

## 2.1.56 – 2026-12-27

### Neu
- API: `GET /api/v1/files/by-map/{mapname}` liefert die Dateien zu einem BSP-Mapnamen (genau, Groß/klein egal, beliebteste zuerst) – für das Map-Video-Tool, das zu jeder pk3 den Wolffiles-Link ins Video und die YouTube-Beschreibung setzt.

## 2.1.55 – 2026-12-27

### Geändert
- Wayback: Die automatische Aufnahme geprüfter Vorschläge läuft alle 2 statt alle 10 Minuten – neue kleine Websites kommen damit vor den großen Portalen dran (gleiche archive.org-Taktung, kein Mehr an Anfragen insgesamt).

## 2.1.54 – 2026-12-26

### 3D-Viewer: fehlende Texturen
- Shadernamen mit falschem Präfix (`textures/models/…`, `textures/env/…`) werden unter `models/…` bzw. `env/…` gesucht.
- Himmel-Seiten ohne Ordner (z. B. `skyparms full 512 -` → `full_ft`) gibt es auch im Spiel nicht: transparent statt Platzhalter, nicht mehr als fehlend gezählt (25 Maps).

## 2.1.53 – 2026-12-25

### 3D-Viewer: fehlende Texturen
- Map-Texturen aus eigenen Ordnern in der pk3 (z. B. `eu_textures/`, `eu_models/`, `levelshots/`) wurden beim Extrahieren übergangen, weil nur `textures/`, `models/` usw. übernommen wurden. In echten pk3s wird jetzt jedes Bild mit seinem Pfad übernommen – betrifft u. a. alle „eu b2“-Maps.

## 2.1.52 – 2026-12-25

### 3D-Viewer: fehlende Texturen
- Shader mit `implicitMap`/`implicitMask`/`implicitBlend` (ET/q3map2) werden aufgelöst, z. B. `textures/metal_misc/ametal_m03_slick` → `ametal_m03`, `props_sd/snowrock_clip` → `rocks_sd/rock_snow_big`. Bisher galten sie als fehlend.
- Shader ohne Stage mit `surfaceparm nodraw` oder `fog` (Wasser-/Nebel-Volumen, Terrain-Hilfen) sind im Spiel unsichtbar und werden jetzt transparent dargestellt statt als Platzhalter und nicht mehr als fehlend gezählt.

## 2.1.51 – 2026-12-25

### Geändert
- Wayback-Crawler: Die kleinen Websites werden zuerst fertig archiviert (wenigste offene Seiten zuerst), die großen kommen danach. Neue Websites und fehlende Startseiten haben weiterhin Vorrang.

## 2.1.50 – 2026-12-25

### Behoben
- Automatische Wayback-Aufnahme: Große aktive Communities (fearless-assassins.com, mygamingtalk.com u. a.) werden nicht mehr automatisch aufgenommen, sondern bleiben zur Entscheidung von Hand – fearless-assassins allein hätte über 250.000 Seiten in die Warteschlange gestellt.

## 2.1.49 – 2026-12-24

### Neu
- **Wayback-Kategorien:** Jede archivierte Website hat eine Kategorie (Mods, Clans, Mapping & Tools, Communities & News, Server & Statistiken, Sonstiges). Die Übersicht ist danach gruppiert und lässt sich per Auswahl filtern; im Admin als Feld, Spalte und Filter.
- **Vorschläge automatisch aufnehmen** (`wayback:find-sites --auto`, alle 10 Minuten): Für geprüfte Vorschläge wird die Startseite Jahr für Jahr von hinten geprüft, bis die echte Seite kommt. Parkseiten, Verkaufsangebote, Hoster-Platzhalter, Fehlerseiten, Spam und Seiten ohne Spiele-Bezug (übernommene Domains) bleiben über die automatisch gesetzte Zeitgrenze draußen. Kategorie und Titel werden geraten. Riesige Portale (z. B. splashdamage.com, planetquake.com) und Seiten ohne erkennbaren Bezug bleiben als Vorschlag zur Entscheidung von Hand.
- `SiteClassifier` mit Tests.

## 2.1.48 – 2026-12-24

### Behoben
- **Wayback-Vorschläge:** Die Prüfung blieb dauerhaft an einer Domain hängen, die bei archive.org vom Inhaber gesperrt ist (HTTP 403). Gesperrte und unbrauchbare Antworten werden jetzt beim Vorschlag vermerkt, und die Prüfung geht mit dem nächsten weiter; nur bei Überlastung (429/5xx) wird bis zum nächsten Lauf pausiert.

## 2.1.47 – 2026-12-24

### Behoben
- **Wayback:** Adressen mit leerem „?“ am Ende werden jetzt auch gefunden, wenn der Webserver das „?“ nicht weitergibt.

## 2.1.46 – 2026-12-24

### Behoben
- **Wayback:** Dateien eines Hosts, die als Teil einer anderen archivierten Website geholt wurden (z. B. Logos von wolfmap.de in den WolfMap-Unterseiten), werden wieder gefunden, seit der Host eine eigene Archivseite hat.
- **Wayback:** Adressen mit leerem „?“ am Ende (z. B. `newthread.php?`) werden gefunden.

## 2.1.45 – 2026-12-24

### Verbessert
- **Wayback:** Websites, deren Startseite noch fehlt (neu oder nach geänderter Zeitgrenze neu eingelesen), holt der Crawler zuerst – vorher stand dort lange eine 404, bis alle anderen Websites gleich viele Seiten hatten.

## 2.1.44 – 2026-12-24

### Behoben
- **Wayback:** Wird eine Seite neu geholt und ist ihr neuer Stand eine Weiterleitung, wurde bis dahin der alte Eintrag als Datei vom Typ „redirect“ ausgeliefert – Safari bot ihn zum Herunterladen an (z. B. omni-bot.com). Solche Einträge werden jetzt übersprungen (Startseiten-Alternativen greifen), eine Weiterleitung ohne Ziel wird nie als Datei gesendet.

## 2.1.43 – 2026-12-24

### Neu
- Wayback: Neue Admin-Seite „Wayback-Vorschläge“. Alle Webadressen aus Readmes und Beschreibungen der Dateien (Clans, Mapper, Mods) werden gesammelt, bei archive.org geprüft und lassen sich mit einem Klick und Enddatum ins Archiv aufnehmen. Gratis-Webspace (GeoCities, Lycos, Arcor …) wird je Unterverzeichnis erkannt.

### Verbessert
- Wayback: Drei Crawler holen jetzt gleichzeitig von archive.org (gemeinsame Taktung, jeder eigene Dateien). archive.org antwortet oft erst nach Sekunden, dadurch kommt deutlich mehr pro Stunde an, ohne das Limit zu überschreiten.

## 2.1.42 – 2026-12-24

### Behoben
- Wayback: War archive.org gerade offline („Temporarily Offline“), wurde die Wartungsseite als „keine Speicherstände“ gelesen und Dateien endgültig als fehlend markiert. Jetzt wird es später erneut versucht; auch der Adress-Index bricht in dem Fall ab, statt unvollständig gespeichert zu werden.

## 2.1.41 – 2026-12-23

### Behoben
- Wayback: Alte Seiten von Live-Websites, die es nicht mehr gibt, wurden nie bei archive.org geholt, sobald die Live-Website fertig war (etpub, OSP, etpro). Der archive.org-Crawler bearbeitet jetzt auch fertige Websites mit offenen Adressen.

## 2.1.40 – 2026-12-23

### Behoben
- Wayback: Fehlt eine Datei eines fremden Servers (z. B. in einem Frame), erscheint ein schlichter Hinweis statt der kompletten Wolffiles-404-Seite im Frame.

## 2.1.39 – 2026-12-23

### Behoben
- Wayback: Startseiten, die zuletzt auf eine fremde Website weitergeleitet haben (z. B. wolfmap.de, github.io), zeigen jetzt den letzten eigenen Stand statt 404.
- Wayback: Weiterleitungen wurden fälschlich als leere Seite übernommen (gleicher Digest), z. B. usef-et.org.
- Wayback: Frames von fremden Servern (z. B. dot.tk → freewebs.com) werden mit archiviert und angezeigt.
- Wayback: Seiten, die gerade neu geholt werden, zeigen ihren bisherigen Stand statt „nicht im Archiv“.
- Archiv-Reihenfolge: Bilder und Skripte vor weiteren Unterseiten, damit Seiten schneller vollständig aussehen.
- Live-Archiv: Fällt https aus, wird sofort per http erneut versucht (Startseite von games.chruker.dk).

## 2.1.38 – 2026-12-23

### Behoben
- Live-Archiv: Ein fremder Bilder-Host, der mit 429 antwortet (z. B. imgur), pausiert nicht mehr die ganze Website (rtcwcoop.com stand deshalb still). 429/503 zählen jetzt als Fehlversuch.
- Live-Archiv: Server, die dreimal gar nicht erreichbar waren (DNS weg, Timeout), werden übersprungen statt jede Adresse einzeln 15 Sekunden abzuwarten (fom.be).

## 2.1.37 – 2026-12-23

### Geändert
- Wayback-Archiv: Der Live-Crawler holt mehrere Websites gleichzeitig (jede liegt auf einem eigenen Server, je Server weiterhin höchstens 1 Anfrage pro Sekunde) – rund achtmal schneller.

## 2.1.36 – 2026-12-23

### Geändert
- Wayback-Archiv: Live-Crawler und archive.org arbeiten zusammen. Wird eine schon archivierte Website auf „Live“ umgestellt, bleiben die alten Seiten erhalten; was es auf der heutigen Website nicht mehr gibt (oder robots.txt sperrt), holt weiterhin der archive.org-Crawler.

## 2.1.35 – 2026-12-23

### Neu
- Wayback-Archiv: **Eigener Crawler für Websites, die noch online sind** (Quelle „Live-Website“). Holt die Seiten direkt vom Original-Server statt über archive.org – eine Website in Minuten bis Stunden statt Wochen und im heutigen Stand. Höflich: beachtet robots.txt (inkl. Crawl-delay), höchstens 1 Anfrage pro Sekunde, eigener User-Agent. Folgt Links und Frames der Website, sammelt Bilder, Styles und Skripte, Downloads wie gehabt in die Filebase. „Erneut archivieren“ holt die ganze Website frisch.
- Archivbalken zeigt bei Live-Websites „Original-Website“ statt archive.org.

## 2.1.34 – 2026-12-23

### Geändert
- Wayback-Archiv: Die Websites werden jetzt reihum geladen – wer am wenigsten fertige Seiten hat, ist zuerst dran. Vorher warteten große Websites, bis alle kleinen fertig waren, und blieben leer.
- Wayback-Archiv: Innerhalb einer Website kommen Startseite, Styles und Hauptseiten zuerst, danach Skripte und Bilder.
- Wayback-Archiv: srcgaming.com, neuro-lab.net und dotgef.mnprojects.com auf die Zeit vor der Übernahme durch Parkseiten/Spam begrenzt.

## 2.1.33 – 2026-12-23

### Behoben
- Wayback-Archiv: Stylesheets, die mit `@import "/pfad.css"` (ohne `url()`) eingebunden sind, werden jetzt umgeschrieben – vorher fehlte bei solchen Seiten (z. B. Jaymod) das komplette Design.

### Neu
- Wayback-Archiv Jaymod: Design, Bilder, Handbücher (PDF 1.0–2.0) und das Jaymod-2.2.0-Paket aus dem vorhandenen Website-Backup übernommen.

## 2.1.32 – 2026-12-23

### Behoben
- Wayback-Archiv: Adressen mit `&amp;` (z. B. Forenlinks `viewtopic.php?t=1&amp;sid=…`) wurden nicht von Session-IDs befreit – dadurch tausende doppelte Forenseiten. Werden jetzt zusammengeführt.
- Wayback-Archiv: Links mit Session-ID finden jetzt die bereinigte archivierte Seite.

## 2.1.31 – 2026-12-23

### Geändert
- Wayback-Archiv: Styles (CSS), Bilder und Skripte werden jetzt vor den HTML-Seiten geladen, damit archivierte Seiten schneller vollständig aussehen.
- Wayback-Archiv: Download-Spiegel-Auswahlseiten (`?…&host=1`) gelten als unwichtig und kommen zum Schluss.

## 2.1.30 – 2026-12-23

### Behoben
- Credits/Hall of Fame: Hochgeladene Logos wurden nicht angezeigt (CDN gab 403) und der Upload blieb bei „Laden“ hängen. Logos liegen jetzt in einem vom CDN ausgelieferten Ordner.

## 2.1.29 – 2026-12-23

### Neu
- Credits: **Hall of Fame** – eine Gedenktafel für Mods, Maps und Menschen aus ET und RtCW, mit Logo (Upload oder Adresse), Personen, Jahren, Würdigung, Link und optional „In Gedenken“. Filter nach ET/RtCW; erscheint oben auf der Credits-Seite. Pflege unter Admin › Einstellungen › Credits.
- Credits: Alle Texte sind mehrsprachig (Deutsch, Englisch, Französisch, Niederländisch, Polnisch, Türkisch) – Einleitung, Abschlusstext, Rollen und Beschreibungen sowie Untertitel und Würdigungen der Hall of Fame. Fehlt eine Übersetzung, erscheint Englisch bzw. Deutsch. Bestehende Texte bleiben als Deutsch erhalten.

## 2.1.28 – 2026-12-23

### Behoben
- Wayback: Textlinks aus fehlenden Menübildern zeigen bei Ordner-Adressen den Ordnernamen (z. B. „News“, „Forum“) statt der ganzen Adresse.

## 2.1.27 – 2026-12-23

### Neu
- Wayback: Fehlt ein Menübild mit klickbaren Bereichen (Image-Map), weil archive.org es nie gespeichert hat, zeigt das Archiv dessen Links als Text an – so bleiben z. B. die Seitenleisten-Menüs alter Mod-Seiten bedienbar.

## 2.1.26 – 2026-12-23

### Geändert
- Wayback: Bilder, die archive.org nie gespeichert hat, bleiben unsichtbar statt als Symbol für ein kaputtes Bild zu erscheinen.

## 2.1.25 – 2026-12-23

### Behoben
- Wayback: Der Archiv-Balken erscheint in Frame-Seiten nur noch einmal (nicht in winzigen oder versteckten Frames, deren Inhalt alte Seiten in den sichtbaren Bereich kopieren).

## 2.1.24 – 2026-12-23

### Behoben
- Wayback: Frame-Seiten, die einen Nachbar-Frame umschalten (z. B. das Menü von the-wildwest.co.uk), funktionieren jetzt. Die CSP-Sandbox entfällt; Schadcode entfernt der Scanner, Laden nur vom Archiv selbst, Formulare, Plugins und Service Worker bleiben gesperrt.

## 2.1.23 – 2026-12-23

### Behoben
- 3D-Map-Viewer: „WIREFRAME“ war nicht umgesetzt (zeigte nur „N/A“). Die Map lässt sich jetzt als Gitternetz anzeigen und wieder zurückschalten.
- 3D-Map-Viewer: Am Handy reagierten „WIREFRAME“ und das X zum Schließen nicht, weil die Touch-Steuerung über der oberen Leiste lag.

## 2.1.22 – 2026-12-23

### Neu
- Wayback: Schadsoftware-Scanner. Archivierte HTML- und JS-Dateien werden beim Ausliefern von typischem Schadcode gehackter Altseiten befreit: Krypto-Miner, verschleierter eval/unescape-Code, versteckte fremde iframes und Code nach `</html>`. Weiterleitungen auf nicht archivierte Domains führen zur archive.org-Kopie statt auf die heutige Domain.
- Wayback: Downloads, Archive und Programme werden mit ClamAV geprüft; infizierte Dateien werden gesperrt. Funde stehen im Admin unter „Wayback-Schadsoftware“, Fehlalarme lassen sich freigeben. Die Prüfung läuft alle 5 Minuten (`wayback:scan`).

### Behoben
- Virenscanner: Die Signaturen auf dem Server waren seit Februar 2026 nicht mehr aktualisiert, weil der Dienst freshclam nicht läuft. `clamav:update` lädt sie jetzt täglich in eine eigene Datenbank; auch der Scan normaler Datei-Uploads nutzt diese.

## 2.1.21 – 2026-12-23

### Neu
- Partner-Banner (Clans, Links, Mods) lassen sich mit dem Finger wischen bzw. mit der Maus ziehen, am Rechner auch per seitlichem Scrollen. Die automatische Bewegung läuft zwei Sekunden nach dem Loslassen weiter; beim Wischen öffnet sich kein Banner versehentlich.

## 2.1.20 – 2026-12-23

### Geändert
- Fußzeile neu geordnet: Links als eine Zeile mit Trennpunkten, Online/Besucher/Seitenaufrufe als drei Kästchen, darunter Zitat, Copyright und Version. Unten ist jetzt Platz, damit der Effekte-Knopf und die Browserleiste auf dem Handy nichts verdecken.

## 2.1.19 – 2026-12-23

### Behoben
- Wayback: Alte Frame-Seiten, deren Frames sich gegenseitig ansprechen (z. B. the-wildwest.co.uk), blieben bei „LOADING Page…“ hängen. Archivierte Seiten dürfen jetzt untereinander zugreifen; Service Worker sind gesperrt.

## 2.1.18 – 2026-12-23

### Behoben
- Online-Zähler: Besucher zählen erst, wenn ihr Browser JavaScript ausführt (kurzer Ping nach dem Laden, danach alle 5 Minuten). Getarnte Scraper, die sich als Chrome ausgeben und hunderte Spielerseiten abrufen, erscheinen nicht mehr als „Gäste“. Seitenaufrufe und Statistik bleiben unverändert.

## 2.1.17 – 2026-12-23

### Behoben
- Fußzeile: Eingeloggte Mitglieder wurden nie als online gezählt (immer „0“), weil die letzte Aktivität nicht gespeichert wurde. Die Beschriftung ist jetzt in allen Sprachen übersetzt („Mitglieder“, „Gäste“, „Besucher insgesamt“, „Seitenaufrufe“).

## 2.1.16 – 2026-12-23

### Behoben
- Admin › Benutzer: Die Filter „Spam-Verdacht“, „Nie eingeloggt“ und „Keine Uploads oder Kommentare“ führten zu „Fehler beim Laden der Seite“.
- Wayback: Alte Seiten mit Frames (z. B. the-wildwest.co.uk/indexa.htm) blieben leer, weil die Frames durch `X-Frame-Options` blockiert wurden.

### Neu
- Wayback-Übersicht: Jede archivierte Website zeigt ihr Logo aus dem Archiv. Es wird automatisch ausgewählt und lässt sich im Admin unter „Logo“ ändern.

## 2.1.15 – 2026-12-22

### Wayback: archive.org-Ausfälle
- Ist archive.org offline („Temporarily Offline“, 502/503/504), bleibt eine Website in der Warteschlange und wird nach 15 Minuten automatisch erneut versucht, statt auf „Fehler“ zu gehen.

## 2.1.14 – 2026-12-22

### Wayback: Weiterleitungen
- Hat eine Seite damals nur noch weitergeleitet (z. B. etnam.org „/“ → „/public/“ nach dem Umzug auf das neue Design), zeigt das Archiv jetzt das Ziel statt eines älteren Standes ohne Bilder.
- Weiterleitungen auf sich selbst oder auf Login-/Formularseiten werden ignoriert, dann bleibt der letzte echte Inhalt.

## 2.1.13 – 2026-12-22

### Wayback: Tempo an archive.org angepasst
- archive.org sperrt die IP bei mehr als ca. 15 Anfragen pro Minute. Der Crawler hält jetzt mindestens 4,5 Sekunden Abstand zwischen allen Anfragen (auch Speicherstand-Suchen).
- Bei einer Sperre wird die Pause schrittweise länger (5, 10, 20, max. 30 Minuten) statt immer wieder anzuklopfen.
- Ist archive.org nicht erreichbar, wird eine fehlende Datei nicht mehr fälschlich als „nicht vorhanden“ markiert.

## 2.1.12 – 2026-12-22

### Wayback: nichts wird mehr ausgelassen
- Auch Forum-Antwortseiten, Wiki-Bearbeiten-Seiten usw. werden archiviert – sie kommen nur zuletzt dran.
- Fehlt ein Stand bei archive.org (404), wird automatisch ein anderer Speicherstand derselben Adresse im gewünschten Zeitraum gesucht.
- Hängende Downloads werden bis zu 10-mal wiederholt (immer hinten angestellt) statt nach 3 Versuchen aufgegeben.
- `wayback:crawl --prune` reiht Übersprungenes und Fehlgeschlagenes wieder ein.

## 2.1.11 – 2026-12-22

### Wayback: Archivierung hing fest
- Einzelne kaputte Dateien (Zeitüberschreitung bei archive.org) wurden als Drosselung gewertet und haben das ganze Archivieren blockiert. Jetzt werden sie nach 3 Versuchen übersprungen, der Rest läuft weiter.
- Links im archivierten HTML, die schon auf archive.org zeigten (/web/2011…/http://…), werden auf die echte Adresse zurückgeführt. `wayback:crawl --prune` bereinigt vorhandene Einträge.

## 2.1.10 – 2026-12-22

### Eigene Anlässe
- Neu unter Einstellungen › Eigene Anlässe (auch als Knopf auf der Seite „Saisonale Effekte“): beliebige Anlässe selbst anlegen.
- Zeitraum von–bis, jährlich wiederkehrend (auch über Neujahr) oder einmalig.
- Effekte: Schnee, Feuerwerk, Konfetti, Ostereier, Fledermäuse & Kürbisse sowie neu Herzen, Herbstlaub, funkelnde Sterne, Luftballons oder kein Effekt.
- Stärke leicht/normal/stark, Logo-Deko (neu: Krone, Herz, Stahlhelm), Gruß in allen 6 Sprachen, optional mit Link.
- Zielgruppe (alle, nur Mitglieder, nur Gäste), Priorität, Vorschau-Knopf und Duplizieren.

## 2.1.9 – 2026-12-22

### Mitglieder-Geburtstage
- Freiwilliges Geburtstagsfeld in den Profil-Einstellungen (nur Tag und Monat, kein Jahr).
- Am Geburtstag: Konfetti, Partyhut auf dem Logo und Gruß „Alles Gute zum Geburtstag, Name! 🎂“ für das Mitglied (6 Sprachen).
- 🎂 neben dem Namen im Profil, in Kommentaren (Dateien, Lua, Demos, Tutorials, News) und im Forum.
- 29. Februar wird in Nicht-Schaltjahren am 28. Februar gefeiert. Abschaltbar unter Einstellungen › Saisonale Effekte.

## 2.1.8 – 2026-12-22

### Saisonales Logo
- Das Logo bekommt automatisch Deko: Weihnachtsmütze (Dezember bis 6.1.), Hasenohren & Osterei (Ostern), Hexenhut (Halloween), Partyhut (Silvester, ET- und RtCW-Geburtstag). Abschaltbar unter Einstellungen › Saisonale Effekte.

## 2.1.7 – 2026-12-22

### Saisonale Effekte
- Schalten sich automatisch nach Datum ein und aus: Schnee (1.12.–6.1.), Feuerwerk zu Silvester/Neujahr, Ostereier (Karfreitag–Ostermontag, jedes Jahr neu berechnet), Fledermäuse & Kürbisse zu Halloween, Konfetti zum Geburtstag von Enemy Territory (29.5.) und RtCW (20.11.).
- Kurzer Gruß an den Festtagen (6 Sprachen), Knopf „Effekte aus“ für Besucher, aus bei „Bewegung reduzieren“, pausiert im Hintergrund-Tab.
- Admin › Einstellungen › Saisonale Effekte: alles oder einzelne Anlässe abschalten, Vorschau-Links.

## 2.1.6 – 2026-12-22

### Wayback
- Fix: Forenbeiträge mit Session-ID wurden fälschlich übersprungen. `--prune` bereinigt auch bestehende Adressen mit Session-ID.

## 2.1.5 – 2026-12-22

### Wayback schneller
- Unwichtige Adressen werden nicht mehr geladen: Wiki-Bearbeiten/Versionen/Änderungs-Feeds, Forum-Formulare (Antworten, Login, Profile, Suche, Mitgliederliste …).
- Session-IDs (sid=, PHPSESSID …) werden aus Adressen entfernt – dieselbe Forenseite wird nur noch einmal geladen.
- Neue und fast fertige Websites werden zuerst abgearbeitet, große laufen im Hintergrund weiter.
- `wayback:crawl --prune` nimmt unwichtige Adressen aus der Warteschlange.

## 2.1.4 – 2026-12-22

### Wayback
- Wenn archive.org Verbindungen ablehnt (zu viele Anfragen), pausiert das Archivieren 3 Minuten statt die Seite als fehlgeschlagen zu markieren. 3 statt 4 parallele Downloads.

## 2.1.3 – 2026-12-22

### Wayback
- Archivierte Seiten werden nicht mehr einen Tag im Browser zwischengespeichert, Änderungen (z. B. nach neuem Archivieren) sind sofort sichtbar.

## 2.1.2 – 2026-12-22

### Wayback
- Bilder, Styles und Skripte jeder archivierten Seite werden mitgenommen – auch von fremden Servern (Bilder-Hoster usw.).
- Downloads werden mit der Filebase abgeglichen (SHA256): Haben wir die Datei schon, führt der Link auf unsere Dateiseite. Fehlende Maps/Mods (pk3, zip, rar …) kommen als wartende Uploads in die Filebase (mit Analyse und Virenscan); Kategorie pro Website einstellbar.
- Übersicht jetzt unter wolffiles.eu/wayback im normalen Website-Layout mit Sprachwahl (DE/EN/FR/NL/PL/TR); wayback.wolffiles.eu leitet dorthin weiter. Hinweis-Balken in der Sprache der Website.
- `wayback:crawl --discover` sammelt Bilder/Styles bereits geladener Seiten nach.

## 2.1.1 – 2026-12-22

### Wayback
- Fix: Weiterleitungsschleife auf wayback.wolffiles.eu (Apache entfernte den Schrägstrich am Ende, Verzeichnis-Adressen wie `/forum/` funktionieren jetzt).

## 2.1.0 – 2026-12-22

### Wolffiles Wayback (wayback.wolffiles.eu)
- Neues Archiv für alte Wolfenstein-/ET-/RtCW-Websites: `wayback.wolffiles.eu/<domain>/<pfad>`.
- Im Admin unter „Inhalte › Wayback-Archiv“ Domain eintragen → alle bei archive.org gespeicherten Seiten und Dateien werden automatisch geholt (je Adresse der letzte Stand, alles zu einer Website zusammengefügt) und dauerhaft in unserem S3 gesichert.
- Optional Zeitraum („Stände bis“), damit bei abgelaufenen Domains keine Parkseiten archiviert werden.
- Links werden umgeschrieben (man bleibt im Archiv), Hinweis-Balken mit Datum, Link zu archive.org und „Entfernen lassen“.
- Übersichtsseite mit Suche über Seitentitel und Adressen.
- Sicherheit: archivierte Seiten laufen in einer Sandbox ohne Zugriff auf Wolffiles-Cookies.
- Neuer Befehl `wayback:crawl` (läuft minütlich, 4 parallele Downloads, pausiert bei Drosselung durch archive.org).

## 2.0.4 – 2026-12-22

### Archiv-Import
- Neuer Befehl `files:import-manifest <manifest.json> --user=<ID>`: legt Dateien, die schon im S3 liegen, wie normale Uploads an (Status „wartet auf Freigabe“, danach Analyse und Virenscan). Bereits vorhandene Dateien (gleicher SHA256, auch frühere Versionen) werden übersprungen. Mit `--dry-run` nur prüfen.

## 2.0.3 – 2026-12-22

### Admin: Benutzer – warum Spam?
- Neuer Bereich „Spam-Prüfung“ beim Bearbeiten eines Benutzers: Spam-Wert, Gründe (z. B. „IP-Adresse wurde 62× bei stopforumspam.com als Spam gemeldet, zuletzt am …“), Einzelwerte für IP, E-Mail und Benutzername mit Link zu stopforumspam.com, dazu Hinweise wie mehrere Konten von derselben IP, zufällig wirkender Name, nie eingeloggt/keine Inhalte.

## 2.0.2 – 2026-12-22

### Fake-Profile: Spam-Prüfung mit stopforumspam.com
- **Registrierung:** IP, E-Mail (nur als MD5-Hash) und Name werden bei stopforumspam.com geprüft. Ab 50 % Konfidenz (`STOPFORUMSPAM_THRESHOLD`) wird die Registrierung abgelehnt und als `register_blocked` protokolliert. Ist der Dienst nicht erreichbar, wird nichts blockiert.
- **Bestehende Profile:** `php artisan users:spam-check` prüft alle noch nicht geprüften Profile (Registrierungs-IP aus dem Activity-Log); läuft stündlich für neue Profile.
- **Admin → Benutzer:** Spalte „Spam“ (Konfidenz in %), Filter „Spam-Verdacht“, „Nie eingeloggt“, „Keine Uploads oder Kommentare“, Aktion „Auf Spam prüfen“, Sammelaktionen „Konten sperren/entsperren“. Dashboard-Kachel „Spam-Verdacht“.
- **Gesperrte Konten** (`is_active = false`) können sich jetzt auch per E-Mail/Passwort nicht mehr anmelden (bisher nur bei Discord).

## 2.0.1 – 2026-12-22

### Admin: Rollen-Editor
- Eindeutige Namen statt dreimal „Kategorie“ bzw. zweimal „Tag“ (Datei-, Ticket-, Bug-, Forum-Kategorie; FastDL-, Tracker-, Bug-Einträge).
- „Rollen“ steht jetzt im Menü unter „System“ statt in einer eigenen Gruppe „Filament Shield“.
- Dashboard und die neuen Dashboard-Widgets erscheinen nicht mehr als (wirkungslose) Berechtigungen im Rollen-Editor.

## 2.0.0 – 2026-12-22

### Admin-Bereich neu
- **Eigene Subdomain:** Mit `ADMIN_DOMAIN=admin.wolffiles.eu` läuft der Admin unter https://admin.wolffiles.eu (ohne `/admin`). Alte Links `wolffiles.eu/admin/...` leiten dorthin um. Anmeldung läuft über die normale Website-Anmeldung (Session gilt für alle Subdomains). Ohne `ADMIN_DOMAIN` bleibt alles unter `/admin`.
- **Drei Sprachen (DE/EN/FR):** Umschalter oben rechts und im Benutzermenü; die Wahl wird im Cookie gespeichert (unabhängig von der Website-Sprache). Alle Beschriftungen, Menüs, Hinweise, Tabellen, Filter, Aktionen und eigene Admin-Seiten sind übersetzt (`lang/de.json`, `lang/en.json`, `lang/fr.json`).
- **Neues Dashboard:** Begrüßung mit Schnellzugriffen, „Braucht Aufmerksamkeit“ (offene Uploads, Meldungen, Tickets, Claims, Symbol-Prüfung, fehlende Texturen, fehlgeschlagene Jobs – jeweils mit Link), Kennzahlen mit 14-Tage-Verlauf und Trend zur Vorwoche, Aktivitätsdiagramm (Downloads/Uploads/Registrierungen, 14/30/90 Tage), System-Zustand (Queues, Last, Speicher, Fehler), letzte Aktionen.
- **Aufgeräumtes Menü:** 19 Gruppen zu 8 zusammengefasst (Dateien, Inhalte, Community, Tracker & Server, Support, Statistik & Spenden, Einstellungen, System).
- **Neues Design:** dunkles Theme mit Bernstein-Akzent, Glas-Topbar, weichere Karten und Tabellen, Schrift Inter.
- FastDL-Monitor: Absturz „Cannot redeclare humanSize()“ beim erneuten Rendern behoben.

## 1.1.38 – 2026-12-21

### 3D-Viewer: fehlende Texturen
- Letzte Stufe vor dem Platzhalter: Textur mit gleichem Dateinamen in einem anderen Ordner (Pool, dann andere Maps), z. B. `textures/custom2/nib_rock_02` → `textures/nib/nib_rock_02`. Nur innerhalb derselben Hauptgruppe (textures/, models/ …); im Viewer als Quelle `name-pool`/`name-shared` erkennbar.

## 1.1.37 – 2026-12-21

### Admin: Datei austauschen
- Neuer Knopf „Datei austauschen“ beim Bearbeiten einer Datei. Upload direkt in den Cloud-Speicher (wie beim normalen Upload, bis 5 GB).
- Titel, Beschreibung, Downloads, Bewertungen, Kommentare und Screenshots bleiben; die alte Datei wird wahlweise als frühere Version behalten.
- Danach laufen Analyse, 3D-Vorschau, Textur-Scan und Virenscan neu; FastDL-Einträge werden neu angelegt.

## 1.1.36 – 2026-12-21

### 3D-Viewer: fehlende Texturen
- Neuer gemeinsamer Shader-Index (`shared_shaders`): Verweist eine Map auf einen Shader, der nur in einer anderen Map oder einem Textur-Paket definiert ist, nimmt der Viewer das Bild dieses Shaders. Aufbau nachts in `assets:build-shared-index` (neue Quellen), sonntags komplett (`--full-shaders`).
- Shader-Parser: Groß/klein egal, Klammern in derselben Zeile (`name {`), externe Lightmaps (`maps/<map>/lm_0001`) werden übersprungen.
- Pool-Texturen werden unabhängig von Groß/klein und Endung gefunden (`PoolAssetIndex`).
- Textur-Pakete: `.shader`-Dateien werden immer mit übernommen; `assets:import-packs` holt auch die Bilder, die solche Shader brauchen.

## 1.1.35 – 2026-12-21

### RtCW-Testserver
- Die RtCW-Basis-Pakete legt Wolffiles selbst per Pterodactyl-Pull (signierte S3-URL) in `/main` – beim ersten Start, vor jedem Map-Laden und per `testserver:install-base-paks`. Der Download-Weg über wolffiles.eu aus 1.1.34 entfällt (Cloudflare blockt automatische Downloads).
- Egg `docs/pterodactyl/egg-rtcw-wolffiles.json` ohne Schlüssel-Variablen.

## 1.1.34 – 2026-12-21

### RtCW-Testserver
- Testserver sind jetzt spielabhängig (erkannt am Egg): RtCW-Server nutzen `/main`, die RtCW-FastDL-Einträge und die RtCW-Standard-Maps.
- RtCW-Multiplayer-Maps zeigen den „Map testen“-Button, sobald ein RtCW-Testserver eingetragen ist; es werden nur passende Server angeboten.
- Neuer Mod-Eintrag „RtCW (Vanilla)“; ET-Mods ohne Egg-Liste gelten nur noch für ET-Eggs.
- Egg-Installer lädt die RtCW-Basis-Pakete privat von Wolffiles (`/testserver-assets/rtcw/…`, nur mit `TESTSERVER_ASSETS_KEY`). Egg: `docs/pterodactyl/egg-rtcw-wolffiles.json`.

## 1.1.33 – 2026-12-21

### Fehlende Texturen
- Spiel-Filter in „Missing Textures“ kennt jetzt auch True Combat Elite, ETFortress und ET-Domination.

## 1.1.32 – 2026-12-21

### Texturen-Pools für TC:E und ETF
- Eigene Basis-Texturen-Pools `public/tce-assets` (True Combat Elite) und `public/etf-assets` (ET Fortress); danach wird im ET-Pool gesucht.
- Shader aus allen Pools der Kette werden aufgelöst; der 3D-Viewer lädt die ET-Basis-Shader zusätzlich.
- `assets:import-base-paks --folder=… --path=…` importiert die Basis-Pakete eines Mods und baut `all_shaders.shader`.

## 1.1.31 – 2026-12-21

### Symbol-Prüfung
- Klick aufs Bild öffnet eine große Vorschau (bis 800 px, nur für Admins abrufbar); Dateiliste über den Link „x Dateien“.
- Erklärseite: Seitentyp „Info“ (vorher ungültiger Typ im Admin-Formular).

## 1.1.30 – 2026-12-21

### Zeitgeschichtliche Symbole (Archiv-Umgang)
- Admin → Files → **Symbol-Prüfung**: Treffer aus dem Bild-Scan (Hakenkreuz-Geometrie + Bildmodell) als Raster; „NS-Symbol“ / „Harmlos“ gilt für alle Dateien mit demselben Bild. Vorschaubilder liegen nur in der DB (nicht öffentlich).
- Neues Feld `files.has_historical_symbols`: Hinweis auf der Download-Seite, kein Vorschaubild in Google/Social Media, nicht in „Map der Woche“ und „Beliebt in der Community“.
- `symbols:import` übernimmt Scan-Ergebnisse (JSONL).
- CMS-Seite `/page/historische-symbole` in 8 Sprachen (unveröffentlicht angelegt – erst prüfen, dann freischalten).

## 1.1.29 – 2026-12-21

### Textur-Scan
- `bsp:scan-textures` bricht nicht mehr ab, wenn ein Texturpfad in anderer Schreibweise schon eingetragen ist.

## 1.1.28 – 2026-12-20

### Startseite: „Beliebt in der Community“
- Neuer Block unter „Trending“: Dateien mit den meisten Reaktionen (diese Woche; sind es weniger als 4, dieser Monat, sonst insgesamt), mit den drei häufigsten Emojis und Gesamtzahl. 5 Minuten gecacht.

## 1.1.27 – 2026-12-20

### Mobil
- Download-Seite: README-Box verbreiterte die Seite (lange `=====`-Zeilen/URLs ohne Umbruch) → Handy zoomte die ganze Seite heraus. Jetzt Umbruch überall, kleinere Schrift auf dem Handy, Grid-Spalte `min-w-0`.
- Kopfzeile: Logo auf dem Handy kleiner, Sprach-Flagge überlappte das Logo.
- Wiki: Tabs brechen auf dem Handy um.
- Sicherheitsnetz: `body { overflow-x: clip }` – einzelne zu breite Inhalte verbreitern die Seite nicht mehr.

## 1.1.26 – 2026-12-20

### Reaktionen bei Downloads
- Emoji-Reaktionen unter der Beschreibung jeder Datei und unter den Datei-Kommentaren. Nur freigegebene Dateien nehmen Reaktionen an.

## 1.1.25 – 2026-12-20

### Reaktionen auch bei News und Kommentaren
- Emoji-Reaktionen jetzt auch unter News-Artikeln und unter Kommentaren (kompakte Darstellung).
- Technisch verallgemeinert: polymorphe Tabelle `reactions` (Trait `HasReactions`, Route `reactions.toggle` `/react/{type}/{id}`); bestehende Forum-Reaktionen werden übernommen, `forum_post_reactions` entfällt. Unveröffentlichte News und nicht freigegebene Kommentare nehmen keine Reaktionen an.

## 1.1.24 – 2026-12-20

### Forum: Reaktionen
- Unter jedem Beitrag Emoji-Reaktionen (👍 ❤️ 😍 😂 😮 😢 🔥 💯) mit Zähler; eigene Reaktionen hervorgehoben, erneuter Klick nimmt sie zurück; Tooltip zeigt, wer reagiert hat. Gäste sehen die Reaktionen, Klick führt zum Login.
- Neue Tabelle `forum_post_reactions`, Route `forum.react` (auth, 60/min).

## 1.1.23 – 2026-12-20

### Favicon
- Neues Favicon (rotes „W“ im Logo-Stil auf dunklem Grund): `favicon.ico` (16/32/48), SVG, Apple-Touch-Icon, Web-Manifest mit 192/512-Icons. Eingebunden in alle Layouts, Fehlerseiten und den Admin-Bereich (vorher leere `favicon.ico` und Verweis auf nicht vorhandene `images/favicon.ico`).

## 1.1.22 – 2026-12-20

### Fix
- `bsp:scan-textures` überspringt Hilfs-Shader, die im Spiel nie gezeichnet werden (`textures/common/*`, Terrain-`alphamod`). Abgleich mit echten Viewer-Läufen auf 3 Maps: der Scan findet alle Texturen, die der Viewer als fehlend bekommt, meldete aber diese zusätzlich.

## 1.1.21 – 2026-12-20

### 3D-Viewer: fehlende Texturen aller Maps erfassen
- Neu `bsp:scan-textures`: liest aus jeder BSP die Textur-Liste (nur Header + Shader-Lump per HTTP-Range) und prüft jede Textur wie der Viewer. Fehlende werden in `missing_textures` eingetragen – bisher wurden sie nur erfasst, wenn jemand die Map im Viewer geöffnet hatte (257 von 4.111 Maps). Neue Maps täglich um 02:30, danach Paket-Import (03:00) und Index (03:30).

## 1.1.20 – 2026-12-20

### Frontend
- Nur noch eine Alpine-Instanz: `app.js` nutzt das Alpine aus Livewire (inkl. Collapse-Plugin) statt zusätzlich `alpinejs` zu starten; Livewire wird per `@livewireScriptConfig` eingebunden. Behebt „Detected multiple instances of Alpine running“ und die `[x-collapse]`-Warnung.
- 3D-Viewer: falsche Warnung „OES_element_index_uint not supported“ bei WebGL2 entfernt (dort eingebaut).

## 1.1.19 – 2026-12-20

### 3D-Viewer: deutlich schneller
- Texturen, BSP und Shader-Liste werden ohne Session/Cookies ausgeliefert. Vorher setzte jede Textur-Antwort Session-Cookies – Cloudflare cached solche Antworten nie, also ging jede Textur jedes Besuchers bis zu S3 (~0,3–2 s pro Textur, hunderte pro Map). Texturanfragen zählen außerdem nicht mehr als „Online-Besucher“ und schreiben bei eingeloggten Usern nicht mehr pro Textur in die Datenbank.
- Lokaler Plattencache für Texturen aus S3 (1 Tag, Aufräumen täglich 04:30).

## 1.1.18 – 2026-12-20

### 3D-Viewer: Textur-Pakete gezielt nutzen
- `assets:import-packs` lädt nicht mehr alle Texturen eines Pakets hoch, sondern nur die, die eine Map tatsächlich vermisst. Das Textur-Verzeichnis jedes Pakets wird in `asset_pack_entries` gemerkt; fehlt später eine Textur (z. B. nach neuen Map-Uploads), wird gezielt nur das passende Paket geöffnet.
- Grenze für Paketgröße auf 2 GB angehoben.

## 1.1.17 – 2026-12-20

### Performance
- Asset-Extraktion aus RAR/7z entpackt das Archiv jetzt einmal komplett statt pro Datei einen eigenen Entpack-Aufruf zu starten. Textur-Pakete mit tausenden Dateien dauerten vorher Minuten bis Stunden.

## 1.1.16 – 2026-12-20

### 3D-Viewer: Texturen aus Textur-Paketen
- Neu `assets:import-packs`: durchsucht Dateien ohne Map (Textur-Pakete, Model-Packs …) und übernimmt deren Texturen in den gemeinsamen Textur-Index. Bereits durchsuchte Dateien werden gemerkt; läuft täglich um 03:00 für neue Uploads.
- Asset-Extraktion liest bei RAR/7z jetzt auch lose `textures/…`-Ordner (bisher nur enthaltene pk3s).

## 1.1.15 – 2026-12-20

### Fix
- Textur-Index: Aufbau brach mit „Duplicate entry“ ab, weil die Datenbank Akzente bzw. Leerzeichen am Ende ignoriert. Spalte jetzt binär verglichen, Einfügen tolerant gegen Dubletten.

## 1.1.14 – 2026-12-20

### 3D-Viewer: Texturen aus anderen Maps
- Neuer map-übergreifender Textur-Index (`shared_map_assets`, ~88.000 Texturen aus allen `bsp/*/assets`). Viele Maps nutzen Texturen aus anderen Map-Paketen oder aus RTCW, die nicht in der Map selbst stecken – die kommen jetzt aus der ältesten Map, die sie mitbringt. Etwa die Hälfte der offenen fehlenden Texturen wird dadurch gefunden.
- `assets:build-shared-index`: Index neu aufbauen und fehlende Texturen neu prüfen (läuft täglich um 03:30). Neue Uploads werden sofort eingetragen.

## 1.1.13 – 2026-12-20

### Neu: Komplett-Archiv (versteckter Download)
- Alle freigegebenen Dateien als ein ZIP auf S3 (nach Kategorien sortiert, mit `_index.csv`; fehlende Dateien in `_missing.txt`).
- Neubau täglich um 0:00 (`archive:build-full`), aber nur wenn sich der Datei-Bestand geändert hat. Das vorige ZIP bleibt bis zum nächsten Neubau liegen, damit laufende Downloads nicht abbrechen.
- Zugriff nur über einen geheimen Link `/archive/{token}` (noindex, nirgends verlinkt); S3-Objekt privat, Auslieferung per signierter URL (12 h).
- Admin → Settings → Komplett-Archiv: Link kopieren, Status, „Jetzt neu bauen“, „Neuen Link erzeugen“ (alter Link wird ungültig). Nur für super_admin.

## 1.1.12 – 2026-12-20

### Admin
- Eigenes Filament-Theme (`resources/css/filament/admin/theme.css`, Tailwind 4, eigener Build `vite.admin.config.js` → `public/build-admin`). Seit Filament 4 enthält das Standard-CSS keine allgemeinen Tailwind-Klassen mehr; dadurch waren eigene Admin-Seiten (FastDL-Monitor, Analytics, Einstellungen …) ungestylt und der „Website“-Link oben links riesig. Das Frontend bleibt auf Tailwind 3.
- Deploy baut die Assets jetzt auch bei Änderungen an `app/Filament`, `composer.lock` oder wenn `public/build-admin` fehlt.

## 1.1.11 – 2026-12-20

### Tracker
- 30-Tage-Ranglisten: Rebuild nach Match-Ende und der 30-Minuten-Rebuild laufen nicht mehr gleichzeitig (Redis-Lock). Vorher brach der Rebuild mehrmals täglich mit `Duplicate entry … tpr30d_player_family_unique` ab, die Rangliste war dann kurz leer oder unvollständig.

## 1.1.10 – 2026-12-20

### Deploy
- Erneuter Deploy desselben Stands überspringt nur noch, wenn auch `vendor/` zum `composer.lock` passt. Dieses Release bringt die Pakete auf Prod erstmals auf den Stand des Locks (Filament 5.12.7, Livewire 4.4.13, Laravel 13.48).

## 1.1.9 – 2026-12-20

### Deploy
- Fix: `composer install` lief bei keinem Deploy wirklich (das Skript startete Plesks Shell-Wrapper mit PHP, der nur seinen eigenen Text ausgab). Prod lief deshalb noch mit alten Paketen (u.a. Filament 5.6.8 statt 5.12.7) zu neuem Filament-JavaScript – Ursache für „The options could not be loaded“ / „Error while loading page“ bei Auswahlfeldern (z.B. Rollen beim User bearbeiten).
- Composer wird jetzt als .phar mit PHP 8.3 gestartet, läuft bei jedem Deploy und der Deploy bricht ab (Rollback), wenn `vendor/` danach nicht zum `composer.lock` passt.

## 1.1.8 – 2026-12-20

Systematischer Test aller Admin- und Frontend-Seiten (alle Routen gerendert, Admin zusätzlich im Browser mit Klicks auf Selects/Tabs/Abschnitte).

### Fixes
- Admin → Server-Orders: Bearbeiten stürzte ab (Spalte `node` verdeckte die Relation), Node-Spalte in der Liste war leer; Hosting-Dashboard und das Kündigen eines Servers (Node-Freigabe) waren ebenfalls betroffen.
- Admin → Tracker-Claims: Ansicht eines noch nicht geprüften Claims stürzte ab („Could not parse '-'“).
- Admin → Auswahlfelder: Einträge ohne Namen (z.B. Tracker-Spieler ohne `name_clean`) ließen das Feld mit „Error while loading page“ abstürzen – jetzt Ersatzname bzw. `#ID`.
- Admin → Clan-Member-Blocks: Spielerauswahl lädt nicht mehr alle Tracker-Spieler vorab.
- Server-Export (`/servers/{id}/export`): lief bei großen Servern in „Allowed memory size exhausted“ (2 GB, mehrmals täglich). Detail-Blätter enthalten jetzt die neuesten 20.000 Match-Stats / 50.000 Sessions / 100.000 Aktivitätswerte, und es wird nur ein Export gleichzeitig erstellt.
- Clan-Vorschläge: Seite stürzte bei Einträgen ohne Datum ab.

### Diagnose
- Fehlermeldungen im Log enthalten jetzt URL, Referer und bei Livewire-Aufrufen Komponente + Methode – Fehler wie „Error while loading page“ lassen sich damit einer Seite/einem Feld zuordnen.

## 1.1.7 – 2026-12-19

### 3D-Viewer: fehlende Texturen
- Map-Archive mit mehreren pk3s: die BSP wird in der richtigen pk3 gesucht (vorher nur in der ersten → teils keine 3D-Vorschau).
- Texturen werden jetzt aus **allen** pk3s eines Map-Archivs extrahiert (vorher nur aus der pk3 mit der BSP), dazu lose Texturen im zip/rar und Pfade wie `etmain/textures/...`; zusätzlich `env/`, `gfx/`, `sprites/`.
- TGA-Texturen mit Alpha werden als PNG gespeichert (Transparenz bleibt), sonst als JPG.
- Textur-Proxy: Groß/klein und Dateiendung egal (`.tga` angefragt, `.jpg`/`.png` gespeichert), Dateiliste pro Map gecacht statt ein S3-List-Request pro fehlender Textur.
- Fix: TGA-Texturen aus dem Basis-Pool führten zu einem Fehler (TypeError) statt zum Bild.
- Unsichtbare Werkzeugtexturen (`textures/common/caulk`, `clip`, `nodraw` …) werden transparent ausgeliefert und nicht mehr als „fehlend“ gezählt.
- Neu: `php artisan assets:import-base-paks` – füllt den Basis-Texturen-Pool aus pak0–2 (ET:Legacy-Mirror), überschreibt nichts.
- Neu: `php artisan bsp:refresh-assets` – extrahiert die Texturen bestehender Maps neu (Maps mit offenen fehlenden Texturen zuerst) und prüft danach neu.

### Screenshots aus TGA
- Fix: Levelshots/Bilder aus TGA-Dateien wurden auf den Kopf gestellt (doppeltes Spiegeln beim Umwandeln).
- Neu: `php artisan screenshots:fix-tga-orientation [--dry-run]` – dreht bereits falsch gespeicherte, automatisch extrahierte Bilder richtig. Vom User hochgeladene Bilder werden nie verändert.
- Fix: Vorschaubilder (Thumbnails) wurden nicht erzeugt (Laravel 13 belegt den Container-Key `image`, die Intervention-Facade lief ins Leere).

## 1.1.6 – 2026-12-19

### Fixes
- `isAdmin()`/`isModerator()` berücksichtigen die Shield-Rolle `super_admin`: Admin-Button „Bearbeiten“ auf der Dateiseite, Admin-Menü, Kommentare moderieren, Auto-Freigabe und Testserver-Rechte für den Hauptaccount.
- Admin → Testserver Mods: 25 pro Seite (Option „alle“), alle Mods auf einer Seite.

### Deploy
- Kürzere Wartungszeit: `composer install` nur bei geänderter composer.json/lock, `npm ci` nur bei geänderter package(-lock).json, Asset-Build nur bei Änderungen an resources/ oder der Build-Konfiguration. Greift ab dem übernächsten Deploy (das Skript startet sich vor dem Update selbst).

## 1.1.5 – 2026-12-19

### Neu
- **Readme-Auswahl beim Upload:** Nach dem Hochladen eines Archivs (pk3, zip, rar, 7z) folgt Schritt 2: Alle Textdateien (readme, txt, nfo, md …, auch in pk3s innerhalb eines zip/rar) werden mit Vorschau aufgelistet, `readme.txt` ist vorausgewählt, jede andere oder „keine Readme“ wählbar.
- Auf der Dateiseite können Uploader und Admins die Readme jederzeit über „Readme ändern“ neu wählen; der Dateiname der Readme wird angezeigt.

### Fixes
- Automatische Readme nimmt jetzt `readme.txt` im Hauptordner statt der ersten Datei mit „readme“/„changelog“ im Namen.
- Eine selbst gewählte Readme wird bei einer erneuten Analyse nicht mehr überschrieben (`files.readme_locked`).
- Readme wird auch gespeichert, wenn der Uploader eine eigene Beschreibung geschrieben hat.

## 1.1.4 – 2026-12-19

### Performance (Admin)
- Analytics-Seite: ~77 s → Cache-Zugriff. Neuer `SiteAnalyticsReport` fasst die ~40 Abfragen zu 12 zusammen, keine DB-Abfragen mehr im Template; Berichte werden vorberechnet (`analytics:warm`: 1/7 Tage alle 10 min, 30 Tage alle 30 min, 90 Tage/gesamt alle 6 h). Anzeige „Stand: …“.
- Bildspalten (Wallpapers, Partner-Links, Forum, Clans, Posts …): keine S3-`exists()`-Prüfung mehr pro Zeile (~1,7 s → ~0,4 s)
- Forum-Kategorien: Thread-Zahlen vorgeladen statt 1 Abfrage je Kategorie
- API-Statistik-Widget: Tagesfilter nutzt den Index (0,8 s → ms, wird alle 30 s geladen)
- API-Request-Logs: Blättern ohne Gesamtzählung der Tabelle

### Fixes
- Analytics „All Time“ warf eine Exception (`where created_at >= null` im Template)

## 1.1.3 – 2026-12-19

### Performance
- „Neuester Snapshot je Sitzung“ ohne korrelierte Unterabfrage (`LatestSessionSnapshots`, `MAX(id)` über den session_id-Index), an 5 Stellen:
  - Live-Spielerliste der Serverseite (wird alle 30 s geladen), auf Produktion 10 ms → 2 ms, identische Daten
  - Server-Banner/Embed: Unterabfrage lief bisher ohne Einschränkung über alle Snapshots
  - Server-Export, Online-API, Teamzählung im Tracker-Event-Handler

## 1.1.2 – 2026-12-19

### Performance
- Serverseite (`/servers/{id}`) mit Enhanced Tracker: ~21 s → unter 1 s
  - Hall of Fame (5 Listen), beste Spieler je Map: eine Abfrage statt sechs, über den Server-Index statt einer Liste aus tausenden Match-IDs
  - Ergebnis gecacht (10 min frisch, danach Neuberechnung im Hintergrund); aktive Server werden alle 10 Minuten vorberechnet (`tracker:warm-server-stats`)
- `/players`, Ranglisten, Clan-Seiten: „letzter farbiger Name“ ohne korrelierte Unterabfrage (6,7 s → Millisekunden)

### Datenbank
- Migrationen für `site_analytics` und `knowledge_base` (bisher nur von Hand auf dem Server angelegt)
- 3 doppelte Indizes auf `site_analytics` entfernt (schnellere Inserts bei jedem Seitenaufruf)

## 1.1.1 – 2026-12-19

### Bugfixes
- Deploy: Tracker-Listener wird als systemd-Dienst neu gestartet (vorher wurde fälschlich PM2 angenommen)

## 1.1.0 – 2026-12-19

### Sicherheit / Updates
- Laravel 13.19 → 13.48, Filament 5.6 → 5.12, Livewire 4.3 → 4.4, alle Pakete im erlaubten Rahmen aktualisiert
- `composer audit`: 0 Sicherheitslücken (vorher über 150, darunter eine kritische Auth-Bypass-Lücke in Laravel und eine 2FA-Umgehung in Filament)
- npm: 16 → 2 Lücken (die verbleibenden 2 nur im Build-Werkzeug)
- Composer-Plattform auf PHP 8.3 festgelegt (Server läuft mit 8.3)

### Bugfixes
- Tracker: ungültige Klassenwerte aus `ws`-Paketen erzeugten ~180.000 Fehler pro Tag (~5 GB Log/Tag) und Waffenstatistiken gingen verloren
- Tracker: `KillHandler` rief eine nicht vorhandene Methode auf, wenn ein Event keine Server-ID hatte
- Tracker-Listener: Paket-Logging (13+ GB Log) nur noch per `TRACKER_LISTEN_VERBOSE`
- Server-Banner: Schrift lag außerhalb von `open_basedir` → Fonts liegen jetzt im Projekt
- E-Mail-Bestätigung und Passwort-Bestätigung leiteten auf eine nicht existierende Seite um (Fehler 500)
- Wiki: „Version wiederherstellen“ führte zu Fehler 500
- `/events` und `/ettv`: 404 statt Fehler 500 (Seiten noch nicht fertig)
- Admin: Telegram-Einstellungen und „Server-Produkt anlegen“ führten zu Fehler 500
- Migration für `site_stats` ergänzt (Neuinstallation war ohne sie nicht lauffähig)

### Neu
- Benachrichtigungen: Kommentare, Downloads und Bewertungen einzeln auf Aus / Sofort / 1× pro Tag einstellbar, tägliche Sammel-Mail um 08:00
- Automatischer Deploy bei GitHub-Release (`scripts/deploy.sh` mit automatischem Rollback)

## 1.0.0
- Ausgangsstand

# Einen Upload prüfen

Nimm dir Zeit. Zwei bis drei Minuten pro Datei sind normal.

## Die Prüfung öffnen

Drücke **Upload prüfen**, in der Liste oder oben auf der Bearbeiten-Seite. An der Seite geht ein Fenster auf. Es ändert nichts, du kannst nur schauen.

1. **Virenprüfung** **(1)**
2. **Dateiname und Angaben** **(2)**: Größe, Spiel, Kategorie, Map-Name, Version, Autor
3. **Datei zum Ansehen herunterladen** **(3)**, wenn du sie selbst öffnen willst
4. **Andere Einträge mit gleichem Datei- oder Map-Namen** **(4)**

![Oberer Teil der Prüfung mit Virenprüfung, Angaben, Download und gleichen Namen](picture:check-open)

Weiter unten:

1. **Inhalt** **(1)**: jede Datei im Archiv mit ihrer Größe
2. **Readme** **(2)**: die Textdatei, die der Autor dazugelegt hat
3. **Anderes Readme auswählen** **(3)**, falls der falsche Text gewählt wurde
4. **Bilder** **(4)**

![Unterer Teil der Prüfung mit Inhalt, Readme und Bildern](picture:check-contents)

## Die Virenprüfung

| Dort steht | Bedeutung | Was du tust |
|---|---|---|
| **Sauber** | Es wurde nichts gefunden. | Weitermachen. |
| **Noch nicht geprüft** | Die Prüfung steht noch aus. | Warten. Nach einer Stunde auf der Bearbeiten-Seite **Neu auf Viren prüfen** drücken. |
| **Prüfung fehlgeschlagen** | Die Datei konnte nicht geprüft werden. | **Neu auf Viren prüfen** drücken. Klappt es wieder nicht, einen Admin fragen. |
| **Virus gefunden** | Es wurde etwas gefunden. | Nie freigeben. Meist lehnt die Website die Datei schon selbst ab. Wartet sie noch, lehne sie ab. Sag immer einem Admin Bescheid. |

![Grüner Kasten: Virenprüfung, sauber](picture:virus-clean)

![Oranger Kasten: noch nicht geprüft](picture:virus-open)

![Oranger Kasten: Prüfung fehlgeschlagen](picture:virus-error)

![Roter Kasten: Virus gefunden](picture:virus-found)

Eine Datei mit Virenfund lässt die Website dich nicht freigeben. Die Prüfung weiß aber nicht alles. Kommt dir eine saubere Datei komisch vor, frag nach.

## Gibt es die Datei schon?

Eine genau gleiche Datei wird schon beim Hochladen abgewiesen. Du siehst also meistens Dateien mit **gleichem Namen**.

- **Gleiche Datei, anderer Titel:** ablehnen, Grund **Schon auf Wolffiles**.
- **Neuere oder ältere Version:** behalten und die Versionen zusammenfassen, siehe unten.
- **Gleicher Name, aber andere Map:** beide behalten. Schreib den Autor oder die Version in den Titel.

## Titel

- Der Titel ist der Name der Map, der Mod oder des Tools: **Frostwerk**, nicht **my new map**.
- Die Version gehört in das Feld **Version**, nicht in den Titel. Die Website hängt sie von selbst an den Titel.
- Nicht alles groß schreiben, kein „!!!“, keine Werbung.

## Kategorie und Spiel

- **ET** ist Wolfenstein: Enemy Territory, **RtCW** ist Return to Castle Wolfenstein, **ETQW** ist Enemy Territory: Quake Wars.
- So erkennst du es: Sieh ins Readme. In Map-Archiven für ET liegt oft eine Datei mit der Endung `.arena` und eine mit der Endung `.script`. Bist du unsicher, [frag den Hochlader](handbook:reject) oder einen Admin.
- Der Teil der Kategorie vor dem Pfeil muss zum Spiel passen, zum Beispiel **ET → Maps**.
- Bots sind Spieler, die der Computer steuert. Wegpunkte zeigen ihnen die Wege durch eine Map. Beides gehört zur Kategorie **Bots**, nicht zu **Maps**.

## Dateiname und Inhalt

Eine Map ist eine `.pk3`-Datei. Das ist ein Archiv, also ein Paket aus vielen Dateien, wie ein `.zip`. Darin liegt eine Datei `maps/name.bsp`. Fehlt sie, ist es keine Map.

In einem Paket hat jedes Archiv eine eigene Überschrift **(1)**.

![Inhalt eines Map-Pakets, jedes Archiv mit eigener Überschrift](picture:check-pack)

Sind Programme enthalten, siehst du einen orangen Hinweis **(1)**. Bei Tools und manchen Mods ist das normal. Bei einer Map ist ein Programm nie normal.

![Oranger Hinweis: Enthält Programme](picture:check-programs)

## Map-Name, Beschreibung und Autor

- **Map-Name:** der Name, den Spieler auf dem Server eingeben, also der Name der `.bsp`-Datei ohne Endung.
- **Beschreibung:** Zwei bis drei Sätze reichen. Fehlt sie, nimm sie aus dem Readme.
- **Originalautor:** wer die Datei gemacht hat, nicht wer sie hochlädt. Sieh ins Readme. Findest du nichts, lass das Feld leer. Nie raten.

## Bilder

Ein Bild aus dem Spiel reicht. Es soll die Map zeigen und kein Menü. Gibt es keins? Dann kannst du eins im Spiel machen und auf der Bearbeiten-Seite hinzufügen. Fehlende Bilder sind kein Grund abzulehnen.

## Version und Versionsfamilie

Mehrere Versionen derselben Map gehören zusammen. Besucher sehen dann in den Listen nur die neueste und auf ihrer Seite alle Versionen. Jede Datei behält ihre eigene Seite, ihre Kommentare und ihre Bewertungen.

Meint die Website oder der Hochlader, dass eine Datei eine neue Version ist, siehst du auf der Bearbeiten-Seite zwei Knöpfe:

1. **Als neue Version von … übernehmen** **(1)**, wenn das stimmt
2. **Nicht zusammengehörig** **(2)**, wenn es verschiedene Maps sind

![Bearbeiten-Seite mit den zwei Knöpfen zum Versionsvorschlag](picture:version-suggestion)

Wähle dann die neueste Version **(1)** und drücke **Absenden** **(2)**.

![Fenster mit der Frage nach der neuesten Version](picture:version-accept)

In der Liste findest du dieselben Knöpfe hinter den drei Punkten in der Zeile.

### Versionen selbst zusammenfassen

1. Öffne die Liste ohne Filter und hake beide Dateien an **(1)** **(2)**.
2. Drücke **Als Versionen zusammenfassen** **(3)**.

![Liste mit zwei angehakten Dateien und dem Knopf Als Versionen zusammenfassen](picture:version-join)

3. Wähle die neueste **(1)** und drücke **Absenden** **(2)**.

![Fenster zum Zusammenfassen von Versionen](picture:version-join-dialog)

War es ein Fehler, drücke auf der Bearbeiten-Seite **Aus Versionen lösen**. Gelöscht wird nichts.

## Wem gehört der Inhalt?

Wir dürfen weitergeben, was die Macher erlauben. Bei freien Maps, Mods und Tools ist das fast immer so.

**Nie freigeben:**

- eine Vollversion oder Teile davon
- originale Spieldateien, zum Beispiel `pak0.pk3`, `mp_pak0.pk3` oder `sp_pak1.pk3`. Ist so ein Name dabei, siehst du einen orangen Hinweis.
- CD-Keys und alles, was den Kopierschutz umgeht, zum Beispiel Cracks und Key-Generatoren
- Cheats, also alles, womit man im Spiel betrügt, zum Beispiel Aimbots und Wallhacks
- Dateien, deren Autor keine Weitergabe möchte. Das steht oft im Readme.

Bei offiziellen Patches und Demoversionen der Spiele entscheidet ein Admin. Frag dort immer nach.

## Symbole und Geschichte

Die Spiele handeln vom Zweiten Weltkrieg. Maps können deshalb Symbole aus dieser Zeit zeigen. Das allein ist kein Grund abzulehnen.

- Wir bewahren solche Dateien unverändert auf, als Teil der Geschichte des Spiels. Auf der Seite steht dann ein sachlicher Hinweis. Den setzt ein Admin.
- Schreib in Titel und Beschreibung sachlich. Keine Witze, kein Lob.
- Hetzt ein Upload heute gegen Menschen oder verherrlicht er Verbrechen, lehne ihn ab, Grund **Hetze oder verbotener Inhalt**, und sag einem Admin Bescheid.

## Readme

Das Readme nennt den Autor, die Version und die Regeln für die Weitergabe. Lies es. Fehlt es, ist das nicht schlimm. Gibt es mehrere, nimm **Anderes Readme auswählen**.

Weiter: [Eine Datei freigeben](handbook:approve)

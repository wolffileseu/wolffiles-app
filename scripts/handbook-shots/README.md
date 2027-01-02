# Bilder für das Handbuch der Moderatoren

Nimmt alle Bilder in Deutsch, Französisch und Englisch neu auf: echte Seiten, erfundene Nutzer und Maps, nichts verlässt den Rechner.

Gebraucht werden PHP, Node 22, Chromium, MariaDB (nur das Programm `mariadbd`) und eine Schrift mit Emojis (`fonts-noto-color-emoji`).

```bash
npm run build
bash scripts/handbook-shots/run.sh                       # alles
bash scripts/handbook-shots/run.sh list reject-dialog    # nur diese Bilder
HANDBOOK_LANG=de bash scripts/handbook-shots/run.sh      # nur eine Sprache
```

- `list.mjs`: welche Seite, welche Schritte, was markiert wird. Die Reihenfolge der Markierungen ist die Nummer im Text. Zeigt eine Auswahl ins Leere oder auf etwas Verdecktes, bricht das Bild mit einer Meldung ab.
- `marks.js`: zeichnet Rahmen, Pfeile und Nummern.
- `seed.php`: die Demo-Daten. `levels.mjs` und `level.html`: die selbst gerechneten Level-Bilder.
- Die Demo-Datenbank liegt in `~/.cache/handbook-shots` (`HANDBOOK_RUN`) und hat mit der echten nichts zu tun. Den Ordner kannst du danach löschen.

Nach jeder Änderung an der Oberfläche die Bilder neu aufnehmen und **jedes ansehen**: Zeigt der Pfeil auf das Richtige, und passt die Nummer zum Text in `resources/handbook`?

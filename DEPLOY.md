# Deploy – Wolffiles CMS

## Ablauf im Alltag

1. Änderungen landen per Pull Request auf `main`.
2. Version in `config/app.php` und `CHANGELOG.md` erhöhen (Schema siehe `CHANGELOG.md`).
3. Auf GitHub ein **Release** `vX.Y.Z` veröffentlichen (Tag = Version).
4. GitHub Actions („Deploy on release“) verbindet sich per SSH mit dem Server und führt
   `scripts/deploy.sh vX.Y.Z` aus:
   - Wartungsmodus an
   - `git reset --hard vX.Y.Z`
   - `composer install --no-dev`, `npm ci && npm run build`
   - `php artisan migrate --force`
   - Caches neu aufbauen, Blade-Dateien übersetzen, wichtige Seiten vorwärmen, Queue-Worker und Tracker-Listener neu starten
   - Wartungsmodus aus, Health-Check auf `https://wolffiles.eu/up`
   - Sitemap neu bauen (`php artisan sitemap:build`)
   - **Bei einem Fehler: automatischer Rollback auf den vorherigen Stand**

Protokoll auf dem Server: `storage/logs/deploy.log`

Manuell (auf dem Server, als App-User, nicht als root):

```bash
cd /var/www/vhosts/wolffiles.eu/httpdocs/wolffiles-app
U=$(stat -c '%U' artisan)
sudo -u "$U" scripts/deploy.sh v1.1.0
```

## Einmalige Einrichtung

### 1. SSH für den App-User aktivieren
Plesk → Websites & Domains → wolffiles.eu → **Hosting & DNS → Hosting** (bzw. „Webhosting-Zugang“)
→ **SSH-Zugriff auf den Server: `/bin/bash`** (nicht „chrooted“, sonst fehlen git/php/composer).

### 2. Deploy-Schlüssel eintragen
Der öffentliche Schlüssel wird **auf `scripts/deploy.sh` beschränkt**: Mit ihm kann man nichts
anderes tun, als einen Release-Tag zu deployen.

Als root auf dem Server (`<PUBLIC_KEY>` = Inhalt von `wolffiles-deploy.pub`):

```bash
U=$(stat -c '%U' /var/www/vhosts/wolffiles.eu/httpdocs/wolffiles-app/artisan)
H=$(getent passwd "$U" | cut -d: -f6)
mkdir -p "$H/.ssh" && chmod 700 "$H/.ssh"
echo 'command="/var/www/vhosts/wolffiles.eu/httpdocs/wolffiles-app/scripts/deploy.sh",no-port-forwarding,no-X11-forwarding,no-agent-forwarding,no-pty <PUBLIC_KEY>' >> "$H/.ssh/authorized_keys"
chmod 600 "$H/.ssh/authorized_keys"
chown -R "$U":psacln "$H/.ssh"
echo "DEPLOY_USER = $U"
```

### 3. Neustart des Tracker-Listeners erlauben
Der Listener läuft als systemd-Dienst `wolffiles-tracker-listener.service`. Damit das
Deploy-Skript ihn neu starten darf (nur diesen einen Befehl), als root:

```bash
echo 'wolffiles.eu_lkiogmaiktl ALL=(root) NOPASSWD: /usr/bin/systemctl restart wolffiles-tracker-listener.service' > /etc/sudoers.d/wolffiles-deploy
chmod 440 /etc/sudoers.d/wolffiles-deploy
visudo -cf /etc/sudoers.d/wolffiles-deploy
```

### 4. GitHub-Secrets
Repository → Settings → Secrets and variables → Actions:

| Secret | Wert |
|---|---|
| `DEPLOY_HOST` | `138.201.36.184` (nicht wolffiles.eu – das läuft über Cloudflare) |
| `DEPLOY_USER` | App-User (Ausgabe von Schritt 2) |
| `DEPLOY_SSH_KEY` | privater Schlüssel `wolffiles-deploy` |
| `DEPLOY_KNOWN_HOSTS` | `ssh-keyscan -t ed25519 138.201.36.184` |

Fehlen die Secrets, überspringt der Workflow den Deploy mit einer Warnung.

## Einstellungen in `.env` (Produktion)

- `TRACKER_LISTEN_VERBOSE=false` – sonst ~200 Logzeilen pro Sekunde
- `LOG_DAILY_DAYS=7` – Anzahl der aufbewahrten Tages-Logs

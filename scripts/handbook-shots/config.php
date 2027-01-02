<?php

// Baut die Konfiguration der Demo-Instanz. Sie liegt als Cache-Datei außerhalb des Projekts (APP_CONFIG_CACHE),
// darum bleibt eine vorhandene .env unbeachtet und es kann nie die echte Datenbank oder der echte Speicher sein.
$root = dirname(__DIR__, 2);
$run = getenv('HANDBOOK_RUN') ?: exit("HANDBOOK_RUN fehlt\n");
$url = getenv('HANDBOOK_URL');

@unlink("{$run}/config-cache.php");
require "{$root}/vendor/autoload.php";
$app = require "{$root}/bootstrap/app.php";
$app->loadEnvironmentFrom('gibt-es-nicht');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'app.env' => 'local', 'app.debug' => true, 'app.url' => $url, 'app.key' => 'base64:'.base64_encode(hash('sha256', 'handbook-demo', true)),
    'app.timezone' => 'Europe/Berlin', 'app.admin_domain' => null, 'app.wayback_domain' => null,
    'database.default' => 'mysql',
    'database.connections.mysql' => ['unix_socket' => "{$run}/db.sock", 'host' => 'localhost', 'url' => null, 'database' => 'handbook', 'username' => get_current_user(), 'password' => ''] + config('database.connections.mysql'),
    // Kein Hetzner-Speicher: Dateien liegen im Arbeitsordner
    'filesystems.disks.s3' => ['driver' => 'local', 'root' => "{$run}/files", 'url' => "{$url}/demo-files", 'visibility' => 'public', 'serve' => true, 'throw' => true],
    'cache.default' => 'file', 'session.driver' => 'file', 'session.domain' => null, 'session.secure' => false, 'queue.default' => 'database', 'mail.default' => 'array', 'broadcasting.default' => 'log',
    'logging.default' => 'single',
    'services.clamav.enabled' => false, 'services.discord.webhook_url' => null, 'services.stopforumspam.enabled' => false,
    // Nur damit die Einstellungen erscheinen. Die Warteschlange arbeitet hier niemand ab, es geht nichts hinaus.
    'support.discord.bot_token' => 'demo', 'support.queue' => 'demo',
]);

file_put_contents("{$run}/config-cache.php", '<?php return '.var_export(config()->all(), true).';');
echo "Konfiguration geschrieben\n";

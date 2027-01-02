<?php

// Legt die Tabellen der Demo an. Manche alten Migrationen setzen den Stand der Live-Datenbank voraus
// (Index oder Spalte schon da): Auf einer leeren Datenbank wird das hier übersprungen und angezeigt.
use Illuminate\Database\Connection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\QueryException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';

Connection::resolverFor('mysql', fn (...$args) => new class(...$args) extends MySqlConnection
{
    public function statement($query, $bindings = [])
    {
        try {
            return parent::statement($query, $bindings);
        } catch (QueryException $e) {
            if (! in_array($e->errorInfo[1] ?? 0, [1050, 1054, 1060, 1061, 1072, 1091, 1146, 1553], true)) {
                throw $e;
            }
            if ($e->errorInfo[1] === 1054 && ($plain = preg_replace('/ after `\w+`/', '', $query)) !== $query) {
                return $this->statement($plain, $bindings);
            }
            fwrite(STDERR, 'übersprungen: '.($e->errorInfo[2] ?? '')."\n");

            return true;
        }
    }
});

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
str_ends_with((string) config('database.connections.mysql.unix_socket'), '/db.sock') || exit("Das ist nicht die Demo-Datenbank\n");
$code = $kernel->call('migrate', ['--force' => true]);
echo $code ? $kernel->output() : "Tabellen angelegt\n";
exit($code);

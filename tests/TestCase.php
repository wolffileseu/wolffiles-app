<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/** Für Tests, die Laravel brauchen. Ohne echte Datenbank: wer eine braucht, legt sich eine SQLite im Speicher an. */
abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'probe', 'cache.default' => 'array', 'logging.default' => 'null',
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]); // läuft auch ohne .env
    }
}

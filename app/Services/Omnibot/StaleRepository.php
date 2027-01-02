<?php

namespace App\Services\Omnibot;

use RuntimeException;

/** Auf GitHub steht inzwischen etwas anderes, als hier bekannt ist: erst abgleichen, dann neu entscheiden. */
class StaleRepository extends RuntimeException {}

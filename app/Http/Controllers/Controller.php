<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // Stellt $this->authorize() bereit (z.B. WikiController::restore)
    use AuthorizesRequests;
}

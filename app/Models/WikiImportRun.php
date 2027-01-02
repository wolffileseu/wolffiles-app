<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ein Lauf von wiki:import mit allem, was --undo braucht. */
class WikiImportRun extends Model
{
    protected $fillable = ['user_id', 'dir', 'snapshot', 'undone_at'];

    protected $casts = ['snapshot' => 'array', 'undone_at' => 'datetime'];
}

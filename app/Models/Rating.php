<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rating extends Model
{
    protected $fillable = ['user_id', 'file_id', 'rating'];

    public function user(): BelongsTo { return $this->belongsTo(User::class)->withTrashed(); }
    public function file(): BelongsTo { return $this->belongsTo(File::class); }
}

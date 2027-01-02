<?php

namespace App\Models\Concerns;

use App\Models\Reaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasReactions
{
    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactable');
    }

    /**
     * Für die Anzeige: [key => ['emoji','count','names','mine']] in fester Reihenfolge,
     * nur Reaktionen mit count > 0. Nutzt eager geladene reactions.user, falls vorhanden.
     */
    public function reactionSummary(?int $userId): array
    {
        $this->loadMissing('reactions.user:'.User::NAME_COLUMNS);
        $out = [];
        foreach (Reaction::TYPES as $key => $emoji) {
            $rows = $this->reactions->where('reaction', $key);
            if ($rows->isEmpty()) continue;
            $out[$key] = [
                'emoji' => $emoji,
                'count' => $rows->count(),
                'names' => $rows->take(15)->map(fn ($r) => $r->user?->display_name)->filter()->values()->all(),
                'mine' => $userId !== null && $rows->contains('user_id', $userId),
            ];
        }

        return $out;
    }
}

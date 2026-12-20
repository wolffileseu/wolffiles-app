<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\File;
use App\Models\Post;
use App\Models\Reaction;
use Illuminate\Http\Request;

class ReactionController extends Controller
{
    /** Reaktion an-/abschalten (JSON). Antwort: aktuelle Zusammenfassung. */
    public function toggle(Request $request, string $type, int $id)
    {
        $class = Reaction::REACTABLES[$type] ?? abort(404);
        $model = $class::findOrFail($id);

        // Nur Sichtbares: unveröffentlichte News und nicht freigegebene Kommentare nicht.
        if ($model instanceof Post) abort_unless($model->is_published, 404);
        if ($model instanceof Comment) abort_unless($model->is_approved, 404);
        if ($model instanceof File) abort_unless($model->status === 'approved', 404);

        $validated = $request->validate([
            'reaction' => 'required|string|in:' . implode(',', array_keys(Reaction::TYPES)),
        ]);

        $attrs = [
            'reactable_type' => $class,
            'reactable_id' => $model->getKey(),
            'user_id' => $request->user()->id,
            'reaction' => $validated['reaction'],
        ];

        if ($existing = Reaction::where($attrs)->first()) {
            $existing->delete();
        } else {
            Reaction::firstOrCreate($attrs);
        }

        $model->unsetRelation('reactions');

        return response()->json(['reactions' => $model->reactionSummary($request->user()->id)]);
    }
}

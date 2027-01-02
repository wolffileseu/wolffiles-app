<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Support\CampaignMaps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class CampaignCreatorController extends Controller
{
    public function index()
    {
        $count = Cache::remember('campaign_maps:count', 3600, fn () => CampaignMaps::query()->count());

        return view('frontend.tools.campaign-creator', [
            'tool' => [
                'stock' => $this->stock(),
                'types' => collect(File::MAP_TYPES)->except('sp')->map(fn ($icon, $type) => $icon.' '.__("messages.map_type_{$type}"))->all(),
                'urls' => [
                    'search' => route('tools.campaign-creator.search-maps', [], false),
                    'page' => route('files.show', '-slug-'),
                    'download' => route('files.download', '-slug-'),
                    'tool' => route('tools.campaign-creator'),
                ],
                't' => Arr::mapWithKeys(
                    array_filter(trans('messages'), fn ($key) => str_starts_with($key, 'cc_'), ARRAY_FILTER_USE_KEY),
                    fn ($text, $key) => [substr($key, 3) => $text]),
            ],
            'seo' => [
                'title' => __('messages.cc_seo_title'),
                'description' => __('messages.cc_seo_description', ['count' => $count]),
                'canonical' => route('tools.campaign-creator'),
            ],
        ]);
    }

    /** ?q=…&game=et&type=ctf sucht, ?names=a,b findet genaue Namen. */
    public function searchMaps(Request $request): JsonResponse
    {
        $in = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'names' => ['nullable', 'string', 'max:4000'],
            'game' => ['nullable', 'in:'.implode(',', array_keys(CampaignMaps::GAMES))],
            'type' => ['nullable', 'in:'.implode(',', array_keys(File::MAP_TYPES))],
        ]);
        $game = $in['game'] ?? 'et';

        if (isset($in['names'])) {
            $names = array_filter(array_map(trim(...), explode(',', $in['names'])), fn ($n) => $n !== '' && strlen($n) < 64);

            return response()->json(['found' => (object) CampaignMaps::byName($game, array_values($names))]);
        }

        return response()->json(CampaignMaps::search($game, trim($in['q'] ?? ''), $in['type'] ?? null));
    }

    /** Maps, die zum Spiel gehören. Bilder nur für ET: unter den Namen von RtCW liegen dort Bilder von Umbauten für ET. */
    private function stock(): array
    {
        return collect(CampaignMaps::STOCK)->map(fn ($maps, $game) => collect($maps)->map(fn ($m, $map) => [
            'map' => $map,
            'title' => $m[0],
            'modes' => $m[1],
            'thumb' => $game === 'et' && is_file(public_path("images/map-thumbs/{$map}.jpg")) ? asset("images/map-thumbs/{$map}.jpg") : null,
        ])->values())->all();
    }
}

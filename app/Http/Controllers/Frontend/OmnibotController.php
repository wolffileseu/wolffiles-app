<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\Omnibot\Catalog;
use App\Services\Omnibot\GitHub;
use App\Services\Omnibot\Library;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Wegpunkt-Sammlung für Omni-Bot: /tools/omni-bot */
class OmnibotController extends Controller
{
    private const PER_PAGE = 40;

    public function __construct(private Library $library, private Catalog $catalog) {}

    public function index(Request $request)
    {
        $game = Library::game($this->text($request, 'game'));
        $query = mb_substr($this->text($request, 'q'), 0, 80);
        $state = in_array($state = $this->text($request, 'state'), Library::STATES, true) ? $state : '';
        $sort = in_array($sort = $this->text($request, 'sort'), Catalog::SORTS, true) ? $sort : 'name';

        $found = $this->catalog->search($game, $query, $state ?: null, $sort);
        $pages = max(1, (int) ceil(count($found) / self::PER_PAGE));
        $page = min($pages, max(1, (int) $this->text($request, 'page')));
        $maps = new LengthAwarePaginator(array_slice($found, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($found), self::PER_PAGE, $page, ['path' => route('tools.omnibot')]);
        $maps->appends(array_filter(['game' => $game === 'et' ? '' : $game, 'q' => $query, 'state' => $state, 'sort' => $sort === 'name' ? '' : $sort], fn ($v) => $v !== ''));

        $data = [
            'maps' => $maps, 'game' => $game, 'query' => $query, 'state' => $state, 'sort' => $sort,
            'thumbs' => Catalog::thumbs(array_filter(array_map(fn ($m) => $m['site']['id'] ?? null, $maps->items()))),
        ];
        // Suche und Blättern holen nur die Liste nach
        if ($request->boolean('partial')) {
            return response()->view('frontend.tools.omnibot-list', $data)->header('X-Robots-Tag', 'noindex');
        }

        $index = $this->library->index($game);
        $counts = array_count_values(array_column($index['maps'], 'state'));
        $usable = count($index['maps']) - ($counts['broken'] ?? 0);
        $wanted = $this->catalog->wanted($game);

        return view('frontend.tools.omnibot', $data + [
            'counts' => $counts,
            'total' => count($index['maps']),
            'usable' => $usable,
            'games' => array_map(fn ($g) => count(array_filter($this->library->index($g)['maps'], fn ($m) => $m['state'] !== 'broken')), array_combine(Library::GAMES, Library::GAMES)),
            'wanted' => $wanted,
            'commit' => $index['commit'],
            'lastSync' => $index['last_sync'] ? \Carbon\Carbon::parse($index['last_sync']) : null,
            'repo' => 'https://github.com/'.GitHub::repo(),
            'seo' => [
                'og:title' => __('omnibot.seo_title_'.$game),
                'description' => $text = __('omnibot.seo_text_'.$game, ['count' => $usable]),
                'og:description' => $text,
                'og:url' => route('tools.omnibot', $game === 'et' ? [] : ['game' => $game]),
            ],
        ]);
    }

    public function download(Request $request, string $map)
    {
        $game = Library::game($this->text($request, 'game'));
        $entry = $this->library->find($game, $map);
        abort_if(! $entry || $entry['state'] === 'broken', 404);

        return $this->send($this->library->zip($game, [$entry]), "omnibot_{$game}_".preg_replace('/[^A-Za-z0-9_\-.]/', '_', $entry['label']).'.zip');
    }

    public function downloadAll(Request $request)
    {
        $game = Library::game($this->text($request, 'game'));
        $zip = $this->library->fullZip($game);
        abort_unless($zip !== null, 404);

        return response()->download($zip, "omnibot-{$game}-waypoints.zip", ['Content-Type' => 'application/zip']);
    }

    /** Mehrere Maps in einem Zip. Mit check=1 nur die Auskunft, zu welchen es Wegpunkte gibt. */
    public function selection(Request $request)
    {
        $game = Library::game($this->text($request, 'game'));
        $names = Catalog::parseList(mb_substr($this->text($request, 'maps'), 0, 50_000));
        $found = $missing = [];
        foreach ($names as $name) {
            $entry = $this->library->find($game, $name);
            $entry && $entry['state'] !== 'broken' ? $found[$name] = $entry : $missing[] = $name;
        }
        if ($request->boolean('check')) {
            return response()->json(['found' => array_map(fn ($m) => ['name' => $m['label'], 'state' => $m['state']], array_values($found)), 'missing' => $missing]);
        }
        if (! $found) {
            return redirect()->to(route('tools.omnibot', $game === 'et' ? [] : ['game' => $game]).'#selection')
                ->with('omnibot_error', __('omnibot.selection_none'))->withInput(['maps' => mb_substr($this->text($request, 'maps'), 0, 5000)]);
        }

        // Die Auskunft beim Zusammenklicken darf oft kommen, das Packen nicht
        abort_unless(app(RateLimiter::class)->attempt('omnibot-zip:'.$request->ip(), 20, fn () => true), 429);

        return $this->send($this->library->zip($game, array_values($found), $missing), "omnibot_{$game}_".count($found).'_maps.zip');
    }

    private function send(string $path, string $name)
    {
        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** Parameter als Text; Listen und kaputte Zeichen zählen wie leer. */
    private function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_scalar($value) && mb_check_encoding((string) $value, 'UTF-8') ? trim((string) $value) : '';
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Comment;
use App\Models\WikiArticle;
use App\Models\Tutorial;
use Carbon\Carbon;
use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\LuaScript;
use App\Models\Category;
use App\Support\FileSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;

class FileApiController extends Controller
{
    /** Was formatFile() je Datei braucht */
    private const LIST_WITH = ['category', 'user', 'screenshots', 'primaryScreenshot'];

    /** Nur diese Spalten: extracted_metadata & Co. sind groß und stehen nicht in der Antwort. */
    private const LIST_COLUMNS = [
        'files.id', 'files.title', 'files.slug', 'files.category_id', 'files.user_id', 'files.game', 'files.map_name', 'files.file_size',
        'files.download_count', 'files.average_rating', 'files.original_author', 'files.released', 'files.released_approx', 'files.objectives',
        'files.map_type', 'files.youtube_id', 'files.published_at', 'files.mod_compatibility', 'files.readme_content',
    ];

    public const SORTS = ['newest', 'oldest', 'downloads', 'rating', 'name_asc', 'name_desc', 'size_desc', 'size_asc', 'released_desc', 'released_asc'];

    /** Alle Dateien, mit Filtern, Sortierung und optionaler Suche; je Map die neueste Version. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'nullable|string|min:2|max:100',
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'limit' => 'nullable|integer|min:1|max:500',
        ] + self::filterRules());

        $text = $request->input('q');
        $hits = $this->filter(File::approved()->when($text, fn ($q) => $q->search($text)), $request);

        // Eine ältere Version führt zur neuesten, wie in den Listen der Website
        return $this->page($request, FileSearch::families($hits, $request->input('sort'), $text), (int) $request->input('limit', 10));
    }

    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => 'required|string|min:2|max:100']);

        return $this->index($request);
    }

    public function latest(Request $request): JsonResponse
    {
        return $this->page($request, $this->heads($request)->recent(), $this->limit($request, 10, 500));
    }

    public function random(Request $request): JsonResponse
    {
        $request->validate(self::filterRules());

        // Erst nur die Nummer würfeln: sonst sortiert die Datenbank alle Beschreibungen mit
        $id = $this->filter(File::approved(), $request)->inRandomOrder()->value('files.id');
        $file = $id ? File::with(self::LIST_WITH)->find($id) : null;

        if (!$file) {
            return response()->json(['error' => 'No files found'], 404);
        }

        return response()->json(['file' => $this->formatFile($file)]);
    }

    public function top(Request $request): JsonResponse
    {
        $period = $request->input('period', 'month');
        $query = $this->heads($request);

        if ($period === 'week') {
            $query->where('published_at', '>=', now()->subWeek());
        } elseif ($period === 'month') {
            $query->where('published_at', '>=', now()->subMonth());
        }

        return $this->page($request, $query->orderByDesc('download_count'), $this->limit($request, 10, 25), ['period' => $period]);
    }

    public function trending(Request $request): JsonResponse
    {
        return $this->page($request, $this->heads($request)->orderByDesc('trending_score'), $this->limit($request, 10, 25));
    }

    public function featured(): JsonResponse
    {
        $file = File::approved()
            ->where('is_featured', true)
            ->with(self::LIST_WITH)
            ->orderByDesc('updated_at')
            ->first();

        if (!$file) {
            return response()->json(['error' => 'No featured file'], 404);
        }

        return response()->json(['file' => $this->formatFile($file)]);
    }

    public function stats(): JsonResponse
    {
        return response()->json([
            'total_files' => File::approved()->count(),
            'total_downloads' => (int) File::sum('download_count'),
            'total_maps' => File::approved()->whereHas('category', fn ($q) => $q->where('name', 'like', '%Map%'))->count(),
            'total_users' => User::count(),
            'total_comments' => Comment::count(),
            'total_lua_scripts' => LuaScript::where('status', 'approved')->count(),
            'pending_files' => File::where('status', 'pending')->count(),
            'categories' => Category::where('type', 'file')->active()
                ->withCount('approvedFiles')
                ->get()
                ->map(fn ($c) => ['name' => $c->name, 'files' => $c->approved_files_count]),
        ]);
    }

    /**
     * Dateien zu einem BSP-Mapnamen (genau, Groß/klein egal) – z. B. für Tools, die zu einer
     * pk3 die Wolffiles-Seite suchen. Beliebteste zuerst.
     */
    public function byMap(string $mapName): JsonResponse
    {
        $name = strtolower(preg_replace('/\.bsp$/i', '', $mapName));
        $files = File::approved()->with(self::LIST_WITH)
            ->where(fn ($q) => $q->whereRaw('LOWER(map_name) = ?', [$name])
                ->orWhere('bsp_path', 'like', '%/' . str_replace(['%', '_'], ['\\%', '\\_'], $name) . '.bsp'))
            ->orderByDesc('download_count')->limit(10)->get(self::LIST_COLUMNS);

        return response()->json([
            'count' => $files->count(),
            'results' => $files->map(fn (File $file) => $this->formatFile($file)),
        ]);
    }

    /** Die API gibt Nummer und Slug aus, also geht beides. */
    public function show(string $file): JsonResponse
    {
        $file = File::where('slug', $file)->first()
            ?? (ctype_digit($file) ? File::find((int) $file) : null)
            ?? abort(404, 'File not found.');
        abort_unless($file->isApproved(), 404, 'File not found.');
        $file->load([...self::LIST_WITH, 'tags']);

        $data = $this->formatFile($file);
        $data['description'] = $file->description;
        $data['version'] = $file->version;
        $data['tags'] = $file->tags->pluck('name');
        $data['screenshots'] = $file->screenshots->map(fn ($s) => $s->url);

        // Alle Versionen derselben Map, neueste zuerst; family_id ist die Nummer der neuesten
        $versions = $file->familyVersions();
        $data['family_id'] = $versions->first()?->id;
        $data['versions'] = $versions->values()->map(fn (File $v, int $i) => [
            'id' => $v->id,
            'title' => $v->title,
            'slug' => $v->slug,
            'version' => $v->version,
            'is_newest' => $i === 0,
            'released' => $v->released,
            'released_approx' => $v->released_approx,
            'published_at' => $v->published_at?->toIso8601String(),
            'file_size' => $v->file_size_formatted,
            'download_count' => $v->download_count,
            'url' => route('files.show', $v),
            'download_url' => route('files.download', $v),
        ]);

        return response()->json($data);
    }

    public function wikiSearch(Request $request): JsonResponse
    {
        $request->validate(['q' => 'required|string|min:2|max:100']);

        $query = $request->input('q');
        $limit = $this->limit($request, 5, 20);

        $articles = WikiArticle::published()
            ->with(['category', 'user'])
            ->where(function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                  ->orWhere('content', 'like', "%{$query}%")
                  ->orWhere('excerpt', 'like', "%{$query}%");
            })
            ->limit($limit)
            ->get();

        return response()->json([
            'count' => $articles->count(),
            'results' => $articles->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'slug' => $a->slug,
                'excerpt' => Str::limit(strip_tags($a->excerpt ?? $a->content), 200),
                'category' => $a->category?->name,
                'author' => $a->user?->name,
                'view_count' => $a->view_count,
                'url' => route('wiki.show', $a->slug),
            ]),
        ]);
    }

    public function tutorialSearch(Request $request): JsonResponse
    {
        $request->validate(['q' => 'required|string|min:2|max:100']);

        $query = $request->input('q');
        $limit = $this->limit($request, 5, 20);

        $tutorials = Tutorial::published()
            ->with(['category', 'user'])
            ->where(function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                  ->orWhere('content', 'like', "%{$query}%")
                  ->orWhere('excerpt', 'like', "%{$query}%");
            })
            ->limit($limit)
            ->get();

        return response()->json([
            'count' => $tutorials->count(),
            'results' => $tutorials->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'slug' => $t->slug,
                'excerpt' => Str::limit(strip_tags($t->excerpt ?? $t->content), 200),
                'category' => $t->category?->name,
                'difficulty' => $t->difficulty,
                'estimated_minutes' => $t->estimated_minutes,
                'author' => $t->user?->name,
                'helpful_percentage' => $t->helpful_percentage,
                'view_count' => $t->view_count,
                'url' => route('tutorials.show', $t->slug),
            ]),
        ]);
    }

    /** Filter, die alle Dateilisten verstehen. */
    private static function filterRules(): array
    {
        return [
            'game' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:255',
            'type' => ['nullable', Rule::in(array_keys(File::MAP_TYPES))],
            'author' => 'nullable|string|max:100',
            'year' => 'nullable|digits:4',
            'video' => 'nullable|in:0,1,true,false',
            'offset' => 'nullable|integer|min:0|max:100000',
        ];
    }

    private function filter(Builder $query, Request $request): Builder
    {
        FileSearch::filters($query, $request); // type, year, video
        if ($game = $request->input('game')) {
            $query->where('game', $game);
        }
        if ($author = trim((string) $request->input('author'))) {
            $query->whereRaw("original_author LIKE ? ESCAPE '!'", ['%'.FileSearch::escape($author).'%']);
        }
        if ($slug = $request->input('category')) {
            // Eine Hauptkategorie meint auch ihre Unterkategorien
            $category = Category::where('slug', $slug)->first();
            $query->whereIn('category_id', $category ? $category->children()->pluck('id')->push($category->id) : []);
        }

        return $query;
    }

    /** Die neuesten Versionen mit den Filtern der Anfrage. */
    private function heads(Request $request): Builder
    {
        $request->validate(self::filterRules());

        return $this->filter(File::familyHeads(), $request);
    }

    /** Eine Seite der Liste; eine Zeile mehr lesen sagt, ob es weitergeht, ohne alles zu zählen. */
    private function page(Request $request, Builder $query, int $limit, array $extra = []): JsonResponse
    {
        $offset = (int) $request->input('offset', 0);
        $files = $query->orderByDesc('files.id')->select(self::LIST_COLUMNS)->with(self::LIST_WITH)
            ->offset($offset)->limit($limit + 1)->get();
        $more = $files->count() > $limit;
        $files = $files->take($limit);

        return response()->json($extra + [
            'count' => $files->count(),
            'results' => $files->map(fn (File $file) => $this->formatFile($file)),
            'meta' => ['count' => $files->count(), 'limit' => $limit, 'offset' => $offset, 'has_more' => $more],
        ]);
    }

    private function limit(Request $request, int $default, int $max): int
    {
        return max(1, min((int) $request->input('limit', $default), $max));
    }

    /**
     * Format file for API response
     */
    private function formatFile(File $file): array
    {
        return [
            'id' => $file->id,
            'title' => $file->title,
            'slug' => $file->slug,
            'category' => $file->category?->name,
            'game' => $file->game,
            'map_name' => $file->map_name,
            'file_size' => $file->file_size_formatted,
            'download_count' => $file->download_count,
            'average_rating' => $file->average_rating,
            'url' => route('files.show', $file),
            'download_url' => route('files.download', $file),
            'thumbnail' => $file->thumbnail_url ?? ($file->screenshots && $file->screenshots->first() ? Storage::disk('s3')->url($file->screenshots->first()->path) : null),
            'author' => $file->original_author ?? $file->user?->name,
            'original_author' => $file->original_author,
            'released' => $file->released,
            'released_approx' => $file->released_approx,
            'objectives' => $file->objectives,
            'map_type' => $file->map_type,
            'youtube_id' => $file->youtube_id,
            'uploader' => $file->user?->name,
            'published_at' => ($file->published_at ? Carbon::parse($file->published_at)->toIso8601String() : null),
            'mod_compatibility' => $file->mod_compatibility,
            'readme_content' => $file->readme_content,
        ];
    }
}
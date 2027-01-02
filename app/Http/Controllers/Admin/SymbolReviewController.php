<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\SymbolReview;
use App\Http\Controllers\Controller;
use App\Models\SymbolScanImage;
use App\Support\AdminUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Daten der Symbol-Prüfung (resources/js/symbol-review.js). Die Liste enthält nur Nummern, die Angaben zu einer Seite
 * kommen getrennt, die Bilder über eigene Adressen. Nichts davon darf öffentlich oder in einen gemeinsamen Cache.
 */
class SymbolReviewController extends Controller implements HasMiddleware
{
    private const STATUSES = ['pending', 'flagged', 'safe'];

    /** Bereiche der Punktzahl in Zehnteln, der letzte ist nach oben offen. */
    private const RANGES = [0, 8, 9, 10, 11, 12];

    public static function middleware(): array
    {
        return [
            new Middleware(function (Request $request, $next) {
                abort_unless(SymbolReview::canAccess(), 403);

                return $next($request);
            }),
        ];
    }

    /** Alle passenden Bilder als Stapel von Nummern, dazu der Fortschritt. */
    public function list(Request $request): JsonResponse
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'label' => ['nullable', 'string', 'max:100'],
            'range' => ['nullable', Rule::in(self::RANGES)],
            'q' => ['nullable', 'string', 'max:100'],
            'files' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'hint' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['score', 'score_asc', 'files', 'name', 'recent'])],
        ]);
        $sort = $f['sort'] ?? 'score';
        $count = '(select count(*) from symbol_scan_occurrences o where o.image_id = symbol_scan_images.id)';

        $rows = SymbolScanImage::query()->toBase()->select('id', 'group_id')->where('status', $f['status'] ?? 'pending')
            ->when($f['label'] ?? null, fn ($q, $label) => $q->where('label', $label))
            ->when(isset($f['range']), function ($q) use ($f) {
                [$from, $to] = self::bounds((int) $f['range']);
                $q->where('score', '>=', $from)->when($to, fn ($q) => $q->where('score', '<', $to));
            })
            ->when($f['files'] ?? null, fn ($q, $min) => $q->whereRaw("{$count} >= ?", [(int) $min]))
            ->when(trim($f['q'] ?? '') !== '', function ($q) use ($f) {
                $like = '%'.addcslashes(trim($f['q']), '%_\\').'%';
                $q->where(fn ($q) => $q->where('sample_path', 'like', $like)
                    ->orWhereIn('id', DB::table('symbol_scan_occurrences as o')->join('files as f', 'f.id', '=', 'o.file_id')->select('o.image_id')
                        ->where(fn ($q) => $q->where('f.title', 'like', $like)->orWhere('f.map_name', 'like', $like)->orWhere('f.file_name', 'like', $like)->orWhere('o.path', 'like', $like))));
            })
            // Offen: ein fast gleiches Bild ist schon entschieden. Entschieden: ein fast gleiches wurde anders entschieden.
            ->when($f['hint'] ?? false, fn ($q) => $q->whereExists(fn ($q) => $q->from('symbol_scan_images as t')
                ->whereColumn('t.group_id', 'symbol_scan_images.group_id')->whereColumn('t.status', '<>', 'symbol_scan_images.status')->where('t.status', '<>', 'pending')))
            ->when($sort === 'score', fn ($q) => $q->orderByDesc('score'))
            ->when($sort === 'score_asc', fn ($q) => $q->orderBy('score'))
            ->when($sort === 'files', fn ($q) => $q->orderByRaw("{$count} desc"))
            ->when($sort === 'name', fn ($q) => $q->orderBy('sample_path'))
            ->when($sort === 'recent', fn ($q) => $q->orderByDesc('reviewed_at'))
            ->orderBy('id')->get();

        $stacks = [];
        foreach ($rows as $row) {
            $stacks[$row->group_id ?? $row->id][] = (int) $row->id;
        }

        return $this->json([
            'stacks' => array_values($stacks),
            'labels' => SymbolScanImage::query()->whereNotNull('label')->distinct()->orderBy('label')->pluck('label'),
            'ranges' => $this->ranges(),
            'stats' => $this->stats(),
        ]);
    }

    /** Angaben zu den Bildern einer Seite. */
    public function items(Request $request): JsonResponse
    {
        return $this->json(['items' => $this->describe($this->ids($request))]);
    }

    /** Dateien, in denen die Bilder vorkommen. */
    public function files(Request $request): JsonResponse
    {
        $query = DB::table('symbol_scan_occurrences as o')->join('files as f', 'f.id', '=', 'o.file_id')->whereIn('o.image_id', $this->ids($request));
        $files = (clone $query)->groupBy('f.id', 'f.title', 'f.slug', 'f.game', 'f.has_historical_symbols', 'f.status', 'f.deleted_at')->orderBy('f.title')->orderBy('f.id')->limit(300)
            ->get(['f.id', 'f.title', 'f.slug', 'f.game', 'f.has_historical_symbols', 'f.status', 'f.deleted_at', DB::raw('min(o.path) as path')]);

        return $this->json([
            'total' => $query->distinct()->count('f.id'),
            'files' => $files->map(fn ($f) => [
                'title' => $f->title,
                'game' => $f->game,
                'path' => $f->path,
                'marked' => (bool) $f->has_historical_symbols,
                // Nur was online ist, hat eine Seite
                'url' => $f->status === 'approved' && ! $f->deleted_at ? AdminUrl::website(route('files.show', $f->slug, false)) : null,
            ]),
        ]);
    }

    /**
     * Entscheidungen speichern: [[Nummer, bisheriger Stand, neuer Stand], …] in der Reihenfolge der Klicks.
     * Steht das Bild inzwischen auf etwas anderem, hat jemand anders entschieden: dann bleibt das und kommt zurück.
     * Dieselben Entscheidungen dürfen mehrfach und in anderer Reihenfolge ankommen: Der Browser wiederholt sie nach einem
     * Fehler und schickt beim Verlassen der Seite alles Offene noch einmal. Ein eigener Zwischenstand ist deshalb kein Streit.
     */
    public function decide(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user' => ['required', 'integer'],
            'changes' => ['required', 'array', 'max:3000'],
        ]);
        // Von Hand geprüft: die Regeln für jeden Eintrag einzeln dauern bei ganzen Seiten zu lange
        foreach ($data['changes'] as $c) {
            abort_unless(is_array($c) && array_keys($c) === [0, 1, 2] && is_int($c[0]) && $c[0] > 0
                && in_array($c[1], self::STATUSES, true) && in_array($c[2], self::STATUSES, true), 422);
        }
        // Inzwischen ist jemand anders angemeldet: nicht unter falschem Namen speichern
        abort_if((int) $data['user'] !== (int) $request->user()->id, 401);

        $ids = array_values(array_unique(array_column($data['changes'], 0)));
        sort($ids);

        // Je Bild: wovon die Klicks ausgingen, was dazwischen lag und was am Ende gelten soll
        $steps = [];
        foreach ($data['changes'] as [$id, $from, $to]) {
            $steps[$id] ??= [$from];
            $steps[$id][] = $to;
        }

        [$conflicts, $saved] = DB::transaction(function () use ($steps, $ids, $request) {
            $images = SymbolScanImage::query()->toBase()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id', 'status', 'reviewed_by']);
            $before = $images->pluck('status', 'id')->all();
            $after = $before;
            $conflicts = [];
            foreach ($images as $image) {
                $mine = $image->status === 'pending' || (int) $image->reviewed_by === (int) $request->user()->id;
                $last = end($steps[$image->id]);
                if ($image->status === $steps[$image->id][0] || ($mine && in_array($image->status, $steps[$image->id], true))) {
                    $after[$image->id] = $last;
                } elseif ($image->status !== $last) {
                    $conflicts[] = $image->id;
                }
            }
            foreach (self::STATUSES as $status) {
                $changed = array_keys(array_filter($after, fn ($now, $id) => $now === $status && $before[$id] !== $status, ARRAY_FILTER_USE_BOTH));
                if ($changed) {
                    SymbolScanImage::whereIn('id', $changed)->update([
                        'status' => $status,
                        'reviewed_by' => $status === 'pending' ? null : $request->user()->id,
                        'reviewed_at' => $status === 'pending' ? null : now(),
                    ]);
                }
            }

            return [$conflicts, count(array_diff_assoc($after, $before))];
        }, 3);

        // Auch für unveränderte Bilder: brach der erste Versuch hier ab, holt die Wiederholung es nach
        SymbolScanImage::syncFileFlags(DB::table('symbol_scan_occurrences')->whereIn('image_id', $ids)->distinct()->pluck('file_id')->all());

        return $this->json(['conflicts' => $conflicts ? $this->describe($conflicts) : [], 'saved' => $saved, 'stats' => $this->stats()]);
    }

    /** Vorschaubild oder großes Bild. Nur der Browser selbst darf es behalten; die Adresse ändert sich mit dem Bild (?v=). */
    public function image(string $size, int $id): Response
    {
        $img = SymbolScanImage::query()->whereKey($id)->first($size === 'thumb' ? ['id', 'thumb'] : ['id', 'preview', 'thumb']);
        $data = $img?->preview ?: $img?->thumb;
        abort_unless((bool) $data, 404);

        return response($data, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=604800, immutable',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        $request->validate(['ids' => ['nullable', 'string', 'max:20000', 'regex:/^\d{1,18}(,\d{1,18})*$/']]);

        return $request->filled('ids') ? array_map('intval', explode(',', $request->query('ids'))) : [];
    }

    private function describe(array $ids): array
    {
        $images = DB::table('symbol_scan_images as i')->leftJoin('users as u', 'u.id', '=', 'i.reviewed_by')->whereIn('i.id', $ids)
            ->get(['i.id', 'i.group_id', 'i.fingerprint', 'i.sample_path', 'i.score', 'i.geo_score', 'i.clip_score', 'i.label', 'i.source', 'i.status', 'i.reviewed_at', 'u.name',
                DB::raw('length(i.thumb) + coalesce(length(i.preview), 0) as bytes')]);
        $files = DB::table('symbol_scan_occurrences')->whereIn('image_id', $ids)->get(['image_id', 'file_id'])->groupBy('image_id');
        $twins = DB::table('symbol_scan_images')->whereIn('group_id', $images->pluck('group_id')->filter()->unique())->where('status', '<>', 'pending')
            ->orderBy('id')->get(['id', 'group_id', 'status', 'fingerprint'])->groupBy('group_id');

        return $images->map(fn ($i) => [
            'id' => (int) $i->id,
            // Der Browser behält Bilder eine Woche: liefert der Scanner ein anderes, muss sich die Adresse ändern
            'v' => substr(md5($i->fingerprint.$i->bytes), 0, 8),
            'path' => $i->sample_path,
            'score' => round($i->score, 2),
            'geo' => round($i->geo_score, 2),
            'clip' => round($i->clip_score, 2),
            'label' => $i->label,
            'by_name' => $i->source === 'name',
            'status' => $i->status,
            'by' => $i->name,
            'at' => $i->reviewed_at ? Carbon::parse($i->reviewed_at)->toIso8601String() : null,
            'files' => ($files[$i->id] ?? collect())->pluck('file_id')->map(fn ($id) => (int) $id)->all(),
            // Je abweichender Entscheidung ein fast gleiches Bild als Hinweis
            'twins' => ($twins[$i->group_id] ?? collect())->where('status', '<>', $i->status)->groupBy('status')
                ->map(fn ($t) => ['id' => (int) $t[0]->id, 'v' => substr((string) $t[0]->fingerprint, 0, 8), 'status' => $t[0]->status, 'count' => $t->count()])->values()->all(),
        ])->all();
    }

    private function stats(): array
    {
        $today = DB::table('symbol_scan_images')->where('reviewed_at', '>=', today())->groupBy('reviewed_by')->selectRaw('reviewed_by, count(*) c')->pluck('c', 'reviewed_by');

        return [
            'counts' => array_map('intval', SymbolScanImage::query()->toBase()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all()) + array_fill_keys(self::STATUSES, 0),
            'today' => (int) $today->sum(),
            'mine' => (int) ($today[auth()->id()] ?? 0),
            'files' => DB::table('files')->where('has_historical_symbols', true)->count(),
        ];
    }

    /** Je Bereich der Punktzahl: wie viele Bilder es gibt und wie die bisherigen Entscheidungen ausfielen. */
    private function ranges(): array
    {
        $case = 'case';
        foreach (array_reverse(self::RANGES) as $range) {
            $case .= ' when score >= '.self::bounds($range)[0]." then {$range}";
        }
        $found = [];
        foreach (DB::table('symbol_scan_images')->selectRaw("{$case} end as r, status, count(*) c")->groupBy('r', 'status')->get() as $row) {
            $found[(int) $row->r][$row->status] = (int) $row->c;
        }
        ksort($found);

        return array_map(fn ($range, $n) => ['range' => $range, 'from' => self::bounds($range)[0], 'to' => self::bounds($range)[1]] + $n + array_fill_keys(self::STATUSES, 0),
            array_keys($found), $found);
    }

    /** @return array{float, float|null} */
    private static function bounds(int $range): array
    {
        $next = self::RANGES[array_search($range, self::RANGES, true) + 1] ?? null;

        return [$range / 10, $next === null ? null : $next / 10];
    }

    /** Der Schlüssel gegen fremde Formulare kommt mit: nach einer neuen Anmeldung gilt der alte nicht mehr. */
    private function json(array $data): JsonResponse
    {
        return response()->json($data + ['token' => csrf_token()], 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}

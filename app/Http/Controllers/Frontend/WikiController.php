<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\WikiArticle;
use App\Models\WikiArticleTranslation;
use App\Models\WikiCategory;
use App\Models\WikiEdit;
use App\Models\WikiRedirect;
use App\Models\WikiRevision;
use App\Models\WikiTalkMessage;
use App\Models\WikiTalkThread;
use App\Services\StaffDm;
use App\Services\Wiki\HtmlToWikitext;
use App\Services\Wiki\WikiHtml;
use App\Services\Wiki\WikitextDiff;
use App\Support\RelatedFiles;
use App\Support\StructuredData;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WikiController extends Controller
{
    public function index(Request $request)
    {
        // Das Suchfeld in der Seitenleiste schickt q, das auf der Liste früher search
        $search = trim((string) ($request->input('q') ?? $request->input('search')));
        $tag = trim((string) $request->input('tag'));
        $category = filled($request->input('category')) ? WikiCategory::where('slug', (string) $request->input('category'))->where('is_active', true)->firstOrFail() : null;

        // MediaWiki-Style: /wiki führt zur Hauptseite, wenn es eine gibt
        if (! $request->hasAny(['q', 'search', 'category', 'tag', 'sort'])) {
            $pages = WikiArticle::published()->whereIn('slug', ['main-page', 'hauptseite', 'home'])->pluck('slug');
            if ($home = collect(['main-page', 'hauptseite', 'home'])->intersect($pages)->first()) {
                return redirect()->route('wiki.show', $home);
            }
        }
        if ($search === '' && $tag === '' && ! $category) {
            return $this->categories();
        }

        $query = WikiArticle::published()->forList()
            ->when($category, fn ($q) => $q->inCategory($category->id))
            ->when($tag !== '', fn ($q) => $q->whereJsonContains('tags', $tag))
            ->when($search !== '', fn ($q) => $q->search($search));

        // Eine Kategorie steht ganz auf einer Seite, von A bis Z; Suche und Schlagwort seitenweise
        $groups = $category && $search === '' && $tag === '' ? $this->byLetter($query->get()) : null;
        $articles = $groups ? null : $query->orderByDesc('updated_at')->paginate(20)->withQueryString();

        return view('frontend.wiki.index', compact('articles', 'groups', 'category', 'search', 'tag'));
    }

    /** Special:Categories — alle Kategorien mit Einleitung und den meistgelesenen Artikeln. */
    public function categories()
    {
        $categories = WikiCategory::withCounts()->where('article_count', '>', 0)
            ->each(fn ($c) => $c->setRelation('top', WikiArticle::published()->forList()->inCategory($c->id)->orderByDesc('view_count')->limit(6)->get()));

        return view('frontend.wiki.special.categories', compact('categories'));
    }

    /** Nach dem Titel in der Sprache des Besuchers sortiert und nach Anfangsbuchstaben gruppiert. */
    private function byLetter(Collection $articles): Collection
    {
        $key = fn ($a) => Str::lower(Str::ascii(ltrim($a->localizedTitle(), '„“"\'([')));

        return $articles->sortBy($key, SORT_NATURAL)->groupBy(function ($a) use ($key) {
            $first = Str::upper(substr($key($a), 0, 1));

            return ctype_alpha($first) ? $first : '#';
        });
    }

    public function show(string $slug)
    {
        $article = WikiArticle::where('slug', $slug)->published()->with(['category', 'user', 'translations.editor', 'categoriesM2M'])->first();
        if (! $article) {
            // Umbenannt: die alte Adresse führt weiter
            $target = WikiRedirect::where('namespace', 'main')->where('from_slug', $slug)->first()?->target;
            if ($target?->status === 'published' && $target->published_at) {
                return redirect()->route('wiki.show', ['slug' => $target->slug] + request()->only(['lang', 'locale']), 301);
            }

            return $this->missing($slug);
        }
        // Ohne Model-Events, und ohne updated_at anzufassen: Lesen ist keine Bearbeitung
        WikiArticle::whereKey($article->id)->toBase()->increment('view_count');

        $text = $article->textFor();
        $related = $article->wiki_category_id
            ? WikiArticle::published()->main()->forList()->where('wiki_category_id', $article->wiki_category_id)
                ->where('id', '!=', $article->id)->orderByDesc('view_count')->limit(6)->get()
            : collect();

        return view('frontend.wiki.show', [
            'article' => $article,
            'text' => $text,
            'bodyHtml' => WikiHtml::present($text->html(), $text->locale, auth()->user()?->can('update', $article) ? $article : null),
            'related' => $related,
            'files' => RelatedFiles::forArticle($article),
            'seo' => $this->seo($article, $text),
        ]);
    }

    private function seo(WikiArticle $article, WikiArticleTranslation $text): array
    {
        $url = fn (string $locale) => route('wiki.show', ['slug' => $article->slug, 'lang' => $locale]);
        $locales = $article->availableLocales();
        $description = Str::limit($text->summary(), 158, '…', true);
        $category = $article->category;

        return [
            'title' => __('seo.wiki_title', ['title' => $text->title]),
            'description' => $description,
            'og:type' => 'article',
            'breadcrumbs' => array_values(array_filter([
                [__('site.wiki'), route('wiki.special.categories')],
                $category ? [$category->localized_name, route('wiki.index', ['category' => $category->slug])] : null,
                [$text->title, route('wiki.show', $article->slug)],
            ])),
            'schema' => [StructuredData::wiki($article, $text, $description, route('wiki.show', $article->slug))],
            // Mit ?lang= steht jede Sprache für sich; eine nicht übersetzte zeigt auf die gelesene Fassung
            'canonical' => request()->has('lang') ? $url($text->locale) : route('wiki.show', $article->slug),
            'alternates' => count($locales) > 1
                ? collect($locales)->mapWithKeys(fn ($l) => [$l => $url($l)])->put('x-default', route('wiki.show', $article->slug))->all()
                : [],
        ];
    }

    private function missing(string $slug)
    {
        $name = Str::limit(str_replace('-', ' ', $slug), 80);

        $similar = WikiArticle::published()->forList()->search($name)->limit(8)->get();

        return response()->view('frontend.wiki.missing', [
            'name' => $name,
            'similar' => $similar->isNotEmpty() ? $similar : WikiArticle::published()->forList()->orderByDesc('view_count')->limit(6)->get(),
        ], 404);
    }

    /** Verlauf und Diskussion: nur, was online ist, sonst für das Team und den Verfasser. */
    private function visible(string $slug): WikiArticle
    {
        $article = WikiArticle::where('slug', $slug)->with('translations')->firstOrFail();
        $this->abortIfHidden($article);

        return $article;
    }

    private function abortIfHidden(WikiArticle $article): void
    {
        $online = $article->status === 'published' && $article->published_at;
        abort_unless($online || (auth()->check() && (auth()->id() === (int) $article->user_id || auth()->user()->can('update', $article))), 404);
    }

    public function create(Request $request)
    {
        return view('frontend.wiki.edit', ['wikiArticle' => null, 'categories' => $this->categoryChoice(), 'locale' => $this->formLocale($request),
            'title' => Str::limit((string) $request->query('title'), 200, ''), 'text' => '', 'category' => null, 'waiting' => false]);
    }

    private function categoryChoice()
    {
        return WikiCategory::where('is_active', true)->orderBy('sort_order')->get();
    }

    /** Sprache, in der geschrieben wird: gewählte, sonst die der Seite, sonst Englisch */
    private function formLocale(Request $request, ?WikiArticle $article = null): string
    {
        $wanted = $request->query('text') ?? app()->getLocale();
        $allowed = $article ? $article->availableLocales() : WikiArticle::LOCALES;

        return in_array($wanted, $request->query('text') ? WikiArticle::LOCALES : $allowed, true) ? $wanted : ($article?->textFor()->locale ?? 'en');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:200000',
            'locale' => ['nullable', Rule::in(WikiArticle::LOCALES)],
            'wiki_category_id' => 'required|exists:wiki_categories,id',
            'tags' => 'nullable|string|max:500',
            'change_summary' => 'nullable|string|max:255',
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        // Eingaben sind immer Wikitext; das HTML erzeugt allein der Parser
        WikiRevision::as(auth()->id(), 'Initial version', fn () => WikiArticle::create([
            'title' => $data['title'],
            'locale' => $data['locale'] ?? $this->formLocale($request),
            'wikitext' => $data['content'],
            'wiki_category_id' => $data['wiki_category_id'],
            'user_id' => auth()->id(),
            'tags' => filled($data['tags'] ?? null) ? array_values(array_filter(array_map('trim', explode(',', $data['tags'])))) : null,
            'status' => 'pending',
        ]));

        return redirect()->route('wiki.index')->with('success', __('messages.wiki_submitted'));
        // Note: ActivityLogger::wikiSubmit() available for use
    }

    public function edit(Request $request, WikiArticle $wikiArticle)
    {
        abort_if($wikiArticle->is_locked, 403, __('site.this_article_is_locked'));
        $this->abortIfHidden($wikiArticle);

        $locale = $this->formLocale($request, $wikiArticle);
        $waiting = $wikiArticle->pendingEdits()->where('user_id', auth()->id())->where('locale', $locale)->first();
        $text = $waiting ?? $wikiArticle->translation($locale);

        return view('frontend.wiki.edit', ['wikiArticle' => $wikiArticle, 'categories' => $this->categoryChoice(), 'locale' => $locale,
            'title' => $text?->title ?? '', 'text' => $text?->wikitext ?? '', 'category' => $waiting?->wiki_category_id ?? $wikiArticle->wiki_category_id, 'waiting' => (bool) $waiting]);
    }

    public function update(Request $request, WikiArticle $wikiArticle, StaffDm $staff)
    {
        abort_if($wikiArticle->is_locked, 403);
        $this->abortIfHidden($wikiArticle);
        $data = $this->validated($request);
        $locale = $data['locale'] ?? $this->formLocale($request, $wikiArticle);

        if ($wikiArticle->status !== 'published') {
            // Noch nie online: der eigene Entwurf ändert sich direkt
            WikiRevision::as(auth()->id(), $data['change_summary'] ?? null, function () use ($wikiArticle, $data, $locale) {
                $wikiArticle->update(['wiki_category_id' => $data['wiki_category_id'], 'status' => 'pending']);
                $wikiArticle->writeText($locale, ['title' => $data['title'], 'wikitext' => $data['content']]);
            });

            return redirect()->route('wiki.index')->with('success', __('messages.wiki_updated'));
        }

        // Der freigegebene Text bleibt online, bis jemand vom Team die Änderung übernimmt.
        // Solange schon etwas wartet, gibt es keine weitere Meldung.
        $first = ! $wikiArticle->pendingEdits()->exists();
        WikiEdit::updateOrCreate(
            ['wiki_article_id' => $wikiArticle->id, 'user_id' => auth()->id(), 'locale' => $locale, 'status' => 'pending'],
            ['title' => $data['title'], 'wikitext' => $data['content'], 'wiki_category_id' => $data['wiki_category_id'], 'change_summary' => $data['change_summary'] ?? null],
        );
        if ($first) {
            $staff->capture($wikiArticle);
        }

        return redirect()->route('wiki.show', $wikiArticle->slug)->with('success', __('wiki.edit_waiting'));
    }

    public function history(string $slug)
    {
        $article = $this->visible($slug);
        $revisions = $article->revisions()->with('user')->paginate(50);
        return view('frontend.wiki.history', ['article' => $article, 'revisions' => $revisions]);
    }

    public function diff(string $slug, int $rev1, int $rev2)
    {
        $article = $this->visible($slug);
        $left = $article->revisions()->where('revision_number', $rev1)->firstOrFail();
        $right = $article->revisions()->where('revision_number', $rev2)->firstOrFail();

        // immer chronologisch: kleinere Rev links
        if ($left->revision_number > $right->revision_number) {
            [$left, $right] = [$right, $left];
        }

        // Alte Revisionen kennen nur das HTML; dann beide Seiten so vergleichen
        $field = $left->wikitext !== null && $right->wikitext !== null ? 'wikitext' : 'content';
        $diff = new WikitextDiff();
        $diffHtml = $diff->renderSideBySide((string) $left->$field, (string) $right->$field);
        $stats = $diff->stats((string) $left->$field, (string) $right->$field);

        return view('frontend.wiki.diff', compact('article', 'left', 'right', 'diffHtml', 'stats'));
    }

    public function restore(string $slug, int $rev)
    {
        $article = WikiArticle::where('slug', $slug)->firstOrFail();
        $this->authorize('update', $article);

        $revision = $article->revisions()->where('revision_number', $rev)->firstOrFail();
        WikiRevision::as(auth()->id(), "Wiederhergestellt aus Revision #{$rev}", fn () => $article->writeText($revision->locale ?? $article->locale, [
            'title' => $revision->title,
            'wikitext' => $revision->wikitext ?? (new HtmlToWikitext)->convert((string) $revision->content),
        ]));

        return redirect()->route('wiki.show', $article->slug)
            ->with('success', __('site.article_restored', ['n' => $rev]));
    }

    /**
     * Special:Recent Changes — letzte Edits chronologisch.
     */
    public function recentChanges(Request $request)
    {
        $days  = min(3650, max(1, (int) $request->input('days', 30)));
        $limit = min(500, max(10, (int) $request->input('limit', 100)));

        $revisions = WikiRevision::select(['id', 'wiki_article_id', 'user_id', 'locale', 'title', 'change_summary', 'revision_number', 'created_at'])
            ->with(['article' => fn ($q) => $q->forList(), 'user'])
            ->whereHas('article', fn ($q) => $q->published())
            ->where('created_at', '>=', now()->subDays($days))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return view('frontend.wiki.special.recent', compact('revisions', 'days', 'limit'));
    }

    /**
     * Special:Random — redirect zu zufälligem published Artikel.
     */
    public function randomPage()
    {
        $article = WikiArticle::published()
            ->where('namespace', 'main')
            ->where('is_redirect', false)
            ->inRandomOrder()
            ->first();

        if (!$article) {
            return redirect()->route('wiki.special.all')
                ->with('info', __('site.there_are_no_articles_yet'));
        }

        return redirect()->route('wiki.show', $article->slug);
    }

    /**
     * Special:AllPages — alphabetisch sortierte Liste aller published Artikel.
     */
    public function allPages(Request $request)
    {
        $namespace = $request->input('ns', 'main');
        $startsWith = $request->input('from', '');

        // Sortiert wird nach dem übersetzten Titel, deshalb hier statt in der Datenbank
        $groups = $this->byLetter(WikiArticle::published()->forList()->where('namespace', $namespace)->get());
        $letters = $groups->keys();
        $total = $groups->flatten(1)->count();
        if ($startsWith !== '') {
            $groups = $groups->only([Str::upper($startsWith)]);
        }

        return view('frontend.wiki.special.all', compact('groups', 'namespace', 'startsWith', 'letters', 'total'));
    }

    /**
     * Special:WhatLinksHere — alle Artikel die auf $slug verlinken.
     */
    public function whatLinksHere(string $slug)
    {
        $article = $this->visible($slug);

        $incoming = WikiArticle::published()->forList()
            ->whereIn('id', $article->incomingLinks()->select('from_article_id'))
            ->orderBy('title')->paginate(100);

        $redirects = $article->redirectsHere()->get();

        return view('frontend.wiki.special.whatlinkshere', compact('article', 'incoming', 'redirects'));
    }

    // ============= TALK-PAGES =============

    public function talk(string $slug)
    {
        $article = $this->visible($slug);
        $threads = $article->talkThreads()
            ->with(['creator', 'messages.user'])
            ->paginate(30);
        return view('frontend.wiki.talk', compact('article', 'threads'));
    }

    public function newThreadForm(string $slug)
    {
        $article = $this->visible($slug);
        return view('frontend.wiki.talk-new', compact('article'));
    }

    public function storeThread(Request $request, string $slug)
    {
        $article = $this->visible($slug);
        $data = $request->validate([
            'title'    => 'required|string|max:255',
            'wikitext' => 'required|string|max:50000',
        ]);

        $thread = WikiTalkThread::create([
            'wiki_article_id' => $article->id,
            'title'           => $data['title'],
            'created_by'      => auth()->id(),
            'last_reply_at'   => now(),
        ]);

        WikiTalkMessage::create([
            'wiki_talk_thread_id' => $thread->id,
            'user_id'             => auth()->id(),
            'wikitext'            => $data['wikitext'],
        ]);

        return redirect()->route('wiki.talk', $article->slug)
            ->with('success', __('site.discussion_started'));
    }

    public function reply(Request $request, string $slug, int $thread)
    {
        $article = $this->visible($slug);
        $threadModel = WikiTalkThread::where('wiki_article_id', $article->id)->findOrFail($thread);
        $data = $request->validate([
            'wikitext'    => 'required|string|max:50000',
            'reply_to_id' => ['nullable', 'integer', Rule::exists('wiki_talk_messages', 'id')->where('wiki_talk_thread_id', $threadModel->id)],
        ]);

        WikiTalkMessage::create([
            'wiki_talk_thread_id' => $threadModel->id,
            'user_id'             => auth()->id(),
            'wikitext'            => $data['wikitext'],
            'reply_to_id'         => $data['reply_to_id'] ?? null,
        ]);

        $threadModel->update(['last_reply_at' => now()]);

        return redirect()->to(route('wiki.talk', $article->slug) . '#thread-' . $threadModel->id);
    }

    public function toggleResolve(string $slug, int $thread)
    {
        $threadModel = WikiTalkThread::whereHas('article', fn($q) => $q->where('slug', $slug))
                                                  ->findOrFail($thread);
        if (!auth()->user()->hasRole('admin') && auth()->id() !== $threadModel->created_by) {
            abort(403);
        }
        $threadModel->update(['is_resolved' => !$threadModel->is_resolved]);
        return back();
    }

    public function togglePin(string $slug, int $thread)
    {
        $this->ensureAdmin();
        $threadModel = WikiTalkThread::whereHas('article', fn($q) => $q->where('slug', $slug))
                                                  ->findOrFail($thread);
        $threadModel->update(['is_pinned' => !$threadModel->is_pinned]);
        return back();
    }

    public function deleteThread(string $slug, int $thread)
    {
        $this->ensureAdmin();
        $threadModel = WikiTalkThread::whereHas('article', fn($q) => $q->where('slug', $slug))
                                                  ->findOrFail($thread);
        $threadModel->delete();
        return redirect()->route('wiki.talk', $slug)->with('success', __('site.discussion_deleted'));
    }

    public function deleteMessage(string $slug, int $message)
    {
        $this->ensureAdmin();
        $msg = WikiTalkMessage::findOrFail($message);
        $msg->delete();
        return back();
    }

    private function ensureAdmin(): void
    {
        if (!auth()->check() || !auth()->user()->hasRole('admin')) {
            abort(403, 'Admin only.');
        }
    }

}

<?php

namespace App\Support;

use App\Models\File;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiArticleTranslation;
use App\Services\SeoService;
use DateTimeInterface;
use Illuminate\Support\Str;

/** Strukturierte Daten (schema.org) als Arrays. Es steht nur darin, was auch auf der Seite steht und stimmt; Unbekanntes fehlt. */
class StructuredData
{
    /** Arten, die ein Programm oder ein Teil davon sind; Maps, Skins, Sounds und Filme sind Mediendateien (CreativeWork darf bei Google keine Sterne tragen). */
    private const SOFTWARE = ['mod', 'bots', 'lua', 'tool', 'patch', 'script', 'full', 'hud', 'server'];

    /** Für <script type="application/ld+json">: < und > maskiert, sonst beendet ein Titel mit </script> den Block. */
    public static function json(array $data): string
    {
        return (string) json_encode(['@context' => 'https://schema.org'] + $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            'name' => 'Wolffiles.eu',
            'url' => SeoService::absolute('/'),
            'description' => __('seo.home_text'),
            'inLanguage' => Locales::site(),
            'publisher' => self::publisher(),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => SeoService::absolute(route('files.index')).'?search={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    private static function publisher(): array
    {
        return ['@type' => 'Organization', 'name' => 'Wolffiles.eu', 'url' => SeoService::absolute('/'), 'logo' => SeoService::absolute('/images/wolffiles_logo.png')];
    }

    /** @param list<array{string, string}> $crumbs Name und Adresse, die aktuelle Seite zuletzt */
    public static function breadcrumbs(array $crumbs): ?array
    {
        if (count($crumbs) < 2) {
            return null;
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn ($crumb, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'name' => $crumb[0], 'item' => SeoService::absolute($crumb[1]),
        ], $crumbs, array_keys($crumbs))];
    }

    /** @return list<array> Die Datei und, wenn es eins gibt, ihr Video */
    public static function file(File $file, string $description): array
    {
        $url = SeoService::absolute(route('files.show', $file));
        $software = in_array(FileSeo::kind($file), self::SOFTWARE, true);
        $data = [
            '@type' => $software ? 'SoftwareApplication' : 'MediaObject',
            'name' => $file->title,
            'description' => $description,
            'url' => $url,
            'isAccessibleForFree' => true,
            'about' => ['@type' => 'VideoGame', 'name' => FileSeo::game($file->game, false, (string) $file->category?->slug)],
            'dateModified' => $file->contentDate()?->toIso8601String(),
            // Nur ein belegtes Erscheinungsdatum; das Datum des Uploads ist ein anderes
            'datePublished' => $file->released_approx || ! File::formatReleased($file->released) ? null : $file->released,
            'author' => File::authorIsUnknown($file->original_author) ? null : ['@type' => 'Person', 'name' => trim((string) $file->original_author)],
            'image' => $file->has_historical_symbols ? null : $file->primary_image_url,
            'interactionStatistic' => $file->download_count > 0 ? [
                '@type' => 'InteractionCounter', 'interactionType' => ['@type' => 'DownloadAction'], 'userInteractionCount' => $file->download_count,
            ] : null,
            'aggregateRating' => $file->rating_count > 0 && $file->average_rating > 0 ? [
                '@type' => 'AggregateRating', 'ratingValue' => (float) $file->average_rating, 'bestRating' => 5, 'worstRating' => 1, 'ratingCount' => $file->rating_count,
            ] : null,
        ];
        if ($software) {
            $data += [
                'applicationCategory' => 'GameApplication',
                'softwareVersion' => $file->version ?: null,
                'fileSize' => $file->file_size ? $file->file_size_formatted : null,
                'downloadUrl' => SeoService::absolute(route('files.download', $file)),
                'offers' => ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'EUR'],
            ];
        } else {
            $data += ['version' => $file->version ?: null, 'contentSize' => $file->file_size ? $file->file_size_formatted : null];
        }

        return [array_filter($data, fn ($v) => $v !== null), ...array_filter([self::video($file, $description)])];
    }

    /** Nur, wenn Vorschaubild und Datum bekannt sind: Ohne richtiges Datum (YouTube-Videos fremder Kanäle) fehlt das Video hier. */
    private static function video(File $file, string $description): ?array
    {
        $youtube = File::youtubeIdFrom($file->youtube_id);
        $own = $youtube === null && $file->isPlayableVideo();
        $date = $youtube === null ? ($own ? $file->published_at ?? $file->created_at : null) : $file->youtube_published_at;
        $image = $youtube === null ? $file->primary_image_url : self::youtubeImage($youtube);
        if (! $date || ! $image || $file->has_historical_symbols) {
            return null;
        }
        $seconds = $own ? (int) $file->playable_duration_seconds : 0;

        return array_filter([
            '@type' => 'VideoObject',
            'name' => __('seo.video_title', ['name' => $file->title]),
            'description' => $description,
            'thumbnailUrl' => $image,
            'uploadDate' => $date->toIso8601String(),
            'contentUrl' => $own ? SeoService::absolute(route('files.stream', $file)) : null,
            'embedUrl' => $own ? null : self::youtubePlayer($youtube),
            'duration' => $seconds > 0 ? "PT{$seconds}S" : null,
        ]);
    }

    /** Vorschaubild, das es bei YouTube zu jedem Video gibt */
    public static function youtubeImage(string $id): string
    {
        return "https://i.ytimg.com/vi/{$id}/hqdefault.jpg";
    }

    public static function youtubePlayer(string $id): string
    {
        return "https://www.youtube-nocookie.com/embed/{$id}";
    }

    public static function article(string $type, string $title, ?string $description, string $url, ?DateTimeInterface $published, ?DateTimeInterface $modified, ?string $author, ?string $locale = null): array
    {
        return array_filter([
            '@type' => $type,
            'headline' => Str::limit($title, 110),
            'description' => $description,
            'url' => SeoService::absolute($url),
            'mainEntityOfPage' => SeoService::absolute($url),
            'inLanguage' => $locale,
            'datePublished' => $published?->format(DATE_ATOM),
            'dateModified' => $modified?->format(DATE_ATOM),
            'author' => filled($author) ? ['@type' => 'Person', 'name' => $author] : self::publisher(),
            'publisher' => self::publisher(),
        ]);
    }

    public static function wiki(WikiArticle $article, WikiArticleTranslation $text, string $description, string $url): array
    {
        return self::article('Article', $text->title, $description, $url, $article->published_at, $text->updated_at ?? $article->updated_at, $article->user?->display_name, $text->locale);
    }

    /** @param iterable<ForumPost> $posts Beiträge der gezeigten Seite, auf der ersten Seite beginnt das Thema selbst */
    public static function thread(ForumThread $thread, string $url, iterable $posts): ?array
    {
        $posts = collect($posts)->values();
        $first = $posts->first();
        if (! $first || ! $thread->created_at) {
            return null;
        }
        $opening = $thread->firstPost ?? $first;
        $entry = fn (ForumPost $post) => array_filter([
            'text' => Str::limit(SeoService::forumText($post), 5000) ?: null,
            'image' => SeoService::forumImage($post),
            'datePublished' => $post->created_at?->toIso8601String(),
            'dateModified' => $post->edited_at?->toIso8601String(),
            'author' => self::member($post->user),
        ]);
        // Google verlangt Text oder Bild; was beides nicht hat (nur ein Zitat), bleibt weg
        $shown = fn (array $data) => isset($data['text']) || isset($data['image']);
        $start = $entry($opening);
        if (! $shown($start)) {
            return null;
        }
        $comments = $posts->reject(fn (ForumPost $post) => $post->id === $opening->id)
            ->map(fn (ForumPost $post) => ['@type' => 'Comment'] + $entry($post))->filter($shown)->values()->all();

        return array_filter([
            '@type' => 'DiscussionForumPosting',
            'headline' => Str::limit($thread->title, 110),
            'url' => SeoService::absolute($url),
        ] + $start + [
            'interactionStatistic' => ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => max(0, (int) $thread->posts_count - 1)],
            'comment' => $comments,
        ]);
    }

    private static function member(?User $user): array
    {
        return $user && ! $user->isGone()
            ? ['@type' => 'Person', 'name' => $user->name, 'url' => SeoService::absolute(route('profile.show', $user))]
            : ['@type' => 'Person', 'name' => User::label($user)];
    }
}

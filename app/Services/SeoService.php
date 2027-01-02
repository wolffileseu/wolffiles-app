<?php

namespace App\Services;

use Illuminate\Support\Str;
use App\Models\File;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\WikiArticle;
use App\Models\WikiCategory;

class SeoService
{
    /**
     * Generate meta tags for a file.
     */
    public static function forFile(File $file): array
    {
        $description = Str::limit(strip_tags($file->description ?? ''), 160);
        // Dateien mit zeitgeschichtlichen Symbolen: kein Vorschaubild in Google/Social Media
        $image = $file->has_historical_symbols ? null : $file->screenshots->first()?->url;

        return [
            'title' => $file->title . ' - Wolffiles.eu',
            'description' => $description ?: __('site.seo_file', ['title' => $file->title]),
            'og:title' => $file->title,
            'og:description' => $description,
            'og:image' => $image,
            'og:url' => route('files.show', $file),
            'og:type' => 'article',
            'twitter:card' => $image ? 'summary_large_image' : 'summary',
            'keywords' => implode(', ', array_filter([
                $file->title,
                $file->map_name,
                $file->category?->name,
                'Wolfenstein Enemy Territory',
                $file->game,
            ])),
        ];
    }

    /**
     * Generate meta tags for a category.
     */
    public static function forCategory(Category $category): array
    {
        return [
            'title' => $category->name . ' - Wolffiles.eu',
            'description' => $category->description ?? __('site.seo_category', ['name' => $category->name]),
            'og:title' => $category->name . ' - Wolffiles.eu',
            'og:url' => route('categories.show', $category),
        ];
    }

    /**
     * Generate meta tags for a page/post.
     */
    public static function forPost(Post $post): array
    {
        return [
            'title' => $post->title . ' - Wolffiles.eu',
            'description' => Str::limit(strip_tags($post->content), 160),
            'og:title' => $post->title,
            'og:type' => 'article',
            'og:url' => route('posts.show', $post),
        ];
    }

    /**
     * Default meta tags.
     */
    public static function defaults(): array
    {
        return [
            'title' => 'Wolffiles.eu - Your ET File Resources',
            'description' => __('site.the_largest_collection_of_maps_mods_skins_and'),
            'og:site_name' => 'Wolffiles.eu',
            'og:locale' => app()->getLocale() === 'de' ? 'de_DE' : 'en_US',
            'twitter:site' => '@wolffiles',
        ];
    }

    /**
     * Generate sitemap XML entries for approved files.
     */
    public static function getSitemapUrls(int $limit = 50000): array
    {
        $urls = [];
        $today = now()->toW3cString();

        // Static pages
        $urls[] = ['url' => route('home'), 'priority' => '1.0', 'changefreq' => 'daily', 'lastmod' => $today];
        $urls[] = ['url' => route('files.index'), 'priority' => '0.9', 'changefreq' => 'daily', 'lastmod' => $today];
        $urls[] = ['url' => route('categories.index'), 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => $today];

        foreach ([[], ['game' => 'rtcw']] as $game) {
            $urls[] = ['url' => route('tools.omnibot', $game), 'priority' => '0.7', 'changefreq' => 'weekly', 'lastmod' => $today];
        }

        // Categories
        Category::where('is_active', true)->each(function ($cat) use (&$urls) {
            $urls[] = [
                'url' => route('categories.show', $cat),
                'priority' => '0.7',
                'changefreq' => 'weekly',
                'lastmod' => $cat->updated_at?->toW3cString() ?? now()->toW3cString(),
            ];
        });

        // Files
        File::where('status', 'approved')
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->each(function ($file) use (&$urls) {
                $urls[] = [
                    'url' => route('files.show', $file),
                    'priority' => '0.6',
                    'changefreq' => 'monthly',
                    'lastmod' => $file->updated_at->toW3cString(),
                ];
            });

        return array_merge($urls, self::wikiUrls());
    }

    /** Jede Sprache eines Wiki-Artikels als eigene Adresse, mit Verweis auf die anderen. */
    private static function wikiUrls(): array
    {
        $entry = fn (string $url, $date, string $priority, array $alternates = []) => ['url' => $url, 'priority' => $priority,
            'changefreq' => 'weekly', 'lastmod' => ($date ?? now())->toW3cString(), 'alternates' => $alternates];
        $urls = [$entry(route('wiki.special.categories'), null, '0.7')];

        foreach (WikiCategory::withCounts()->where('article_count', '>', 0) as $c) {
            $urls[] = $entry(route('wiki.index', ['category' => $c->slug]), $c->updated_at, '0.6');
        }
        foreach (WikiArticle::published()->main()->where('is_redirect', false)->forList()->get() as $a) {
            $texts = $a->translations->keyBy('locale');
            if ($texts->count() < 2) {
                $urls[] = $entry(route('wiki.show', $a->slug), $texts->first()?->updated_at ?? $a->updated_at, '0.7');

                continue;
            }
            $links = $texts->map(fn ($t, $l) => route('wiki.show', ['slug' => $a->slug, 'lang' => $l]))->all();
            foreach ($texts as $l => $t) {
                $urls[] = $entry($links[$l], $t->updated_at, '0.7', $links + ['x-default' => route('wiki.show', $a->slug)]);
            }
        }

        return $urls;
    }
}

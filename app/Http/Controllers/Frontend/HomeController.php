<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\Category;
use App\Models\Post;
use App\Support\FileSearch;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function index()
    {
        $featuredFiles = Cache::remember('home_featured', 600, function () {
            return FileSearch::families(File::approved()->featured())
                ->with(['category', 'screenshots', 'familyMembers:id,family_id,youtube_id'])
                ->limit(5)->get();
        });

        $latestFiles = Cache::remember('home_latest', 300, function () {
            return File::familyHeads()
                ->orderByDesc('created_at')
                ->with(['category', 'screenshots', 'familyMembers:id,family_id,youtube_id'])
                ->limit(12)->get();
        })->load('user'); // frisch, damit Gesperrte sofort „User Blocked“ zeigen

        $latestPosts = Cache::remember('home_posts', 600, function () {
            return Post::where('is_published', true)->with(['clan'])
                ->orderByDesc('published_at')
                ->limit(5)->get();
        })->load('user');

        $categories = Cache::remember('home_categories', 900, function () {
            return Category::whereNull('parent_id')
                ->where('is_active', true)
                ->with(['children' => function($q) {
                    $q->where('is_active', true);
                }])
                ->orderBy('sort_order')
                ->get()
                ->map(function ($category) {
                    $category->approved_files_count = Category::familyCount($category->children->pluck('id')->push($category->id));
                    return $category;
                })
                ->filter(fn ($cat) => $cat->approved_files_count > 0 || $cat->children->isNotEmpty());
        });

        $stats = Cache::remember('home_stats', 900, function () {
            return [
                'total_files' => File::where('status', 'approved')->count(),
                'total_downloads' => File::sum('download_count'),
                'total_maps' => File::where('status', 'approved')
                    ->whereHas('category', fn ($q) => $q->where('name', 'like', '%Maps%'))
                    ->count(),
            ];
        });

        return view('frontend.home', compact('featuredFiles', 'latestFiles', 'latestPosts', 'categories', 'stats'));
    }
}

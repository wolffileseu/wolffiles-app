<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\User;
use App\Models\Category;
use App\Services\StorageStats;
use App\Support\TopLists;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatisticsController extends Controller
{
    public function index()
    {
        $numbers = Cache::flexible('statistics:numbers:v1', TopLists::SECONDS, fn () => $this->numbers());

        // Top 10 most downloaded files
        $topDownloaded = TopLists::files('downloads', fn () => File::where('status', 'approved')
            ->where('download_count', '>', 0)
            ->orderByDesc('download_count')
            ->limit(10), ['screenshots']);

        // Top 10 highest rated files
        $topRated = TopLists::files('rating', fn () => File::where('status', 'approved')
            ->where('rating_count', '>=', 1)
            ->orderByDesc('average_rating')
            ->orderByDesc('rating_count')
            ->limit(10), ['screenshots']);

        // Top 10 most viewed
        $topViewed = TopLists::files('views', fn () => File::where('status', 'approved')
            ->where('view_count', '>', 0)
            ->orderByDesc('view_count')
            ->limit(10), ['screenshots']);

        // Categories grouped by parent (like categories page)
        $categoryGroups = Category::whereNull('parent_id')
            ->where('is_active', true)
            ->with(['children' => function ($q) {
                $q->where('is_active', true)
                  ->withCount(['files as approved_files_count' => fn($q2) => $q2->where('status', 'approved')])
                  ->orderBy('sort_order');
            }])
            ->orderBy('sort_order')
            ->get();

        // Calculate totals for parent categories
        foreach ($categoryGroups as $group) {
            $group->total_files = $group->children->sum('approved_files_count');
        }

        // Top uploaders
        $topUploaders = TopLists::uploaders();

        // Fill gaps in last 30 days
        $chartLabels = [];
        $chartData = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $chartLabels[] = now()->subDays($i)->format('d.m');
            $chartData[] = (int) ($numbers['downloadsByDay'][$date] ?? 0);
        }

        $uploadChartData = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $uploadChartData[] = (int) ($numbers['uploadsByDay'][$date] ?? 0);
        }

        $storage = StorageStats::latest();

        return view('frontend.statistics', compact(
            'topDownloaded', 'topRated', 'topViewed',
            'categoryGroups', 'topUploaders',
            'chartLabels', 'chartData', 'uploadChartData', 'storage'
        ) + $numbers);
    }

    /** Alle Zahlen der Seite, für jeden Besucher gleich. */
    private function numbers(): array
    {
        $perDay = fn ($query, string $column) => $query->where($column, '>=', now()->subDays(30))
            ->selectRaw("DATE({$column}) as date, COUNT(*) as total")->groupBy('date')->pluck('total', 'date')->all();

        return [
            'totalFiles' => File::where('status', 'approved')->count(),
            'totalDownloads' => (int) File::sum('download_count'),
            'totalUsers' => User::count(),
            'totalMaps' => File::where('status', 'approved')
                ->whereHas('category', fn ($q) => $q->where('name', 'like', '%Map%'))
                ->count(),
            'totalComments' => DB::table('comments')->count(),
            'totalRatings' => DB::table('ratings')->count(),
            'downloadsByDay' => $perDay(DB::table('downloads'), 'created_at'),
            'uploadsByDay' => $perDay(File::where('status', 'approved')->toBase(), 'published_at'),
            'recentUploads' => File::where('status', 'approved')
                ->where('created_at', '>=', now()->subDays(7))
                ->count(),
            'gamesDistribution' => File::where('status', 'approved')
                ->select('game', DB::raw('COUNT(*) as total'))
                ->groupBy('game')
                ->orderByDesc('total')
                ->toBase()->get(),
        ];
    }
}

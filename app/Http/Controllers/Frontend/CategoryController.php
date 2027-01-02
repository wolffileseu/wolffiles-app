<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\File;
use App\Services\SeoService;
use App\Support\FileSearch;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::whereNull('parent_id')
            ->where('is_active', true)
            ->where('is_visible', true)
            ->with(['children' => function ($q) {
                $q->where('is_active', true)
                  ->where('is_visible', true)
                  ->withFamilyCount()
                  ->orderBy('sort_order');
            }])
            ->orderBy('sort_order')
            ->get();

        // Calculate total files including children
        foreach ($categories as $category) {
            $category->approved_files_count = Category::familyCount($category->children->pluck('id')->push($category->id));
        }

        return view('frontend.categories.index', compact('categories'));
    }


    public function show(Request $request, Category $category)
    {
        $category->load(['children' => function ($q) {
            $q->where('is_active', true)
              ->withFamilyCount()
              ->orderBy('sort_order');
        }, 'parent']);

        $query = File::where('status', 'approved')
            ->whereIn('category_id', $category->children->pluck('id')->push($category->id));

        FileSearch::filters($query, $request);

        $files = FileSearch::page(FileSearch::families($query, $request->input('sort'))
            ->with(['category', 'screenshots', 'user', 'tags', 'familyMembers:id,family_id,youtube_id']), 24);
        $typeCounts = FileSearch::typeCounts($category);

        // #30 SEO
        $seo = SeoService::forCategory($category, $files->total(), $files->isEmpty());

        return view('frontend.categories.show', compact('category', 'files', 'seo', 'typeCounts'));
    }
}

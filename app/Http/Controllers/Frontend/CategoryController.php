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
                  ->withCount(['files as approved_files_count' => function ($q2) {
                      $q2->familyHeads();
                  }])
                  ->orderBy('sort_order');
            }])
            ->withCount(['files as approved_files_count' => function ($q) {
                $q->familyHeads();
            }])
            ->orderBy('sort_order')
            ->get();

        // Calculate total files including children
        foreach ($categories as $category) {
            $childTotal = $category->children->sum('approved_files_count');
            $category->approved_files_count = $category->approved_files_count + $childTotal;
        }

        return view('frontend.categories.index', compact('categories'));
    }


    public function show(Request $request, Category $category)
    {
        $category->load(['children' => function ($q) {
            $q->where('is_active', true)
              ->withCount(['files as approved_files_count' => function ($q2) {
                  $q2->familyHeads();
              }])
              ->orderBy('sort_order');
        }, 'parent']);

        $query = File::where('status', 'approved')
            ->whereIn('category_id', $category->children->pluck('id')->push($category->id));

        FileSearch::filters($query, $request);

        $files = FileSearch::families($query, $request->input('sort'))
            ->with(['category', 'screenshots', 'user', 'tags', 'familyMembers:id,family_id'])->paginate(24)->withQueryString();
        $typeCounts = FileSearch::typeCounts($category);

        // #30 SEO
        $seo = SeoService::forCategory($category);

        return view('frontend.categories.show', compact('category', 'files', 'seo', 'typeCounts'));
    }
}

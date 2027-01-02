<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Setting;

class CreditsController extends Controller
{
    public function index()
    {
        $isActive = Setting::get('credits_page_active', true);
        if (!$isActive) abort(404);


        $entries = Setting::get('credits_entries', []);
        $t = fn ($v) => \App\Support\Localized::pick($v);
        $headerText = $t(Setting::get('credits_header_text', ''));
        $footerText = $t(Setting::get('credits_footer_text', ''));
        $hallIntro = $t(Setting::get('credits_hall_intro', ''));
        $entries = collect(is_array($entries) ? $entries : [])->map(function ($e) use ($t) {
            $e['role'] = $t($e['role'] ?? '');
            $e['description'] = $t($e['description'] ?? '');

            return $e;
        })->all();
        $hall = collect(Setting::get('credits_hall_of_fame', []) ?: [])
            ->filter(fn ($e) => is_array($e) && ! empty($e['title']))
            ->map(function ($e) {
                $logo = $e['logo'] ?? null;
                if (is_array($logo)) {
                    $logo = reset($logo) ?: null;
                }
                $e['logo_src'] = $logo
                    ? (str_starts_with($logo, 'http') ? $logo : \Illuminate\Support\Facades\Storage::disk('s3')->url($logo))
                    : (! empty($e['logo_url']) ? $e['logo_url'] : null);
                $e['people'] = array_values(array_filter((array) ($e['people'] ?? [])));
                $e['subtitle'] = \App\Support\Localized::pick($e['subtitle'] ?? '');
                $e['text'] = \App\Support\Localized::pick($e['text'] ?? '');

                return $e;
            })->values();

        // Gruppiere nach Kategorie
        $grouped = collect(is_array($entries) ? $entries : [])
            ->groupBy('category')
            ->sortKeysUsing(function ($a, $b) {
                $order = ['team', 'special', 'contributor', 'donor', 'community', 'project'];
                return array_search($a, $order) - array_search($b, $order);
            });

        $categoryLabels = [
            'team' => ['label' => __('messages.credits_team'), 'icon' => '👥', 'description' => __('site.the_people_behind_wolffiles_eu')],
            'special' => ['label' => __('site.special_thanks'), 'icon' => '⭐', 'description' => __('site.outstanding_support')],
            'contributor' => ['label' => __('site.contributors'), 'icon' => '🛠️', 'description' => __('site.code_content_and_more')],
            'donor' => ['label' => __('site.sponsors_donors'), 'icon' => '💰', 'description' => __('site.financial_support')],
            'community' => ['label' => __('messages.credits_community'), 'icon' => '🌍', 'description' => __('site.active_community_members')],
            'project' => ['label' => __('site.projects_tools'), 'icon' => '📦', 'description' => __('site.open_source_projects_we_use')],
        ];

        $seo = ['title' => 'Credits - Wolffiles.eu', 'description' => __('site.the_people_and_projects_behind_wolffiles_eu')];

        return view('frontend.credits', compact('grouped', 'categoryLabels', 'headerText', 'footerText', 'seo', 'hall', 'hallIntro'));
    }
}

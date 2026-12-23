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
            'team' => ['label' => 'Team', 'icon' => '👥', 'description' => 'Die Menschen hinter Wolffiles.eu'],
            'special' => ['label' => 'Besonderer Dank', 'icon' => '⭐', 'description' => 'Herausragende Unterstützung'],
            'contributor' => ['label' => 'Contributors', 'icon' => '🛠️', 'description' => 'Code, Content und mehr'],
            'donor' => ['label' => 'Sponsoren & Spender', 'icon' => '💰', 'description' => 'Finanzielle Unterstützung'],
            'community' => ['label' => 'Community', 'icon' => '🌍', 'description' => 'Aktive Community-Mitglieder'],
            'project' => ['label' => 'Projekte & Tools', 'icon' => '📦', 'description' => 'Open-Source Projekte die wir nutzen'],
        ];

        $seo = ['title' => 'Credits - Wolffiles.eu', 'description' => 'Die Menschen und Projekte hinter Wolffiles.eu'];

        return view('frontend.credits', compact('grouped', 'categoryLabels', 'headerText', 'footerText', 'seo', 'hall', 'hallIntro'));
    }
}

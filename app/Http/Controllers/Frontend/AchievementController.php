<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\AchievementService;

class AchievementController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $groups = AchievementService::overview($user);
        $all = collect($groups)->flatten(1);

        return view('frontend.achievements.index', [
            'groups' => $groups,
            'user' => $user,
            'earnedCount' => $all->whereNotNull('earned_at')->count(),
            'totalCount' => $all->count(),
        ]);
    }
}

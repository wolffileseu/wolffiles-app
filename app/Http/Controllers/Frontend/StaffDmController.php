<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Jobs\SendStaffDm;
use App\Services\StaffDm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Einstellungen für private Discord-Nachrichten ans Team (Profil › Einstellungen). */
class StaffDmController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $this->staff($request);
        $data = $request->validate(['kinds' => 'nullable|array', 'kinds.*' => ['string', Rule::in(StaffDm::kindsFor($user))]]);

        StaffDm::store($user, array_unique($data['kinds'] ?? []));

        return $this->back(__('messages.settings_updated'));
    }

    public function test(Request $request): RedirectResponse
    {
        SendStaffDm::test($this->staff($request));

        return $this->back(__('staff_dm.test_queued'));
    }

    private function staff(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isModerator() && $user->discord_id && StaffDm::configured(), 403);

        return $user;
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->to(route('profile.settings').'#section-staff-dm')->with('success', $message);
    }
}

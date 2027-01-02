<?php

namespace App\Http\Controllers\Frontend;

use App\Models\User;
use App\Exceptions\Pm\PmServiceException;
use App\Exceptions\Pm\RateLimitExceededException;
use Illuminate\Support\Facades\Cache;
use App\Models\Pm\PmUserBlock;
use App\Http\Controllers\Controller;
use App\Models\Pm\PmConversation;
use App\Models\Pm\PmParticipant;
use App\Services\Pm\PmAttachmentService;
use App\Services\Pm\PmConversationService;
use App\Services\Pm\PmMarkdownRenderer;
use App\Services\Pm\PmPolicyService;
use App\Services\Pm\PmRateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Frontend controller for Direct Messages (PM system).
 *
 * URL space: /dm/...
 * All routes require auth middleware.
 */
class DmController extends Controller
{
    public function __construct(
        private PmConversationService $conversations,
        private PmPolicyService $policy,
        private PmMarkdownRenderer $renderer,
        private PmRateLimiter $rateLimiter,
        private PmAttachmentService $attachments,
    ) {}

    /**
     * Inbox: list of conversations the user participates in.
     */
    public function inbox(Request $request)
    {
        $user = Auth::user();

        // Conversations where user is participant, not soft-deleted, not left
        $participants = PmParticipant::query()
            ->with([
                "conversation" => function ($q) {
                    $q->with([
                        "latestMessage" => fn ($q) => $q->withCount(["attachments" => fn ($q) => $q->whereNull("purged_at")]),
                        "latestMessage.sender:avatar,".User::NAME_COLUMNS,
                        "participants" => function ($q2) {
                            $q2->whereNull("left_at")->with("user:avatar,".User::NAME_COLUMNS);
                        },
                    ]);
                },
            ])
            ->where("user_id", $user->id)
            ->whereNull("deleted_at")
            ->whereNull("left_at")
            ->whereHas("conversation")
            ->get()
            ->sortByDesc(fn ($p) => optional($p->conversation)->last_message_at)
            ->values();

        return view("frontend.dm.inbox", [
            "title"        => __('site.inbox'),
            "participants" => $participants,
            "renderer"     => $this->renderer,
        ]);
    }

    /**
     * Show a single conversation with all its messages.
     */
    public function show(PmConversation $conversation)
    {
        $user = Auth::user();

        // Authorization: user must be a participant
        if (! $conversation->hasParticipant($user->id)) {
            abort(403, __('site.you_are_not_a_participant_of_this_conversation'));
        }

        // Mark as read
        $this->conversations->markAsRead($user, $conversation);

        // Load messages with sender + edits
        $messages = $conversation->messages()
            ->with(["sender:avatar,".User::NAME_COLUMNS, "attachments"])
            ->orderBy("created_at")
            ->get();

        $participants = $conversation->participants()
            ->with("user:avatar,".User::NAME_COLUMNS)
            ->whereNull("left_at")
            ->get();

        return view("frontend.dm.show", [
            "title"        => $conversation->subject ?? __('site.conversation'),
            "conversation" => $conversation,
            "messages"     => $messages,
            "participants" => $participants,
            "renderer"     => $this->renderer,
            "upload"       => $this->attachments->form($user),
            "usedBytes"    => $this->attachments->usedBytes($user),
        ]);
    }

    /**
     * Show compose form for a new direct message.
     * Phase 4d will fully implement this.
     */
    public function compose(Request $request)
    {
        $recipientId = $request->query("to");
        $recipient = $recipientId
            ? User::where("is_active", true)->find($recipientId)
            : null;

        // Load all active users (excluding self) for the recipient suggestions datalist.
        // For wolffiles.eu small user-base (~ a few hundred max), this is fine.
        // If you scale to thousands of users, switch to AJAX search.
        $allUsers = User::query()
            ->select("id", "name")
            ->where("is_active", true)
            ->where("id", "!=", Auth::id())
            ->orderBy("name")
            ->get();

        return view("frontend.dm.compose", [
            "title"       => __("messages.dm_new"),
            "recipientId" => $recipientId,
            "recipient"   => $recipient,
            "allUsers"    => $allUsers,
            "upload"      => $this->attachments->form(Auth::user()),
            "usedBytes"   => $this->attachments->usedBytes(Auth::user()),
        ]);
    }

    /**
     * Store a new message (reply or new conversation).
     * Phase 4d will fully implement this.
     */
    public function store(Request $request)
    {
        $sender = Auth::user();
        $files = $this->attachments->fromRequest($request);

        $validated = $request->validate([
            // Either recipient_id (from pre-filled link with ?to=) or recipient_name (typed)
            "recipient_id"   => "nullable|integer|exists:users,id",
            "recipient_name" => "nullable|string|max:255",
            "body"           => ($files ? "nullable" : "required") . "|string|max:" . config("pm.max_body_length", 10000),
            "subject"        => "nullable|string|max:" . config("pm.max_subject_length", 200),
        ], [
            "body.required" => __("messages.dm_body_required"),
            "body.max"      => __("messages.dm_body_too_long"),
        ]);

        // Resolve recipient: prefer ID, fallback to name lookup
        $recipient = null;
        if (! empty($validated["recipient_id"])) {
            $recipient = User::find($validated["recipient_id"]);
        } elseif (! empty($validated["recipient_name"])) {
            $recipient = User::where("name", $validated["recipient_name"])->first();
        }

        if (! $recipient) {
            throw ValidationException::withMessages(["recipient_name" => __("messages.dm_recipient_not_found")]);
        }

        // Policy: can sender send to recipient?
        $policyResult = $this->policy->canSendTo($sender, $recipient);
        if (! $policyResult["ok"]) {
            throw ValidationException::withMessages(["recipient_id" => __("messages.dm_reason_" . $policyResult["reason"])]);
        }

        // Dateien vor dem Anlegen prüfen, sonst bliebe bei einem Fehler eine leere Unterhaltung zurück
        $this->attachments->check($sender, $files);

        // Find-or-create the 1:1 conversation
        try {
            $conversation = $this->conversations->findOrCreateDirect($sender, $recipient);
        } catch (PmServiceException $e) {
            throw ValidationException::withMessages(["recipient_id" => __("messages.dm_reason_" . $e->reasonCode)]);
        }

        // Send the message
        try {
            $this->conversations->sendMessage(
                $sender,
                $conversation,
                $validated["body"] ?? "",
                "markdown",
                $request->ip(),
                $request->userAgent(),
                $files
            );
        } catch (RateLimitExceededException $e) {
            throw ValidationException::withMessages(["body" => __("messages.dm_rate_limit", [
                    "minutes" => ceil($e->retryAfterSeconds / 60),
                ])]);
        } catch (PmServiceException $e) {
            throw ValidationException::withMessages(["body" => __("messages.dm_reason_" . $e->reasonCode)]);
        }

        // Invalidate the dmUnreadCount cache for the recipient (composer cache)
        Cache::forget("pm:unread_count:{$recipient->id}");

        return $this->sent($request, $conversation);
    }

    /**
     * Reply to an existing conversation.
     * Phase 4d will fully implement this.
     */
    public function reply(Request $request, PmConversation $conversation)
    {
        $sender = Auth::user();

        // Authorization: must be a participant
        if (! $conversation->hasParticipant($sender->id)) {
            abort(403, __("messages.dm_reason_not_a_participant"));
        }

        $files = $this->attachments->fromRequest($request);
        $validated = $request->validate([
            "body" => ($files ? "nullable" : "required") . "|string|max:" . config("pm.max_body_length", 10000),
        ], [
            "body.required" => __("messages.dm_body_required"),
            "body.max"      => __("messages.dm_body_too_long"),
        ]);

        try {
            $this->conversations->sendMessage(
                $sender,
                $conversation,
                $validated["body"] ?? "",
                "markdown",
                $request->ip(),
                $request->userAgent(),
                $files
            );
        } catch (RateLimitExceededException $e) {
            throw ValidationException::withMessages(["body" => __("messages.dm_rate_limit", [
                    "minutes" => ceil($e->retryAfterSeconds / 60),
                ])]);
        } catch (PmServiceException $e) {
            throw ValidationException::withMessages(["body" => __("messages.dm_reason_" . $e->reasonCode)]);
        }

        // Invalidate dmUnreadCount cache for all OTHER participants
        foreach ($conversation->participants()->whereNull("left_at")->get() as $p) {
            if ($p->user_id !== $sender->id) {
                Cache::forget("pm:unread_count:{$p->user_id}");
            }
        }

        return $this->sent($request, $conversation);
    }

    /** Nach dem Senden zur Unterhaltung. Mit Fortschrittsbalken (JavaScript) springt die Seite selbst dorthin. */
    private function sent(Request $request, PmConversation $conversation): JsonResponse|RedirectResponse
    {
        $request->session()->flash("status", __("messages.dm_sent"));
        $url = route("dm.show", $conversation);

        return $request->expectsJson() ? response()->json(["redirect" => $url]) : redirect()->to($url);
    }

    /**
     * Soft-delete a conversation from this user's inbox.
     * Phase 4d will fully implement this.
     */
    public function softDelete(PmConversation $conversation)
    {
        $user = Auth::user();
        $this->conversations->softDeleteForUser($user, $conversation);
        return redirect()->route("dm.inbox")->with("status", __('site.conversation_removed_from_inbox'));
    }

    /**
     * User settings: privacy + notifications.
     * Phase 4e will fully implement this.
     */
    public function settings()
    {
        $user = Auth::user();
        $settings = $this->policy->getOrCreateSettings($user);

        // Loaded blocks: blockerships I created
        $blocks = PmUserBlock::with("blocked:".User::NAME_COLUMNS)
            ->where("blocker_id", $user->id)
            ->orderByDesc("created_at")
            ->get();

        // Suggestion list for adding new blocks (excludes self + already-blocked)
        $alreadyBlockedIds = $blocks->pluck("blocked_id")->push($user->id)->all();
        $allUsers = User::query()
            ->select("id", "name")
            ->where("is_active", true)
            ->whereNotIn("id", $alreadyBlockedIds)
            ->orderBy("name")
            ->get();

        return view("frontend.dm.settings", [
            "title"    => __("messages.dm_settings"),
            "settings" => $settings,
            "blocks"   => $blocks,
            "allUsers" => $allUsers,
        ]);
    }

    public function updateSettings(Request $request)
    {
        $user = Auth::user();
        $settings = $this->policy->getOrCreateSettings($user);

        $validated = $request->validate([
            "who_can_message"               => "required|in:everyone,nobody",
            "email_notify"                  => "nullable|boolean",
            "discord_notify"                => "nullable|boolean",
            "telegram_notify"               => "nullable|boolean",
            "notification_throttle_minutes" => "required|integer|min:0|max:1440",
        ]);

        $settings->fill([
            "who_can_message"               => $validated["who_can_message"],
            "email_notify"                  => (bool) ($validated["email_notify"] ?? false),
            "discord_notify"                => (bool) ($validated["discord_notify"] ?? false),
            "telegram_notify"               => (bool) ($validated["telegram_notify"] ?? false),
            "notification_throttle_minutes" => (int) $validated["notification_throttle_minutes"],
        ])->save();

        return redirect()
            ->route("dm.settings")
            ->with("status", __("messages.dm_settings_saved"));
    }

    public function blockUser(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            "blocked_name" => "required|string|max:255",
            "reason"       => "nullable|string|max:200",
        ]);

        $target = User::where("name", $validated["blocked_name"])->first();

        if (! $target) {
            return back()->withErrors(["blocked_name" => __("messages.dm_recipient_not_found")]);
        }

        try {
            $this->policy->block($user, $target, $validated["reason"] ?? null);
        } catch (PmServiceException $e) {
            return back()->withErrors(["blocked_name" => __("messages.dm_reason_" . $e->reasonCode)]);
        }

        return redirect()
            ->route("dm.settings")
            ->with("status", __("messages.dm_blocked", ["name" => $target->name]));
    }

    public function unblockUser(PmUserBlock $block)
    {
        $user = Auth::user();

        // Authorization: must be the blocker
        if ($block->blocker_id !== $user->id) {
            abort(403);
        }

        $blockedName = $block->blocked->name ?? __("messages.dm_user");
        $block->delete();

        return redirect()
            ->route("dm.settings")
            ->with("status", __("messages.dm_unblocked", ["name" => $blockedName]));
    }
}

<?php

namespace App\Services;

use Exception;
use App\Models\Tracker\TrackerPlayer;
use App\Models\Tracker\TrackerClan;
use App\Models\Tracker\TrackerServer;
use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramNotificationService
{
    protected string $apiUrl;
    protected array $chatIds;
    protected bool $enabled;

    public function __construct()
    {
        $token = config('services.telegram.bot_token', '');
        $this->chatIds = array_filter(array_map('trim', explode(',', config('services.telegram.chat_id', ''))));
        $this->apiUrl = "https://api.telegram.org/bot{$token}";
        $this->enabled = config('services.telegram.enabled', false) && !empty($token) && !empty($this->chatIds);
    }

    /**
     * Send a text message via Telegram to all configured chat IDs
     */
    public function send(string $message, ?string $parseMode = 'HTML'): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $success = false;

        foreach ($this->chatIds as $chatId) {
            try {
                $response = Http::timeout(10)->post("{$this->apiUrl}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $message,
                    'parse_mode' => $parseMode,
                    'disable_web_page_preview' => false,
                ]);

                if ($response->successful()) {
                    $success = true;
                } else {
                    Log::error("Telegram notification failed for chat {$chatId}", [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            } catch (Exception $e) {
                Log::error("Telegram notification error for chat {$chatId}: " . TelegramBotService::withoutToken($e->getMessage()));
            }
        }

        return $success;
    }

    /**
     * Send a photo with caption to all configured chat IDs
     */
    public function sendPhoto(string $photoUrl, string $caption = ''): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $success = false;

        foreach ($this->chatIds as $chatId) {
            try {
                $response = Http::timeout(10)->post("{$this->apiUrl}/sendPhoto", [
                    'chat_id' => $chatId,
                    'photo' => $photoUrl,
                    'caption' => mb_substr($caption, 0, 1024),
                    'parse_mode' => 'HTML',
                ]);

                if ($response->successful()) {
                    $success = true;
                }
            } catch (Exception $e) {
                Log::error("Telegram photo error for chat {$chatId}: " . TelegramBotService::withoutToken($e->getMessage()));
            }
        }

        return $success;
    }

    /**
     * Check if a specific event type should be sent via Telegram
     */
    public function shouldNotify(string $event): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $enabledEvents = config('services.telegram.events', []);
        return in_array($event, $enabledEvents) || in_array('all', $enabledEvents);
    }

    /** Für parse_mode HTML: Namen und Texte von Nutzern dürfen keine Tags einschleusen. */
    protected function h(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // ─── Event Methods ───────────────────────────────────────

    public function notifyFileUploaded($file): void
    {
        if (!$this->shouldNotify('file_uploaded')) return;

        $this->send(
            "📦 <b>New File Uploaded</b>\n\n"
            . "📄 <b>{$this->h($file->title)}</b>\n"
            . "👤 By: " . $this->h($file->user?->display_name ?? 'Unknown') . "\n"
            . "📁 Category: " . $this->h($file->category->name ?? 'N/A') . "\n"
            . "💾 Size: " . $this->h($file->file_size_formatted ?? 'N/A') . "\n\n"
            . "🔗 <a href=\"" . \App\Support\AdminUrl::to("files/{$file->id}/edit") . "\">Review in Admin</a>"
        );
    }

    public function notifyFileApproved($file): void
    {
        if (!$this->shouldNotify('file_approved')) return;

        $this->send(
            "✅ <b>File Approved</b>\n\n"
            . "📄 <b>{$this->h($file->title)}</b>\n"
            . "📁 " . $this->h($file->category->name ?? 'N/A') . "\n"
            . "👤 By: " . $this->h($file->user?->display_name ?? 'Unknown') . "\n\n"
            . "🔗 <a href=\"" . route('files.show', $file) . "\">View on Site</a>"
        );
    }

    public function notifyCommentPosted($comment): void
    {
        if (!$this->shouldNotify('comment_posted')) return;

        $commentable = $comment->commentable;
        $title = $commentable->title ?? $commentable->name ?? 'Unknown';
        $type = class_basename($commentable);

        $this->send(
            "💬 <b>New Comment</b>\n\n"
            . "👤 " . $this->h($comment->user->name ?? $comment->guest_name ?? 'Guest') . "\n"
            . "📄 On: {$this->h($title)} ({$type})\n"
            . "💭 " . $this->h(mb_substr(strip_tags($comment->content), 0, 200)) . "\n\n"
            . "🔗 <a href=\"" . \App\Support\AdminUrl::to("comments") . "\">View in Admin</a>"
        );
    }

    public function notifyDonation($donation): void
    {
        if (!$this->shouldNotify('donation')) return;

        $this->send(
            "💰 <b>Donation Received!</b>\n\n"
            . "💶 Amount: €" . number_format($donation->amount, 2) . "\n"
            . "👤 From: " . $this->h($donation->donor_name ?? 'Anonymous') . "\n"
            . (!empty($donation->message) ? "💬 \"{$this->h($donation->message)}\"\n" : "")
            . "\n🐺 Thank you for supporting Wolffiles.eu!"
        );
    }

    public function notifyUserRegistered($user): void
    {
        if (!$this->shouldNotify('user_registered')) return;

        $this->send(
            "👋 <b>New User Registered</b>\n\n"
            . "👤 {$this->h($user->name)}\n"
            . "📧 {$this->h($user->email)}\n\n"
            . "🔗 <a href=\"" . \App\Support\AdminUrl::to("users/{$user->id}/edit") . "\">View in Admin</a>"
        );
    }

    public function notifyContactForm($data): void
    {
        if (!$this->shouldNotify('contact_form')) return;

        $this->send(
            "📩 <b>Contact Form Message</b>\n\n"
            . "👤 " . $this->h($data['name'] ?? 'Unknown') . "\n"
            . "📧 " . $this->h($data['email'] ?? 'N/A') . "\n"
            . "📋 Subject: " . $this->h($data['subject'] ?? 'N/A') . "\n\n"
            . "💬 " . $this->h(mb_substr($data['message'] ?? '', 0, 500))
        );
    }

    public function notifyServerOrder($order): void
    {
        if (!$this->shouldNotify('server_order')) return;

        $this->send(
            "🖥️ <b>New Server Order!</b>\n\n"
            . "👤 " . $this->h($order->user->name ?? 'Unknown') . "\n"
            . "🎮 " . $this->h($order->server_type ?? 'ET Server') . "\n"
            . "🔢 Slots: " . $this->h($order->slots ?? 'N/A') . "\n"
            . "💶 " . $this->h($order->price ?? 'N/A') . "€/month\n\n"
            . "🔗 <a href=\"" . \App\Support\AdminUrl::to("server-orders") . "\">View in Admin</a>"
        );
    }

    public function notifyNewsPosted($post): void
    {
        if (!$this->shouldNotify('news_posted')) return;

        $this->send(
            "📰 <b>News Published</b>\n\n"
            . "📄 <b>{$this->h($post->title)}</b>\n"
            . "✍️ By: " . $this->h($post->user?->display_name ?? 'Admin') . "\n\n"
            . "🔗 <a href=\"" . route('posts.show', $post) . "\">Read on Site</a>"
        );
    }

    public function notifyMapOfTheWeek($file): void
    {
        if (!$this->shouldNotify('map_of_week')) return;

        $this->send(
            "🗺️ <b>New Map of the Week!</b>\n\n"
            . "📄 <b>{$this->h($file->title)}</b>\n"
            . "📥 Downloads: " . number_format($file->download_count ?? 0) . "\n\n"
            . "🔗 <a href=\"" . route('files.show', $file) . "\">View on Site</a>"
        );
    }

    public function notifyReport($report): void
    {
        if (!$this->shouldNotify('report')) return;

        $this->send(
            "🚩 <b>New Report</b>\n\n"
            . "👤 By: " . $this->h($report->user->name ?? 'Guest') . "\n"
            . "📄 " . $this->h($report->reason ?? 'No reason given') . "\n\n"
            . "🔗 <a href=\"" . \App\Support\AdminUrl::to("reports") . "\">View in Admin</a>"
        );
    }

    public function notifyClaimSubmitted($claim): void
    {
        if (!$this->shouldNotify('claim_submitted')) return;

        $typeLabel = match($claim->claimable_type) {
            'player' => '🎮 Player',
            'clan'   => '🏛️ Clan',
            'server' => '🖥️ Server',
            default  => '📋 ' . $claim->claimable_type,
        };

        $targetName = '#' . $claim->claimable_id;
        try {
            if ($claim->claimable_type === 'player') {
                $p = TrackerPlayer::find($claim->claimable_id);
                if ($p) $targetName = ($p->name_clean ?? $p->name) . ' (#' . $claim->claimable_id . ')';
            } elseif ($claim->claimable_type === 'clan') {
                $c = TrackerClan::find($claim->claimable_id);
                if ($c) $targetName = '[' . $c->tag . '] ' . $c->name . ' (#' . $claim->claimable_id . ')';
            } elseif ($claim->claimable_type === 'server') {
                $s = TrackerServer::find($claim->claimable_id);
                if ($s) $targetName = ($s->hostname_clean ?? $s->ip) . ' (#' . $claim->claimable_id . ')';
            }
        } catch (Throwable $e) {
            // Fallback to ID-only if lookup fails — never block notification
        }

        $this->send(
            "🔔 <b>New Claim Pending Approval</b>\n\n"
            . "{$typeLabel}\n"
            . "🎯 <b>" . htmlspecialchars($targetName) . "</b>\n"
            . "👤 By: " . htmlspecialchars($claim->user->name ?? 'Unknown') . "\n"
            . "📅 " . optional($claim->created_at)->format('Y-m-d H:i') . "\n\n"
            . "🔗 <a href=\"" . \App\Support\AdminUrl::to("tracker-claims/{$claim->id}/edit") . "\">Review in Admin</a>"
        );
    }

    /**
     * Test the connection - sends to all configured chat IDs
     */
    public function test(): array
    {
        $allSuccess = true;
        $errors = [];

        foreach ($this->chatIds as $chatId) {
            try {
                $response = Http::timeout(10)->post("{$this->apiUrl}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => "🐺 <b>Wolffiles.eu Telegram Notifications</b>\n\nConnection test successful! ✅\nChat ID: {$chatId}\n\n" . now()->format('d.m.Y H:i:s'),
                    'parse_mode' => 'HTML',
                ]);

                if (!$response->successful()) {
                    $allSuccess = false;
                    $errors[] = "Chat {$chatId}: " . $response->body();
                }
            } catch (Exception $e) {
                $allSuccess = false;
                $errors[] = "Chat {$chatId}: " . TelegramBotService::withoutToken($e->getMessage());
            }
        }

        if ($allSuccess) {
            return ['success' => true, 'message' => 'Test sent to ' . count($this->chatIds) . ' chat(s)!'];
        }

        return ['success' => false, 'message' => implode('; ', $errors)];
    }
}
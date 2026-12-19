<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Enums\Support\AuthorType;
use App\Enums\Support\SyncStatus;
use App\Enums\Support\TicketSource;
use App\Enums\Support\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Support\Category;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BotController extends Controller
{
    /**
     * Alles, was der Bot zum Routing braucht: welche Channels Ticket-Parents
     * sind und welche Kategorie zu welchem Channel gehoert.
     */
    public function config(): JsonResponse
    {
        $categories = Category::where('is_active', true)
            ->whereNotNull('discord_channel_id')
            ->orderBy('sort_order')
            ->get(['name', 'slug', 'description', 'discord_channel_id', 'allow_guests']);

        return response()->json([
            'data' => [
                'parent_channels' => $categories->pluck('discord_channel_id')->unique()->values(),
                'categories'      => $categories,
            ],
        ]);
    }

    /** Kategorien fuer das Auswahlmenue im Discord-Modal. */
    public function categories(): JsonResponse
    {
        $categories = Category::where('is_active', true)
            ->whereNotNull('discord_channel_id')
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'description']);

        return response()->json(['data' => $categories]);
    }

    /** Ticket aus Discord anlegen. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'discord_user_id'  => ['required', 'string', 'max:32'],
            'discord_username' => ['required', 'string', 'max:120'],
            'category_slug'    => ['nullable', 'string', 'max:120'],
            'subject'          => ['required', 'string', 'max:255'],
            'body'             => ['required', 'string', 'max:8000'],
        ]);

        $open = Ticket::where('discord_user_id', $data['discord_user_id'])
            ->whereIn('status', ['new', 'open', 'pending', 'on_hold'])
            ->count();

        if ($open >= (int) config('support.max_open_tickets', 3)) {
            return response()->json([
                'error' => 'You already have too many open tickets. Please use an existing one.',
            ], 429);
        }

        $category = $data['category_slug']
            ? Category::where('slug', $data['category_slug'])->first()
            : null;

        // Verknuepfung zum Website-Account, falls Discord bereits verbunden ist
        $user = User::where('discord_id', $data['discord_user_id'])->first();

        $ticket = Ticket::create([
            'subject'          => $data['subject'],
            'category_id'      => $category?->id,
            'source'           => TicketSource::Discord,
            'reply_channel'    => TicketSource::Discord,
            'user_id'          => $user?->id,
            'discord_user_id'  => $data['discord_user_id'],
            'discord_username' => $data['discord_username'],
            'last_activity_at' => now(),
        ]);

        $ticket->messages()->create([
            'author_type'      => AuthorType::Discord,
            'user_id'          => $user?->id,
            'discord_user_id'  => $data['discord_user_id'],
            'discord_username' => $data['discord_username'],
            'author_name'      => $data['discord_username'],
            'body'             => $data['body'],
            'source'           => TicketSource::Discord,
            'sync_status'      => SyncStatus::Synced,
        ]);

        return response()->json([
            'data' => [
                'id'        => $ticket->id,
                'public_id' => $ticket->fresh()->public_id,
                'status'    => $ticket->status->value,
            ],
        ], 201);
    }

    /** Eingehende Nachricht aus einem Ticket-Thread. */
    public function inboundMessage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'thread_id'          => ['required', 'string', 'max:32'],
            'discord_message_id' => ['required', 'string', 'max:32'],
            'discord_user_id'    => ['required', 'string', 'max:32'],
            'discord_username'   => ['required', 'string', 'max:120'],
            'content'            => ['required', 'string', 'max:8000'],
        ]);

        $ticket = Ticket::where('discord_thread_id', $data['thread_id'])->first();

        if (! $ticket) {
            return response()->json(['error' => 'No ticket for this thread'], 404);
        }

        // Dedup: verhindert Endlosschleifen, wenn der Bot eigene Posts zurueckmeldet
        $existing = Message::where('discord_message_id', $data['discord_message_id'])->first();

        if ($existing) {
            return response()->json(['data' => ['id' => $existing->id, 'duplicate' => true]]);
        }

        $user = User::where('discord_id', $data['discord_user_id'])->first();

        // Antwortet ein Staff-Mitglied im Thread, zaehlt das als Staff-Antwort
        $isStaff = $user
            && ($user->can('support_reply') || $user->can('view_any_support::ticket'));

        $message = $ticket->messages()->create([
            'author_type'        => $isStaff ? AuthorType::Staff : AuthorType::Discord,
            'user_id'            => $user?->id,
            'discord_user_id'    => $data['discord_user_id'],
            'discord_username'   => $data['discord_username'],
            'author_name'        => $data['discord_username'],
            'body'               => $data['content'],
            'source'             => TicketSource::Discord,
            'discord_message_id' => $data['discord_message_id'],
            'sync_status'        => SyncStatus::Synced,
        ]);

        if ($ticket->status === TicketStatus::New) {
            $ticket->forceFill(['status' => TicketStatus::Open])->saveQuietly();
        }

        return response()->json(['data' => ['id' => $message->id]], 201);
    }

    /** Offene Tickets eines Discord-Users -- fuer /mytickets im Bot. */
    public function myTickets(Request $request): JsonResponse
    {
        $data = $request->validate([
            'discord_user_id' => ['required', 'string', 'max:32'],
        ]);

        $tickets = Ticket::where('discord_user_id', $data['discord_user_id'])
            ->orderByDesc('last_activity_at')
            ->limit(10)
            ->get(['id', 'public_id', 'subject', 'status', 'last_activity_at', 'discord_thread_id']);

        return response()->json(['data' => $tickets]);
    }
}

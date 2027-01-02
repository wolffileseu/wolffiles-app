<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\BugTracker;
use App\Models\ClanApplication;
use App\Models\ClanProposal;
use App\Models\Comment;
use App\Models\Demo;
use App\Models\File;
use App\Models\ForumPost;
use App\Models\LuaScript;
use App\Models\Pm\PmAttachment;
use App\Models\Pm\PmMessage;
use App\Models\Post;
use App\Models\Report;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\Tracker\TrackerClaim;
use App\Models\Tracker\TrackerClan;
use App\Models\Tracker\TrackerPlayer;
use App\Models\Tracker\TrackerPlayerReport;
use App\Models\Tracker\TrackerServer;
use App\Models\Tutorial;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiTalkMessage;
use App\Services\StaffDm;
use Illuminate\Database\Eloquent\Model;

/**
 * Inhalt der privaten Discord-Nachrichten, in der gerade eingestellten Sprache.
 * Texte von Nutzern laufen immer durch text(): ohne Markdown, E-Mail- und IP-Adressen.
 */
class StaffDmMessage
{
    private const COLORS = ['uploads' => 0xF59E0B, 'reports' => 0xEF4444, 'viruses' => 0xDC2626, 'published' => 0x22C55E, 'tickets' => 0xE8590C];

    /** Listen für die Zusammenfassung: Klasse => Seite im Admin-Bereich */
    private const LISTS = [
        File::class => 'files',
        Comment::class => 'comments',
        Demo::class => 'demos',
        LuaScript::class => 'lua-scripts',
        Tutorial::class => 'tutorials',
        WikiArticle::class => 'wiki-articles',
        Report::class => 'reports',
        TrackerPlayerReport::class => 'player-reports',
        ClanProposal::class => 'clan-proposals',
        TrackerClaim::class => 'tracker-claims',
        BugTracker\Task::class => 'bug-tracker/tasks',
        Ticket::class => 'support/tickets',
    ];

    /** Eine Nachricht; null = inzwischen erledigt, gelöscht oder nicht für diesen Empfänger. */
    public static function single(string $kind, string $class, int $id, ?int $actor, User $to): ?array
    {
        $m = $class::find($id);
        if (! $m || ($kind === 'viruses' ? $m->virus_clean !== false : StaffDm::kindOf($m) !== $kind)) {
            return null;
        }
        if (! $d = self::describe($m, $kind, $to)) {
            return null;
        }

        // Ein Spammer, dessen Konto schon gesperrt ist, braucht keine Meldung mehr
        $author = $actor ? User::find($actor) : null;
        if ($author && ! $author->is_active && in_array($kind, ['comments', 'forum'], true)) {
            return null;
        }
        $who = ($kind === 'viruses' ? null : $author?->name) ?? $d['who'] ?? null;

        $fields = array_filter([__('staff_dm.by') => $who === ($d['title'] ?? null) ? null : $who] + ($d['fields'] ?? []), fn ($v) => filled($v));
        $admin = isset($d['admin']) && StaffDm::inAdmin($to, $class) ? AdminUrl::to($d['admin']) : null;

        return self::payload([
            'title' => __('staff_dm.'.($d['head'] ?? 'new_'.$kind)),
            'description' => trim('**'.(self::text($d['title'] ?? '', 120) ?: '?')."**\n".self::text($d['text'] ?? '', 200)),
            'color' => self::COLORS[$kind] ?? 0x3B82F6,
            'fields' => collect($fields)->map(fn ($v, $name) => ['name' => $name, 'value' => self::text($v, 120) ?: '?', 'inline' => true])->values()->all(),
            'timestamp' => ($kind === 'viruses' ? now() : ($m->updated_at ?? now()))->toIso8601String(),
        ], [__('staff_dm.open_admin') => $admin, __('staff_dm.open_site') => $d['site'] ?? null]);
    }

    /** Eine Nachricht für viele Ereignisse einer Art. */
    public static function summary(string $kind, int $count, User $to): array
    {
        $links = [];
        foreach (StaffDm::KINDS[$kind] as $class) {
            if (isset(self::LISTS[$class]) && StaffDm::inAdmin($to, $class)) {
                $links[__('staff_dm.list_'.str_replace(['/', '-'], '_', self::LISTS[$class]))] = AdminUrl::to(self::LISTS[$class].($kind === 'uploads' ? '?filters%5Bstatus%5D%5Bvalue%5D=pending' : ''));
            }
        }
        if ($kind === 'forum') {
            $links[__('staff_dm.open_site')] = self::site('forum.index');
        }

        return self::payload([
            'title' => __('staff_dm.summary_title', ['count' => $count, 'kind' => __('staff_dm.kind_'.$kind)]),
            'description' => __('staff_dm.summary_text'),
            'color' => self::COLORS[$kind] ?? 0x3B82F6,
        ], $links);
    }

    public static function test(): array
    {
        return self::payload([
            'title' => __('staff_dm.test_title'),
            'description' => __('staff_dm.test_text'),
            'color' => 0x22C55E,
        ], [__('staff_dm.open_settings') => self::site('profile.settings').'#section-staff-dm']);
    }

    /** @return ?array{title: ?string, who?: ?string, head?: string, text?: ?string, fields?: array<string, ?string>, admin?: string, site?: ?string} */
    private static function describe(Model $m, string $kind, User $to): ?array
    {
        $category = __('staff_dm.category');
        $size = __('staff_dm.size');

        return match (true) {
            $m instanceof File => [
                'title' => $m->title, 'who' => $m->user?->name, 'text' => $m->description,
                'fields' => [$category => $m->category?->getTranslatedName(), $size => $m->file_size_formatted, __('staff_dm.virus_scan') => self::scan($m)],
                'admin' => "files/{$m->id}/edit", 'site' => self::target($m),
            ],
            $m instanceof PmMessage => self::pm($m, $to),
            $m instanceof Comment => $m->commentable ? [
                'title' => $m->commentable->title, 'who' => $m->user?->name, 'text' => $m->body,
                'admin' => "comments/{$m->id}/edit", 'site' => self::target($m),
            ] : null,
            $m instanceof WikiTalkMessage => $m->thread?->article ? [
                'head' => 'new_wiki_talk', 'title' => $m->thread->title, 'who' => $m->user?->name, 'text' => $m->wikitext,
                'site' => self::site('wiki.talk', $m->thread->article->slug).'#msg-'.$m->id,
            ] : null,
            $m instanceof ForumPost => self::forum($m),
            $m instanceof Demo => [
                'title' => $m->title, 'who' => $m->user?->name, 'text' => $m->description,
                'fields' => [$category => $m->category?->getTranslatedName(), $size => $m->file_size_formatted],
                'admin' => "demos/{$m->id}/edit",
            ],
            $m instanceof LuaScript => [
                'title' => $m->title, 'who' => $m->user?->name, 'text' => $m->description,
                'fields' => [$category => $m->category?->getTranslatedName(), $size => $m->file_size_formatted],
                'admin' => "lua-scripts/{$m->id}/edit",
            ],
            $m instanceof Tutorial => [
                'head' => 'new_tutorial', 'title' => $m->title, 'who' => $m->user?->name, 'text' => $m->excerpt ?: $m->content,
                'admin' => "tutorials/{$m->id}/edit",
            ],
            $m instanceof WikiArticle => [
                // War schon online: geändert, auch wenn er (im Admin-Bereich angelegt) noch keine Revision hatte
                'head' => $m->published_at || $m->revisions()->count() > 1 ? 'changed_wiki' : 'new_wiki',
                'title' => $m->title, 'who' => $m->user?->name, 'text' => $m->excerpt ?: $m->content,
                'admin' => "wiki-articles/{$m->id}/edit",
            ],
            $m instanceof Report => [
                'title' => $m->reportable instanceof Comment ? $m->reportable->body : $m->reportable?->title,
                'who' => $m->user?->name, 'text' => $m->description,
                'fields' => [__('staff_dm.reason') => in_array($m->reason, ['copyright', 'broken', 'inappropriate', 'spam', 'other'], true) ? __('messages.report_'.$m->reason) : null],
                'admin' => "reports/{$m->id}/edit", 'site' => self::target($m->reportable),
            ],
            $m instanceof TrackerPlayerReport => [
                'head' => 'new_player_report', 'title' => $m->player?->name_clean ?? $m->player?->name, 'who' => $m->reporter?->name, 'text' => $m->description,
                'admin' => "player-reports/{$m->id}", 'site' => $m->player ? self::site('tracker.player.show', $m->player) : null,
            ],
            // Die Bewerbung selbst lesen die Verwalter des Clans: hier nur, wer sich wo bewirbt
            $m instanceof ClanApplication => $m->clan ? [
                'title' => $m->clan->name, 'who' => $m->player_name, 'site' => self::site('clan.show', $m->clan->slug),
            ] : null,
            $m instanceof ClanProposal => [
                'head' => 'new_clan_proposal', 'title' => trim("{$m->tag_clean} {$m->name}"), 'who' => $m->user?->name, 'text' => $m->description,
                'admin' => "clan-proposals/{$m->id}",
            ],
            $m instanceof TrackerClaim => [
                'head' => 'new_claim', 'title' => self::claimed($m), 'who' => $m->user?->name, 'text' => $m->message,
                'admin' => "tracker-claims/{$m->id}",
            ],
            // ActivityLogger::contactSubmit() speichert den Betreff als „category“ und den Namen als „subject“
            $m instanceof ActivityLog => [
                'title' => $m->properties['category'] ?? null, 'who' => $m->properties['subject'] ?? null, 'fields' => [__('staff_dm.answer') => __('staff_dm.answer_mail')],
            ],
            $m instanceof BugTracker\Task => self::task($m, ['head' => 'new_bug', 'who' => $m->reporter?->name, 'text' => $m->description]),
            $m instanceof BugTracker\Comment => $m->task ? self::task($m->task, ['head' => 'new_bug_comment', 'who' => $m->user?->name, 'text' => $m->body]) : null,
            $m instanceof Ticket => self::ticket($m, 'new_tickets', $to),
            $m instanceof Message => $m->ticket ? self::ticket($m->ticket, 'new_ticket_reply', $to) : null,
            default => null,
        };
    }

    /** Nur für Teilnehmer und nur, solange etwas ungelesen ist. Der Text bleibt auf der Website, er ist privat. */
    private static function pm(PmMessage $m, User $to): ?array
    {
        $me = $m->conversation?->participants()->where('user_id', $to->id)->whereNull('left_at')->where('muted', false)->first();
        $new = $me ? $m->conversation->messages()->where('sender_id', '!=', $to->id)
            ->when($me->last_read_at, fn ($q, $read) => $q->where('created_at', '>', $read)) : null;
        $unread = $new?->count() ?? 0;
        // Nur die Anzahl: auch Dateinamen sind privat
        $files = $unread ? PmAttachment::whereIn('message_id', $new->select('id'))->whereNull('purged_at')->count() : 0;

        return $unread ? [
            'title' => $m->sender?->name, 'who' => $m->sender?->name,
            'fields' => [__('staff_dm.unread') => (string) $unread, __('staff_dm.files') => $files ? (string) $files : null],
            'site' => self::site('dm.show', $m->conversation_id),
        ] : null;
    }

    private static function scan(File $file): string
    {
        return match ($file->virus_clean) {
            true => __('staff_dm.scan_clean'),
            false => __('staff_dm.scan_infected').' '.str_replace('INFECTED:', '', (string) $file->virus_scan_result),
            default => __('staff_dm.scan_open'),
        };
    }

    private static function forum(ForumPost $post): ?array
    {
        $thread = $post->thread;
        if (! $thread?->category) {
            return null;
        }
        // Seite wie in ForumController::thread() (15 je Seite)
        $before = $thread->posts()->where('created_at', '<=', $post->created_at)->where('id', '<', $post->id)->count();
        $page = intdiv($before, 15) + 1;

        return [
            'head' => $before ? 'new_forum_reply' : 'new_forum_thread',
            'title' => $thread->title, 'who' => $post->user?->name, 'text' => $post->body,
            'fields' => [__('staff_dm.category') => $thread->category->translated_name],
            'site' => self::site('forum.thread', array_filter([$thread->category->slug, $thread->slug, 'page' => $page > 1 ? $page : null])).'#post-'.$post->id,
        ];
    }

    private static function task(BugTracker\Task $task, array $data): array
    {
        return $data + [
            'title' => '#'.$task->task_number.' '.$task->title,
            'fields' => [__('staff_dm.project') => $task->project?->name, __('staff_dm.severity') => $task->severity?->label()],
            'admin' => "bug-tracker/tasks/{$task->id}/edit",
            'site' => $task->project?->is_public ? route('bug.show', ['projectSlug' => $task->project->slug, 'number' => $task->task_number]) : null,
        ];
    }

    /** Support ist vertraulich: Nummer, Betreff und Name, nie der Text. Der Name darf keine E-Mail-Adresse sein. */
    private static function ticket(Ticket $ticket, string $head, User $to): ?array
    {
        $permission = $ticket->category?->required_permission;
        if ($permission && ! $to->isAdmin() && ! $to->can($permission)) {
            return null;
        }

        return [
            'head' => $head, 'title' => $ticket->display_id.' '.$ticket->subject,
            'who' => $ticket->user?->name ?? $ticket->discord_username ?? $ticket->guest_name,
            'fields' => [__('staff_dm.category') => $ticket->category?->name],
            'admin' => "support/tickets/{$ticket->id}/edit",
        ];
    }

    private static function claimed(TrackerClaim $claim): string
    {
        return match ($claim->claimable_type) {
            'player' => TrackerPlayer::find($claim->claimable_id)?->name_clean,
            'clan' => TrackerClan::find($claim->claimable_id)?->tag_clean,
            'server' => TrackerServer::find($claim->claimable_id)?->hostname_clean,
            default => null,
        } ?: '#'.$claim->claimable_id;
    }

    /** Öffentliche Seite eines Eintrags, falls es sie schon gibt. */
    private static function target(?Model $m): ?string
    {
        return match (true) {
            $m instanceof Comment => self::target($m->commentable),
            $m instanceof File => $m->status === 'approved' ? self::site('files.show', $m) : null,
            $m instanceof LuaScript => $m->status === 'approved' ? self::site('lua.show', $m) : null,
            $m instanceof Post => self::site('posts.show', $m),
            default => null,
        };
    }

    private static function site(string $route, mixed $parameters = []): string
    {
        return AdminUrl::website(route($route, $parameters, false));
    }

    /** @param array<string, ?string> $links */
    private static function payload(array $embed, array $links): array
    {
        // Discord nimmt höchstens 512 Zeichen je Link
        $buttons = collect($links)->filter(fn ($url) => $url && strlen($url) <= 512)
            ->map(fn ($url, $label) => ['type' => 2, 'style' => 5, 'label' => mb_substr($label, 0, 80), 'url' => $url])->values()->all();

        return array_filter([
            'embeds' => [$embed + ['footer' => ['text' => __('staff_dm.footer')]]],
            'components' => $buttons ? [['type' => 1, 'components' => $buttons]] : null,
        ]) + ['allowed_mentions' => ['parse' => []]];
    }

    /** Text eines Nutzers als reiner Text für ein Embed: gekürzt, ohne Adressen, Markdown wirkt nicht. */
    public static function text(?string $text, int $max): string
    {
        $text = mb_scrub((string) $text);
        // HTML und BBCode raus; „3 < 5“ bleibt
        $text = html_entity_decode(preg_replace(['~</?[a-z!][^<>]*>~i', '~\[/?(?:b|i|u|s|color|size|url|img|code|codeblock|quote|spoiler|list|hr|youtube|left|right|center)(?:[= ][^\]\n]*)?\]~i'], ' ', $text), ENT_QUOTES | ENT_HTML5);
        $text = trim(preg_replace('/[\s\p{Cc}\p{Cf}\p{Co}]+/u', ' ', $text));
        $text = preg_replace(['/[^\s@<>()\[\]"\']+@[\p{L}\d.-]+\.[\p{L}\d-]+/u', '/(?<!\d)(?:\d{1,3}\.){3}\d{1,3}(?!\d)/'], '[…]', $text);
        $text = preg_replace_callback('/(?<![\w:.])[0-9a-f]*:[0-9a-f:.]*:[0-9a-f.]*(?![\w:])/i',
            fn ($m) => filter_var(rtrim($m[0], '.'), FILTER_VALIDATE_IP) ? '[…]' : $m[0], $text);
        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)).'…';
        }

        return preg_replace('/[\\\\*_~`|<>#\[\]():@+-]/', '\\\\$0', $text);
    }
}

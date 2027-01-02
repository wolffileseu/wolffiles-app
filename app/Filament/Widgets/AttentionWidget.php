<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SymbolReview;
use App\Filament\Resources\ClanProposalResource;
use App\Filament\Resources\DemoResource;
use App\Filament\Resources\FileResource;
use App\Filament\Resources\LuaScriptResource;
use App\Filament\Resources\MissingTextureResource;
use App\Filament\Resources\PlayerReportResource;
use App\Filament\Resources\PmMessageReportResource;
use App\Filament\Resources\ReportResource;
use App\Filament\Resources\Support\TicketResource;
use App\Filament\Resources\TrackerClaimResource;
use App\Filament\Resources\WikiArticleResource;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * „Braucht Aufmerksamkeit": alle offenen Aufgaben auf einen Blick, mit Link.
 * Jede Zählung ist einzeln abgesichert – fehlt eine Tabelle, fällt nur die Kachel weg.
 */
class AttentionWidget extends Widget
{
    protected string $view = 'filament.widgets.attention';

    protected static ?int $sort = -9;

    protected int | string | array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    /** @return list<array{label:string,hint:string,count:int,url:?string,icon:string,color:string}> */
    protected function items(): array
    {
        $defs = [
            [FileResource::class, 'Uploads to review', 'Files waiting for approval', 'heroicon-o-inbox-arrow-down', 'amber',
                fn () => DB::table('files')->where('status', 'pending')->count(),
                ['filters' => ['status' => ['value' => 'pending']]]],
            [LuaScriptResource::class, 'Lua scripts', 'Scripts waiting for approval', 'heroicon-o-code-bracket', 'amber',
                fn () => DB::table('lua_scripts')->where('status', 'pending')->count(),
                ['filters' => ['status' => ['value' => 'pending']]]],
            [DemoResource::class, 'Demos', 'Demos waiting for approval', 'heroicon-o-film', 'amber',
                fn () => DB::table('demos')->where('status', 'pending')->count(), []],
            [WikiArticleResource::class, 'Wiki articles', 'Articles waiting for approval', 'heroicon-o-book-open', 'amber',
                fn () => DB::table('wiki_articles')->where('status', 'pending')->count(), []],
            [ReportResource::class, 'File reports', 'Reported files', 'heroicon-o-flag', 'red',
                fn () => DB::table('reports')->where('status', 'pending')->count(), []],
            [PlayerReportResource::class, 'Player reports', 'Reported players (tracker)', 'heroicon-o-exclamation-triangle', 'red',
                fn () => DB::table('tracker_player_reports')->where('status', 'pending')->count(), []],
            [PmMessageReportResource::class, 'Message reports', 'Reported private messages', 'heroicon-o-chat-bubble-left-ellipsis', 'red',
                fn () => DB::table('pm_message_reports')->whereIn('status', ['open', 'reviewing'])->count(), []],
            [TicketResource::class, 'Support tickets', 'Open tickets', 'heroicon-o-lifebuoy', 'sky',
                fn () => DB::table((new \App\Models\Support\Ticket)->getTable())->whereIn('status', ['new', 'open', 'pending', 'on_hold'])->count(), []],
            [TrackerClaimResource::class, 'Server claims', 'Ownership claims to check', 'heroicon-o-key', 'sky',
                fn () => DB::table('tracker_claims')->where('status', 'pending')->count(), []],
            [ClanProposalResource::class, 'Clan proposals', 'New clans suggested by users', 'heroicon-o-user-group', 'sky',
                fn () => DB::table('clan_proposals')->where('status', 'pending')->count(), []],
            [SymbolReview::class, 'Symbol review', 'Images flagged by the symbol scan', 'heroicon-o-eye', 'violet',
                fn () => DB::table('symbol_scan_images')->where('status', 'pending')->count(), []],
            [\App\Filament\Resources\UserResource::class, 'Spam suspects', 'Active profiles listed on stopforumspam.com', 'heroicon-o-shield-exclamation', 'red',
                fn () => DB::table('users')->where('is_active', true)->where('spam_score', '>=', \App\Services\Spam\StopForumSpam::threshold())->count(),
                ['filters' => ['spam_suspect' => ['isActive' => true], 'is_active' => ['value' => 1]]]],
            [MissingTextureResource::class, 'Missing textures', 'Textures no map provides yet', 'heroicon-o-photo', 'zinc',
                fn () => DB::table('missing_textures')->where('resolved', false)->count(), []],
            [null, 'Failed jobs (24h)', 'Background jobs that crashed', 'heroicon-o-bug-ant', 'red',
                fn () => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count(), []],
        ];

        $items = [];
        foreach ($defs as [$class, $label, $hint, $icon, $color, $count, $params]) {
            try {
                if ($class && method_exists($class, 'canAccess') && ! $class::canAccess()) {
                    continue;
                }
                $n = (int) Cache::remember('admin-attention:' . md5($label), 60, $count);
                $url = match (true) {
                    $class === null => null,
                    is_subclass_of($class, \Filament\Resources\Resource::class) => $class::getUrl('index', $params),
                    default => $class::getUrl($params),
                };
            } catch (\Throwable) {
                continue;
            }
            $items[] = [
                'label' => __($label),
                'hint' => __($hint),
                'count' => $n,
                'url' => $url,
                'icon' => $icon,
                'color' => $color,
            ];
        }

        // Offene Punkte zuerst, dann nach Anzahl
        usort($items, fn ($a, $b) => [$b['count'] > 0, $b['count']] <=> [$a['count'] > 0, $a['count']]);

        return $items;
    }

    protected function getViewData(): array
    {
        $items = $this->items();

        return [
            'items' => $items,
            'open' => array_sum(array_map(fn ($i) => $i['count'] > 0 ? 1 : 0, $items)),
        ];
    }
}

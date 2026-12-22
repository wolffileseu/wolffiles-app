<?php

namespace App\Filament;

use Filament\Navigation\NavigationGroup;

/**
 * Zentrale Menüstruktur des Admin-Bereichs. Die Resources behalten ihre alten
 * Gruppennamen ($navigationGroup); hier werden sie den neuen, zusammengefassten
 * Gruppen zugeordnet. Die Gruppen-Schlüssel sind englisch und werden beim
 * Rendern über lang/*.json übersetzt.
 */
class AdminNavigation
{
    /** neue Gruppe => [Icon, alte Gruppennamen] (Reihenfolge = Menüreihenfolge) */
    public const GROUPS = [
        'Files' => ['heroicon-o-folder', ['Files', 'BSP Viewer', 'Fast Download']],
        'Content' => ['heroicon-o-document-text', ['Content', 'Wiki & Tutorials', 'Forum']],
        'Community' => ['heroicon-o-user-group', ['Community', 'Clans', 'Moderation', 'PM System']],
        'Tracker' => ['heroicon-o-signal', ['Tracker', 'ETTV']],
        'Server hosting' => ['heroicon-o-server-stack', ['Server Hosting']],
        'Support' => ['heroicon-o-lifebuoy', ['Support', 'Bug Tracker']],
        'Analytics & Donations' => ['heroicon-o-chart-bar', ['Analytics', 'Donations']],
        'Settings' => ['heroicon-o-adjustments-horizontal', ['Settings']],
        'System' => ['heroicon-o-cpu-chip', ['System', 'Filament Shield']],
    ];

    /**
     * Eindeutige Menünamen, wo nach dem Zusammenlegen sonst zweimal „Files“,
     * „Clans“, „Reports“ … im selben Menü stünden.
     */
    public const LABELS = [
        \App\Filament\Resources\CategoryResource::class => 'File categories',
        \App\Filament\Resources\FastDlFileResource::class => 'FastDL files',
        \App\Filament\Resources\FastDlDirectoryResource::class => 'FastDL directories',
        \App\Filament\Resources\FastDlGameResource::class => 'FastDL games',
        \App\Filament\Resources\FastDlClanResource::class => 'FastDL clans',
        \App\Filament\Pages\FastDlMonitor::class => 'FastDL monitor',
        \App\Filament\Resources\ReportResource::class => 'File reports',
        \App\Filament\Resources\PmMessageReportResource::class => 'Message reports',
        \App\Filament\Resources\PmConversationResource::class => 'PM conversations',
        \App\Filament\Resources\PmAdminAccessLogResource::class => 'PM audit log',
        \App\Filament\Resources\PmEvidenceSnapshotResource::class => 'PM evidence snapshots',
        \App\Filament\Resources\ClanApiKeyResource::class => 'Clan API keys',
        \App\Filament\Resources\ClanMemberBlockResource::class => 'Clan member blocks',
        \App\Filament\Resources\Support\CategoryResource::class => 'Ticket categories',
        \App\Filament\Resources\BugTracker\CategoryResource::class => 'Bug categories',
        \App\Filament\Resources\BugTracker\ProjectResource::class => 'Bug projects',
        \App\Filament\Resources\BugTracker\TagResource::class => 'Bug tags',
        \App\Filament\Resources\BugTracker\TaskResource::class => 'Bug tasks',
        \App\Filament\Resources\ForumCategoryResource::class => 'Forum categories',
        \App\Filament\Resources\TrackerGameResource::class => 'Tracker games',
        \App\Filament\Resources\EventResource::class => 'ETTV events',
        \App\Filament\Resources\EttvSlotResource::class => 'ETTV server slots',
    ];

    /** Eindeutige Modellnamen (Rollen-Editor, Breadcrumbs, „… erstellen“). */
    public const MODEL_LABELS = [
        \App\Filament\Resources\CategoryResource::class => 'file category',
        \App\Filament\Resources\Support\CategoryResource::class => 'ticket category',
        \App\Filament\Resources\BugTracker\CategoryResource::class => 'bug category',
        \App\Filament\Resources\BugTracker\ProjectResource::class => 'bug project',
        \App\Filament\Resources\BugTracker\TagResource::class => 'bug tag',
        \App\Filament\Resources\BugTracker\TaskResource::class => 'bug task',
        \App\Filament\Resources\ForumCategoryResource::class => 'forum category',
        \App\Filament\Resources\FastDlFileResource::class => 'FastDL file',
        \App\Filament\Resources\FastDlDirectoryResource::class => 'FastDL directory',
        \App\Filament\Resources\FastDlGameResource::class => 'FastDL game',
        \App\Filament\Resources\FastDlClanResource::class => 'FastDL clan',
        \App\Filament\Resources\TrackerGameResource::class => 'tracker game',
        \App\Filament\Resources\ReportResource::class => 'file report',
        \App\Filament\Resources\PmMessageReportResource::class => 'message report',
    ];

    public static function modelLabelFor(string $class): ?string
    {
        return self::MODEL_LABELS[$class] ?? null;
    }

    public static function labelFor(string $class): ?string
    {
        return self::LABELS[$class] ?? null;
    }

    public static function groupFor(mixed $old): mixed
    {
        if (! is_string($old) || $old === '') {
            return $old;
        }
        foreach (self::GROUPS as $new => [, $olds]) {
            if (in_array($old, $olds, true)) {
                return $new;
            }
        }

        return $old;
    }

    /** @return array<string, NavigationGroup> */
    public static function navigationGroups(): array
    {
        $groups = [];
        foreach (self::GROUPS as $key => [$icon]) {
            $groups[$key] = NavigationGroup::make()
                ->label(fn (): string => __($key))
                ->icon($icon)
                ->collapsed(false);
        }

        return $groups;
    }
}

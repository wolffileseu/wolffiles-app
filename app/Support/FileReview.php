<?php

namespace App\Support;

use App\Models\File;
use App\Models\User;
use App\Services\DiscordWebhookService;
use App\Services\SocialMedia\SocialMediaService;
use Illuminate\Support\Collection;

/** Prüfen, Freigeben und Ablehnen von Uploads im Admin-Bereich: Liste, Bearbeiten-Seite und Sammelaktionen. */
class FileReview
{
    /** Fertige Ablehnungsgründe, Texte in lang/{sprache}/review.php. Das Handbuch zeigt dieselben. */
    public const REASONS = ['duplicate', 'broken', 'virus', 'commercial', 'cheat', 'unclear', 'offtopic', 'author', 'content'];

    private const PROGRAMS = ['exe', 'dll', 'bat', 'cmd', 'com', 'scr', 'msi', 'ps1', 'vbs', 'sh'];

    /** Dateien, die zum gekauften oder offiziell verteilten Spiel gehören */
    private const ORIGINALS = '/^(pak[0-9]\.pk3|mp_bin\.pk3|mp_pak[0-9a-z]+\.pk3|sp_pak[0-9a-z]+\.pk3|pak00[0-9]\.pk4)$/i';

    /** @return 'clean'|'found'|'error'|'open' */
    public static function virusState(File $file): string
    {
        return match (true) {
            $file->virus_clean === true => 'clean',
            $file->virus_clean === false => 'found',
            $file->virus_scan_result === ClamAv::WAITING => 'open',
            filled($file->virus_scan_result) => 'error',
            default => 'open',
        };
    }

    /** Ein Virenfund wird nie freigegeben, auch nicht in einer Sammelaktion. */
    public static function approve(File $file): bool
    {
        $file->refresh();
        if ($file->status !== 'pending' || self::virusState($file) === 'found') {
            return false;
        }
        $file->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'published_at' => $file->published_at ?? now(),
        ]);
        DiscordWebhookService::notifyFileApproved($file);
        app(SocialMediaService::class)->broadcastFileApproved($file);

        return true;
    }

    /** Darf nicht online gehen: wartet oder ist abgelehnt, und die Virenprüfung hat etwas gefunden. */
    public static function blocked(File $file): bool
    {
        $now = $file->fresh();

        return $now !== null && $now->status !== 'approved' && self::virusState($now) === 'found';
    }

    public static function reject(File $file, string $reason): bool
    {
        $file->refresh();

        return $file->status === 'pending' && $file->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);
    }

    /** Sprache für den Ablehnungsgrund: die des Hochladers; bei mehreren nur, wenn alle dieselbe haben. */
    public static function reasonLocale(iterable $files): string
    {
        $locales = collect($files)->map(fn (File $f) => $f->user?->locale)->unique();
        $locale = $locales->count() === 1 ? $locales->first() : null;

        return is_string($locale) && is_file(lang_path($locale.'/review.php')) ? $locale : 'en';
    }

    /** @return array<string, string> Kennung => Kurzname in der Sprache des Moderators */
    public static function reasonOptions(): array
    {
        return collect(self::REASONS)->mapWithKeys(fn ($r) => [$r => __('review.reason.'.$r.'.label')])->all();
    }

    /** Andere Einträge mit derselben Datei oder demselben Datei- oder Map-Namen. */
    public static function similar(File $file): Collection
    {
        return File::query()->whereKeyNot($file->id)->where('status', '!=', 'rejected')->where(function ($q) use ($file) {
            foreach (['file_hash', 'file_name', 'map_name'] as $field) {
                filled($file->$field) && $q->orWhere($field, $file->$field);
            }
            $q->orWhereRaw('1 = 0');
        })->orderByDesc('id')->limit(10)->get(['id', 'slug', 'title', 'version', 'file_name', 'file_hash', 'map_name', 'status'])
            ->each(fn (File $f) => $f->setAttribute('same_file', filled($file->file_hash) && $f->file_hash === $file->file_hash));
    }

    /** Inhalt des Archivs, wie ihn die Analyse nach dem Upload gespeichert hat; enthaltene pk3 mit ihrem eigenen Inhalt. */
    public static function contents(File $file): array
    {
        $meta = (array) $file->extracted_metadata;
        $groups = ['' => (array) ($meta['file_list'] ?? [])] + (array) ($meta['pk3_contents'] ?? []);
        $names = collect($groups)->flatten(1)->map(fn ($f) => (string) ($f['name'] ?? ''))->push((string) $file->file_name)->filter();
        $base = fn (string $n) => basename(str_replace('\\', '/', $n));

        return [
            'groups' => array_filter($groups),
            'count' => collect($groups)->sum(fn ($g) => count((array) $g)),
            'programs' => $names->filter(fn ($n) => in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), self::PROGRAMS, true))->map($base)->unique()->values()->all(),
            'originals' => $names->map($base)->filter(fn ($n) => preg_match(self::ORIGINALS, $n))->unique()->values()->all(),
            'error' => $meta['analysis_error'] ?? null,
        ];
    }

    public static function canReview(?User $user): bool
    {
        return (bool) $user?->can('update', new File);
    }
}

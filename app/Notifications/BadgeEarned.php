<?php

namespace App\Notifications;

use App\Models\Badge;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Ein oder mehrere neue Abzeichen, immer in einer Benachrichtigung. */
class BadgeEarned extends Notification
{
    use Queueable;

    /** @param Badge[] $badges */
    public function __construct(public array $badges) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $data = [
            'type' => 'badge_earned',
            'actor_name' => config('app.name'),
            'badges' => array_map(fn (Badge $b) => ['slug' => $b->slug, 'name' => $b->name], $this->badges),
            'url' => route('achievements.index', [], false),
        ];

        // message: Sprache des Empfängers beim Speichern. Glocke und Liste zeigen text().
        return $data + ['message' => self::text($data)];
    }

    /** Text in der Sprache des Lesers. Alte Einträge ohne Liste behalten ihren gespeicherten Text. */
    public static function text(array $data): string
    {
        $badges = $data['badges'] ?? [];
        if (! $badges) {
            return (string) ($data['message'] ?? '');
        }
        $names = array_map(fn (array $b) => (new Badge)->forceFill($b)->label(), $badges);

        return count($names) === 1
            ? __('badges.earned_notice', ['name' => $names[0]])
            : __('badges.several_earned', ['count' => count($names)]).' '.implode(', ', $names);
    }
}

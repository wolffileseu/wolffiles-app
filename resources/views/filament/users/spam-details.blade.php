@php
    /** @var \App\Models\User $record */
    $record = $getRecord();
    $threshold = \App\Services\Spam\StopForumSpam::threshold();
    $d = $record->spam_details ?? [];
    $score = $record->spam_score;
    $logs = \Illuminate\Support\Facades\DB::table('activity_logs')->where('user_id', $record->id);
    $regIp = (clone $logs)->whereNotNull('ip_address')->orderByRaw("action = 'register' desc")->orderBy('id')->value('ip_address');
    $ipCount = $regIp ? \Illuminate\Support\Facades\DB::table('activity_logs')->where('ip_address', $regIp)->where('action', 'register')->distinct()->count('user_id') : 0;
    $comments = \Illuminate\Support\Facades\DB::table('comments')->where('user_id', $record->id)->count();
    $actions = (clone $logs)->count();
    $nameLooksRandom = (bool) preg_match('/^[a-z]{8,14}$/', $record->name) && ! preg_match('/[aeiou]{2}|(?:er|en|an|in|on|th|ch)/', $record->name);
    $sources = [
        'ip' => [__('IP address'), $regIp],
        'email' => [__('E-mail address'), $record->email],
        'username' => [__('Username'), $record->name],
    ];
    $reasons = [];
    foreach ($sources as $key => [$label, $value]) {
        $r = $d[$key] ?? null;
        if (! empty($r['appears'])) {
            $reasons[] = [
                'bad' => ($r['confidence'] ?? 0) >= $threshold,
                'text' => __(':what was reported :n× as spam on stopforumspam.com, last on :date (confidence :conf %).', [
                    'what' => $label,
                    'n' => $r['frequency'] ?? '?',
                    'date' => isset($r['lastseen']) ? \Illuminate\Support\Carbon::parse($r['lastseen'])->format('d.m.Y') : '?',
                    'conf' => round((float) ($r['confidence'] ?? 0), 1),
                ]),
            ];
        }
    }
@endphp

<div class="space-y-4 text-sm">
    <div class="flex flex-wrap items-center gap-3">
        <span @class([
            'rounded-full px-3 py-1 text-base font-bold',
            'bg-red-500/15 text-red-400 ring-1 ring-red-500/30' => $score !== null && $score >= $threshold,
            'bg-amber-500/15 text-amber-400 ring-1 ring-amber-500/30' => $score !== null && $score > 0 && $score < $threshold,
            'bg-emerald-500/15 text-emerald-400 ring-1 ring-emerald-500/30' => $score !== null && $score == 0,
            'bg-white/5 text-zinc-400 ring-1 ring-white/10' => $score === null,
        ])>{{ $score === null ? __('Not checked yet') : __('Spam score: :score %', ['score' => rtrim(rtrim(number_format($score, 1, ',', ''), '0'), ',')]) }}</span>
        @if ($record->spam_checked_at)
            <span class="text-gray-500 dark:text-zinc-400">{{ __('Checked with stopforumspam.com on :date', ['date' => $record->spam_checked_at->format('d.m.Y H:i')]) }}</span>
        @endif
        <span class="text-gray-500 dark:text-zinc-400">· {{ __('Threshold: :t %', ['t' => $threshold]) }}</span>
    </div>

    <div>
        <p class="mb-1 font-semibold text-gray-950 dark:text-white">{{ __('Reasons') }}</p>
        <ul class="space-y-1">
            @forelse ($reasons as $r)
                <li class="flex gap-2"><span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-red-500' => $r['bad'], 'bg-amber-400' => ! $r['bad']])></span><span>{{ $r['text'] }}</span></li>
            @empty
                <li class="flex gap-2"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-emerald-400"></span><span>{{ __('Neither IP, e-mail nor username are listed on stopforumspam.com.') }}</span></li>
            @endforelse
            @if ($ipCount > 1)
                <li class="flex gap-2"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-400"></span><span>{{ __(':n accounts were registered from the same IP address.', ['n' => $ipCount]) }}</span></li>
            @endif
            @if ($nameLooksRandom)
                <li class="flex gap-2"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-400"></span><span>{{ __('The username looks like random letters.') }}</span></li>
            @endif
            @if (! $record->last_login_at && $record->total_uploads == 0 && $comments == 0)
                <li class="flex gap-2"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-400"></span><span>{{ __('Never logged in, no uploads and no comments since registration.') }}</span></li>
            @endif
        </ul>
    </div>

    <div class="grid grid-cols-1 gap-2 md:grid-cols-3">
        @foreach ($sources as $key => [$label, $value])
            @php $r = $d[$key] ?? null; @endphp
            <div class="rounded-lg bg-gray-50 p-3 ring-1 ring-gray-200 dark:bg-white/[0.03] dark:ring-white/5">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-zinc-500">{{ $label }}</div>
                <div class="mt-0.5 truncate font-mono text-gray-950 dark:text-white" title="{{ $value }}">{{ $value ?: '—' }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-zinc-400">
                    @if ($r && ! empty($r['appears']))
                        {{ __(':n reports', ['n' => $r['frequency'] ?? 0]) }} · {{ round((float) ($r['confidence'] ?? 0), 1) }} %
                        @if (! empty($r['country'])) · {{ strtoupper($r['country']) }} @endif
                    @elseif ($r !== null || ($d && $value))
                        {{ __('not listed') }}
                    @else
                        {{ __('not checked') }}
                    @endif
                </div>
                @if ($value)
                    <a href="https://www.stopforumspam.com/search?q={{ urlencode($value) }}" target="_blank" rel="noopener noreferrer"
                       class="mt-1 inline-block text-xs text-amber-500 hover:underline">{{ __('Show on stopforumspam.com') }} ↗</a>
                @endif
            </div>
        @endforeach
    </div>

    <p class="text-xs text-gray-500 dark:text-zinc-500">
        {{ __('Registered :date', ['date' => $record->created_at?->format('d.m.Y H:i')]) }} ·
        {{ __('Last login: :date', ['date' => $record->last_login_at?->format('d.m.Y H:i') ?? __('never')]) }} ·
        {{ __(':n uploads, :c comments, :a logged actions', ['n' => (int) $record->total_uploads, 'c' => $comments, 'a' => $actions]) }}
    </p>
</div>

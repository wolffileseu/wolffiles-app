<x-layouts.wiki :title="__('site.recent_changes')" :article="null" page-type="article">
    <h1 class="wiki-firstheading">{{ __('site.recent_changes') }}</h1>
    <div class="wiki-subtitle">{{ __('site.all_edits_of_the_last_n_days', ['n' => $days]) }}</div>

    <div class="wiki-bodycontent">
        <form method="GET" style="margin-bottom: 1rem;">
            <label>{{ __('site.period') }}
                <select name="days" onchange="this.form.submit()">
                    @foreach([7, 14, 30, 60, 90, 365] as $d)
                        <option value="{{ $d }}" {{ $days == $d ? 'selected' : '' }}>{{ __('site.n_days', ['n' => $d]) }}</option>
                    @endforeach
                </select>
            </label>
        </form>

        @if($revisions->isEmpty())
            <p>{{ __('site.no_changes_in_the_chosen_period') }}</p>
        @else
            <div class="wiki-tablewrap" tabindex="0"><table class="wiki-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th style="width: 8rem;">{{ __('site.date') }}</th>
                        <th>{{ __('site.article') }}</th>
                        <th>{{ __('site.editor') }}</th>
                        <th>{{ __('site.summary_of_the_change') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($revisions as $rev)
                        <tr>
                            <td style="white-space: nowrap; font-size: 12px;">
                                {{ $rev->created_at->format('d.m.Y H:i') }}
                            </td>
                            <td>
                                @if($rev->article)
                                    <a href="{{ route('wiki.show', $rev->article->slug) }}">{{ $rev->article->localizedTitle() }}</a>
                                    <small>{{ __('site.rev_n', ['n' => $rev->revision_number]) }} {{ strtoupper((string) $rev->locale) }}</small>
                                @else
                                    <em>{{ __('site.title_deleted', ['title' => $rev->title]) }}</em>
                                @endif
                            </td>
                            <td>{{ $rev->user?->display_name ?? '?' }}</td>
                            <td style="font-size: 12px; color: var(--wiki-text-muted);">
                                {{ $rev->change_summary ?: '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
</x-layouts.wiki>

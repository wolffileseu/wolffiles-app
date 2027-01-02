<x-layouts.wiki :title="__('site.version_history_title', ['title' => $article->localizedTitle()])" :article="$article" active-tab="history" page-type="article">
    <h1 class="wiki-firstheading">{{ __('site.version_history_title', ['title' => $article->localizedTitle()]) }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.all_edits_pick_2_versions_to_compare_or_click') }}
    </div>

    <div class="wiki-bodycontent">
        @if($revisions->isEmpty())
            <p>{{ __('site.no_revisions_yet') }}</p>
        @else
            <form id="diff-form" method="GET" action="" style="margin-bottom: 1rem;">
                <button type="button" id="diff-submit"
                        style="background: var(--wiki-link); color: var(--wiki-bg); border: none; padding: 0.4rem 1rem; cursor: pointer; border-radius: 3px; font-weight: bold;">
                    📊 {{ __('site.compare_selected_versions') }}
                </button>
                <span style="margin-left: 1rem; font-size: 12px; color: var(--wiki-text-muted);">
                    {{ __('site.pick_exactly_2_boxes') }}
                </span>
            </form>

            <div class="wiki-tablewrap" tabindex="0"><table class="wiki-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th style="width: 3rem;">{{ __('site.diff_word') }}</th>
                        <th style="width: 5rem;">{{ __('messages.version') }}</th>
                        <th style="width: 11rem;">{{ __('site.date') }}</th>
                        <th>{{ __('site.editor') }}</th>
                        <th>{{ __('site.summary_of_the_change') }}</th>
                        <th style="width: 6rem;">{{ __('site.action_singular') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($revisions as $rev)
                        <tr>
                            <td style="text-align: center;">
                                <input type="checkbox" class="diff-check" value="{{ $rev->revision_number }}">
                            </td>
                            <td><strong>#{{ $rev->revision_number }}</strong> @if($rev->locale)<small>{{ strtoupper($rev->locale) }}</small>@endif</td>
                            <td>{{ $rev->created_at->format('d.m.Y H:i') }}</td>
                            <td>{{ $rev->user?->display_name ?? __('site.unknown_lower') }}</td>
                            <td>
                                @if($rev->change_summary)
                                    <em>{{ $rev->change_summary }}</em>
                                @else
                                    <span style="color: var(--wiki-text-muted);">—</span>
                                @endif
                            </td>
                            <td>
                                @auth
                                    @can('update', $article)
                                        <form method="POST" action="{{ route('wiki.restore', [$article->slug, $rev->revision_number]) }}"
                                              style="display: inline;"
                                              onsubmit="return confirm(@js(__('site.set_this_revision_as_the_current_version')))">
                                            @csrf
                                            <button type="submit"
                                                    style="background: transparent; color: var(--wiki-link); border: 1px solid var(--wiki-border); padding: 2px 8px; cursor: pointer; border-radius: 2px; font-size: 12px;">
                                                ↶ {{ __('site.restore') }}
                                            </button>
                                        </form>
                                    @endcan
                                @endauth
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>

            {{ $revisions->links() }}
        @endif
    </div>

    <script>
        document.getElementById('diff-submit')?.addEventListener('click', function() {
            const checked = Array.from(document.querySelectorAll('.diff-check:checked'));
            if (checked.length !== 2) {
                alert(@js(__('site.please_pick_exactly_2_versions')));
                return;
            }
            const nums = checked.map(c => parseInt(c.value)).sort((a, b) => a - b);
            const slug = @json($article->slug);
            window.location.href = `/wiki/${slug}/diff/${nums[0]}/${nums[1]}`;
        });

        // Max 2 Checkboxes
        document.querySelectorAll('.diff-check').forEach(cb => {
            cb.addEventListener('change', function() {
                const checked = document.querySelectorAll('.diff-check:checked');
                if (checked.length > 2) {
                    this.checked = false;
                    alert(@js(__('site.no_more_than_2_versions_can_be_compared')));
                }
            });
        });
    </script>
</x-layouts.wiki>

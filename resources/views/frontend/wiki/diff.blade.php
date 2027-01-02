<x-layouts.wiki :title="__('site.diff_title', ['title' => $article->localizedTitle()])" :article="$article" active-tab="history" page-type="article">
    <h1 class="wiki-firstheading">{{ __('site.diff_title', ['title' => $article->localizedTitle()]) }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.comparison_of_revision_a_b', ['a' => $left->revision_number, 'b' => $right->revision_number]) }}
    </div>

    <div class="wiki-bodycontent">
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem; font-size: 13px;">
            <div style="background: var(--wiki-bg-alt); padding: 0.75rem; border-radius: 3px; border-left: 3px solid #b91c1c;">
                <strong>{{ __('site.revision_n', ['n' => $left->revision_number]) }}</strong> {{ __('site.old') }}<br>
                {{ $left->created_at->format('d.m.Y H:i') }} — {{ $left->user?->display_name ?? '?' }}<br>
                @if($left->change_summary)
                    <em style="color: var(--wiki-text-muted);">{{ $left->change_summary }}</em>
                @endif
            </div>
            <div style="background: var(--wiki-bg-alt); padding: 0.75rem; border-radius: 3px; border-left: 3px solid #15803d;">
                <strong>{{ __('site.revision_n', ['n' => $right->revision_number]) }}</strong> {{ __('site.new') }}<br>
                {{ $right->created_at->format('d.m.Y H:i') }} — {{ $right->user?->display_name ?? '?' }}<br>
                @if($right->change_summary)
                    <em style="color: var(--wiki-text-muted);">{{ $right->change_summary }}</em>
                @endif
            </div>
        </div>

        <div style="margin-bottom: 1rem; padding: 0.5rem 0.75rem; background: var(--wiki-bg-alt); border-radius: 3px; font-size: 13px;">
            <span style="color: #16a34a;">+{{ __('site.diff_added', ['n' => $stats['added']]) }}</span>
            &nbsp;·&nbsp;
            <span style="color: #dc2626;">−{{ __('site.diff_removed', ['n' => $stats['removed']]) }}</span>
            &nbsp;·&nbsp;
            <span style="color: var(--wiki-text-muted);">{{ __('site.diff_unchanged', ['n' => $stats['unchanged']]) }}</span>
            &nbsp;·&nbsp;
            <a href="{{ route('wiki.history', $article->slug) }}">← {{ __('site.back_to_version_history') }}</a>
        </div>

        <div style="overflow-x: auto;">
            {!! $diffHtml !!}
        </div>
    </div>
</x-layouts.wiki>

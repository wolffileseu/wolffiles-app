<x-layouts.wiki :title="__('site.discussion_title', ['title' => $article->title])" :article="$article" active-tab="read" page-type="talk">
    <h1 class="wiki-firstheading">{{ __('site.discussion_title', ['title' => $article->title]) }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.discussions_about_the_article') }}
        <a href="{{ route('wiki.show', $article->slug) }}">{{ $article->title }}</a>
    </div>

    <div class="wiki-bodycontent">
        @if(session('success'))
            <div style="padding: 0.6rem 1rem; background: #14532d; color: #bbf7d0; border-radius: 4px; margin-bottom: 1rem;">
                ✅ {{ session('success') }}
            </div>
        @endif

        <div style="margin-bottom: 1.5rem;">
            @auth
                <a href="{{ route('wiki.talk.new', $article->slug) }}"
                   style="display: inline-block; padding: 0.5rem 1rem; background: var(--wiki-link); color: var(--wiki-bg); text-decoration: none; border-radius: 3px; font-weight: bold;">
                    💬 {{ __('site.start_new_discussion') }}
                </a>
            @else
                <em>{{ __('site.must_be') }} <a href="{{ route('login') }}">{{ __('site.logged_in_word') }}</a> {{ __('site.to_start_discussion') }}</em>
            @endauth
        </div>

        @if($threads->isEmpty())
            <p style="color: var(--wiki-text-muted);">{{ __('site.no_discussions_about_this_article_yet') }}</p>
        @else
            @foreach($threads as $thread)
                <article id="thread-{{ $thread->id }}"
                         style="margin-bottom: 1.5rem; border: 1px solid var(--wiki-border); background: var(--wiki-bg-alt); border-radius: 4px;">

                    <header style="padding: 0.75rem 1rem; border-bottom: 1px solid var(--wiki-border-soft); display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                        @if($thread->is_pinned)
                            <span title="{{ __('site.pinned') }}" style="color: var(--wiki-link);">📌</span>
                        @endif
                        @if($thread->is_resolved)
                            <span title="{{ __('site.resolved') }}" style="color: #86efac;">✓</span>
                        @endif
                        <strong style="flex: 1; {{ $thread->is_resolved ? 'text-decoration: line-through; opacity: 0.6;' : '' }}">
                            {{ $thread->title }}
                        </strong>
                        <small style="color: var(--wiki-text-muted);">
                            {{ __('site.thread_summary', ['count' => $thread->messages->count(), 'when' => $thread->last_reply_at?->diffForHumans() ?? '?']) }}
                            · zuletzt {{ $thread->last_reply_at?->diffForHumans() ?? '?' }}
                        </small>

                        @auth
                            @if(auth()->user()->hasRole('admin') || auth()->id() === $thread->created_by)
                                <form method="POST" action="{{ route('wiki.talk.resolve', [$article->slug, $thread->id]) }}" style="display: inline;">
                                    @csrf
                                    <button type="submit" title="{{ __('site.toggle_resolved') }}"
                                            style="background: transparent; border: 1px solid var(--wiki-border); color: var(--wiki-link); padding: 2px 8px; cursor: pointer; border-radius: 2px; font-size: 12px;">
                                        {{ $thread->is_resolved ? __('site.reopen') : ('✓ '.__('site.resolved')) }}
                                    </button>
                                </form>
                            @endif
                            @if(auth()->user()->hasRole('admin'))
                                <form method="POST" action="{{ route('wiki.talk.pin', [$article->slug, $thread->id]) }}" style="display: inline;">
                                    @csrf
                                    <button type="submit" style="background: transparent; border: 1px solid var(--wiki-border); color: var(--wiki-link); padding: 2px 8px; cursor: pointer; border-radius: 2px; font-size: 12px;">
                                        {{ $thread->is_pinned ? __('site.unpin') : ('📌 '.__('site.pin')) }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('wiki.talk.delete', [$article->slug, $thread->id]) }}"
                                      style="display: inline;" onsubmit="return confirm(@js(__('site.delete_thread')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" style="background: transparent; border: 1px solid #b91c1c; color: #fca5a5; padding: 2px 8px; cursor: pointer; border-radius: 2px; font-size: 12px;">
                                        🗑 {{ __('messages.delete') }}
                                    </button>
                                </form>
                            @endif
                        @endauth
                    </header>

                    <div style="padding: 0;">
                        @foreach($thread->messages as $msg)
                            <div id="msg-{{ $msg->id }}"
                                 style="padding: 0.75rem 1rem; border-bottom: 1px solid var(--wiki-border-soft); {{ $msg->reply_to_id ? 'margin-left: 2rem; background: rgba(0,0,0,0.1);' : '' }}">
                                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 0.4rem; font-size: 12px;">
                                    <div>
                                        <strong style="color: var(--wiki-link);">{{ $msg->user?->name ?? 'Unbekannt' }}</strong>
                                        <span style="color: var(--wiki-text-muted); margin-left: 0.5rem;">{{ $msg->created_at->diffForHumans() }}</span>
                                    </div>
                                    @auth
                                        @if(auth()->user()->hasRole('admin'))
                                            <form method="POST" action="{{ route('wiki.talk.delete_msg', [$article->slug, $msg->id]) }}"
                                                  style="display: inline;" onsubmit="return confirm(@js(__('site.delete_message')))">
                                                @csrf @method('DELETE')
                                                <button type="submit" style="background: transparent; border: none; color: #fca5a5; cursor: pointer; font-size: 11px;">🗑</button>
                                            </form>
                                        @endif
                                    @endauth
                                </div>
                                <div class="wiki-bodycontent">{!! $msg->content_html ?: e($msg->wikitext) !!}</div>
                            </div>
                        @endforeach

                        @auth
                            @if(!$thread->is_resolved)
                                <form method="POST" action="{{ route('wiki.talk.reply', [$article->slug, $thread->id]) }}"
                                      style="padding: 0.75rem 1rem; background: rgba(0,0,0,0.15);">
                                    @csrf
                                    <textarea name="wikitext" required rows="3"
                                              placeholder="{{ __('site.write_a_reply_wikitext_works') }}"
                                              style="width: 100%; background: var(--wiki-bg); border: 1px solid var(--wiki-border); color: var(--wiki-text); padding: 0.5rem; border-radius: 3px; font-family: ui-monospace, monospace; font-size: 13px;"></textarea>
                                    <button type="submit"
                                            style="margin-top: 0.4rem; background: var(--wiki-link); color: var(--wiki-bg); border: none; padding: 0.3rem 0.9rem; border-radius: 3px; cursor: pointer; font-size: 13px; font-weight: bold;">
                                        {{ __('site.reply') }}
                                    </button>
                                </form>
                            @endif
                        @endauth
                    </div>
                </article>
            @endforeach

            {{ $threads->links() }}
        @endif
    </div>
</x-layouts.wiki>

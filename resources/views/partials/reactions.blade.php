{{-- Reaktionen (Forum-Beitrag, News, Kommentar).
     @include('partials.reactions', ['reactable' => $model, 'compact' => false, 'align' => 'end']) --}}
@php
    $types = \App\Models\Reaction::TYPES;
    $summary = $reactable->reactionSummary(auth()->id());
    $compact = $compact ?? false;
    $align = ($align ?? 'end') === 'start' ? 'justify-start' : 'justify-end';
@endphp
<div class="{{ $compact ? 'mt-2' : 'mt-5' }} flex flex-wrap items-center {{ $align }} gap-2"
     x-data="{
        reactions: @js((object) $summary),
        types: @js($types),
        open: false,
        busy: false,
        loggedIn: @js(auth()->check()),
        loginUrl: @js(route('login')),
        url: @js(route('reactions.toggle', [\App\Models\Reaction::slugFor($reactable), $reactable->getKey()])),
        async toggle(key) {
            this.open = false;
            if (!this.loggedIn) { window.location = this.loginUrl; return; }
            if (this.busy) return;
            this.busy = true;
            const prev = JSON.parse(JSON.stringify(this.reactions));
            const r = this.reactions[key];
            if (r && r.mine) {
                r.count--; r.mine = false;
                if (r.count <= 0) delete this.reactions[key];
            } else if (r) {
                r.count++; r.mine = true;
            } else {
                this.reactions[key] = { emoji: this.types[key], count: 1, names: [], mine: true };
            }
            try {
                const res = await fetch(this.url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({ reaction: key }),
                });
                if (!res.ok) throw new Error(res.status);
                const data = await res.json();
                this.reactions = Array.isArray(data.reactions) ? {} : data.reactions;
            } catch (e) {
                this.reactions = prev;
            } finally {
                this.busy = false;
            }
        },
        ordered() {
            return Object.keys(this.types).filter(k => this.reactions[k]).map(k => [k, this.reactions[k]]);
        },
        tip(r) {
            if (!r.names || !r.names.length) return '';
            const more = r.count - r.names.length;
            return r.names.join(', ') + (more > 0 ? ' +' + more : '');
        },
     }">

    <template x-for="[key, r] in ordered()" :key="key">
        <button type="button" @click="toggle(key)" :title="tip(r)"
                class="inline-flex items-center rounded-full border transition select-none {{ $compact ? 'gap-1.5 px-2 py-0.5 text-xs' : 'gap-2 px-3 py-1 text-sm' }}"
                :class="r.mine
                    ? 'border-blue-500/70 bg-blue-500/15 text-white'
                    : 'border-gray-600 bg-gray-800 text-gray-300 hover:border-gray-500 hover:bg-gray-700'">
            <span class="{{ $compact ? 'text-base' : 'text-lg' }} leading-none" x-text="r.emoji"></span>
            <span class="font-medium tabular-nums" x-text="r.count"></span>
        </button>
    </template>

    <div class="relative" @click.outside="open = false" @keydown.escape.window="open = false">
        <button type="button" @click="loggedIn ? (open = !open) : (window.location = loginUrl)"
                class="inline-flex items-center gap-1 rounded-full border border-gray-700 bg-gray-800/60 {{ $compact ? 'px-2 py-0.5 text-xs' : 'px-3 py-1 text-sm' }} text-gray-400 hover:border-gray-500 hover:text-white transition"
                title="{{ auth()->check() ? __('messages.forum_react') : __('messages.forum_react_login') }}">
            <i class="far fa-face-smile"></i><span class="text-xs leading-none">+</span>
        </button>
        <div x-show="open" x-cloak x-transition.opacity.duration.100ms
             class="absolute bottom-full {{ $align === 'justify-start' ? 'left-0' : 'right-0' }} z-30 mb-2 flex gap-1 rounded-full border border-gray-600 bg-gray-900 px-2 py-1.5 shadow-xl">
            @foreach($types as $key => $emoji)
                <button type="button" @click="toggle('{{ $key }}')"
                        class="rounded-full px-1.5 py-0.5 text-xl leading-none transition hover:scale-125 hover:bg-gray-700"
                        :class="reactions['{{ $key }}']?.mine ? 'bg-blue-500/20' : ''">{{ $emoji }}</button>
            @endforeach
        </div>
    </div>
</div>

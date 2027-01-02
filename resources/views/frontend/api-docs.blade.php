{{-- Alles hier kommt aus resources/docs/api.php, die Texte aus lang/<sprache>/api.php --}}
@php
    use App\Support\ApiDocs;
    $sections = ApiDocs::sections();
    $badge = fn ($method) => $method === 'GET' ? 'bg-green-500/20 text-green-400' : 'bg-blue-500/20 text-blue-400';
@endphp
<x-layouts.app :title="__('api.title')" :seo="['description' => __('api.intro'), 'og:title' => __('api.title'), 'og:description' => __('api.intro')]">
<div id="api-docs" class="max-w-5xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8">

    <h1 class="text-3xl font-bold text-amber-400 mb-2">{{ __('api.title') }}</h1>
    <p class="text-gray-300">{{ __('api.intro') }}</p>
    <ul class="mt-4 flex flex-wrap gap-2 text-xs font-medium">
        <li class="bg-green-500/20 text-green-400 px-3 py-1 rounded-full">{{ __('api.badge_free') }}</li>
        <li class="bg-blue-500/20 text-blue-400 px-3 py-1 rounded-full">{{ __('api.badge_no_auth') }}</li>
        <li class="bg-purple-500/20 text-purple-400 px-3 py-1 rounded-full">{{ __('api.badge_cors') }}</li>
    </ul>

    <dl class="mt-6 grid sm:grid-cols-2 gap-4">
        <div class="bg-gray-800 rounded-xl border border-gray-700 p-4">
            <dt class="text-sm text-gray-400">{{ __('api.base_url') }}</dt>
            <dd class="mt-1 font-mono text-amber-400 break-all">{{ ApiDocs::HOST }}/api/v1</dd>
        </div>
        <div class="bg-gray-800 rounded-xl border border-gray-700 p-4">
            <dt class="text-sm text-gray-400">{{ __('api.openapi') }}, {{ __('api.openapi_hint') }}</dt>
            <dd class="mt-1"><a href="{{ route('api.openapi') }}" class="font-mono text-amber-400 hover:text-amber-300 underline break-all">/api/v1/openapi.json</a></dd>
        </div>
    </dl>

    <nav class="mt-6" aria-label="{{ __('api.contents') }}">
        <ul class="flex flex-wrap gap-2 text-sm">
            @foreach(['basics' => __('api.basics')] + array_map(fn ($s) => __('api.s.'.$s), array_combine(array_keys($sections), array_keys($sections))) as $anchor => $label)
                <li><a href="#section-{{ $anchor }}" class="block bg-gray-800 border border-gray-700 hover:border-amber-500 rounded-lg px-3 py-2 text-gray-200 transition">{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>

    <section id="section-basics" class="mt-10 scroll-mt-28">
        <h2 class="text-xl font-bold text-white border-b border-gray-700 pb-2">{{ __('api.basics') }}</h2>
        <div class="mt-4 space-y-2">
            @foreach(['versions', 'released', 'author', 'objectives', 'types', 'video', 'paging', 'cache', 'limits', 'errors', 'auth'] as $topic)
                <details id="{{ $topic }}" class="bg-gray-800 rounded-xl border border-gray-700 scroll-mt-28">
                    <summary class="cursor-pointer px-4 py-3 font-medium text-white">{{ __("api.{$topic}_title") }}</summary>
                    <div class="px-4 pb-4 text-sm text-gray-300 leading-relaxed">
                        <p>{!! ApiDocs::html("api.{$topic}_text") !!}</p>
                        @if($topic === 'types')
                            <table class="mt-3 w-full text-left">
                                <thead class="text-gray-400"><tr><th scope="col" class="py-1 pr-4 font-medium">{{ __('api.value') }}</th><th scope="col" class="py-1 font-medium">{{ __('api.meaning') }}</th></tr></thead>
                                <tbody>
                                    @foreach(array_keys(\App\Models\File::MAP_TYPES) as $type)
                                        <tr class="border-t border-gray-700"><td class="py-1 pr-4"><code class="text-amber-300">{{ $type }}</code></td><td class="py-1">{{ __('messages.map_type_'.$type) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </details>
            @endforeach
        </div>
    </section>

    <div class="mt-10">
        <label for="api-filter" class="block text-sm text-gray-400 mb-1">{{ __('api.search') }}</label>
        <input id="api-filter" type="search" autocomplete="off" class="w-full bg-gray-800 border border-gray-700 focus:border-amber-500 focus:ring-amber-500 rounded-lg px-4 py-3 text-gray-100">
        <p id="api-none" hidden role="status" class="mt-3 text-gray-400">{{ __('api.search_none') }}</p>
    </div>

    @foreach($sections as $section => $endpoints)
        <section id="section-{{ $section }}" data-section class="mt-8 scroll-mt-28">
            <h2 class="text-xl font-bold text-white border-b border-gray-700 pb-2">{{ __('api.s.'.$section) }}</h2>
            <div class="mt-4 space-y-2">
                @foreach($endpoints as $id => $e)
                    @php
                        $url = ApiDocs::exampleUrl($e);
                        $fields = ApiDocs::fields($e['returns']);
                        $try = $e['method'] === 'GET' && ! $e['auth'];
                        $body = array_filter($e['try'], fn ($name) => $e['params'][$name]['in'] === 'body', ARRAY_FILTER_USE_KEY);
                    @endphp
                    <details id="{{ str_replace('_', '-', $id) }}" data-endpoint data-path="{{ $e['path'] }}" data-find="{{ mb_strtolower($e['path'].' '.__("api.e.{$id}.t")) }}" class="bg-gray-800 rounded-xl border border-gray-700 scroll-mt-28">
                        <summary class="cursor-pointer px-4 py-3">
                            <span class="{{ $badge($e['method']) }} px-2 py-0.5 rounded text-xs font-mono font-bold">{{ $e['method'] }}</span>
                            <code class="text-white text-sm break-all">{{ str_replace('/api/v1', '', $e['path']) }}</code>
                            <span class="block sm:inline text-sm text-gray-400">{{ __("api.e.{$id}.t") }}</span>
                        </summary>
                        <div class="border-t border-gray-700 p-4 space-y-5 text-sm">
                            <p class="text-gray-300">{!! ApiDocs::html("api.e.{$id}.d") !!}</p>
                            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-400">
                                @if($e['auth'])<li class="text-amber-300"><a href="#auth" class="underline">{{ __($e['auth'] === 'clan' ? 'api.needs_clan' : 'api.needs_token') }}</a></li>@endif
                                @if($e['limit'])<li>{{ __('api.per_minute', ['n' => $e['limit']]) }}</li>@endif
                                @if($e['method'] === 'GET')<li>{{ $e['cache'] ? __('api.fresh', ['n' => $e['cache']]) : __('api.live') }}</li>@endif
                                <li><a href="#{{ str_replace('_', '-', $id) }}" class="underline hover:text-amber-300">{{ __('api.link') }}</a></li>
                            </ul>

                            @if($e['params'])
                                <div>
                                    <h3 class="font-semibold text-white mb-2">{{ __(current($e['params'])['in'] === 'body' ? 'api.body' : 'api.parameters') }}</h3>
                                    <dl class="divide-y divide-gray-700 border-y border-gray-700">
                                        @foreach($e['params'] as $name => $p)
                                            <div class="py-2 sm:flex sm:gap-4">
                                                <dt class="sm:w-44 shrink-0"><code class="text-amber-300 break-all">{{ $name }}</code>@if($p['required']) <span class="text-xs text-red-400">{{ __('api.required') }}</span>@endif</dt>
                                                <dd class="text-gray-300 min-w-0">{{ __($p['text']) }}<span class="block text-xs text-gray-400 break-words">{{ ApiDocs::rules($p) }}</span></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </div>
                            @endif

                            <div data-example data-method="{{ $e['method'] }}" data-url="{{ $url }}" data-auth="{{ $e['auth'] }}" data-type="{{ $e['type'] }}" data-form="{{ $e['body'] === 'application/json' ? '' : 1 }}" data-body="{{ $body ? json_encode($body, JSON_UNESCAPED_SLASHES) : '' }}">
                                <div class="flex flex-wrap items-center gap-2 mb-2">
                                    <h3 class="font-semibold text-white mr-2">{{ __('api.examples') }}</h3>
                                    @foreach(['curl' => 'curl', 'js' => 'JavaScript', 'php' => 'PHP'] as $lang => $label)
                                        <button type="button" data-lang="{{ $lang }}" aria-pressed="{{ $lang === 'curl' ? 'true' : 'false' }}" class="px-3 py-1.5 rounded text-xs bg-gray-700 text-gray-200 hover:bg-gray-600 aria-pressed:bg-amber-600 aria-pressed:text-white">{{ $label }}</button>
                                    @endforeach
                                    <button type="button" data-copy class="ml-auto px-3 py-1.5 rounded text-xs bg-gray-700 text-gray-200 hover:bg-gray-600">{{ __('api.copy') }}</button>
                                </div>
                                <pre class="bg-gray-900 rounded-lg p-3 overflow-x-auto text-xs text-green-400" tabindex="0"><code>{{ ApiDocs::curl($e) }}</code></pre>

                                @if($try)
                                    <form data-try action="{{ $url }}" target="_blank" class="mt-4">
                                        <h3 class="font-semibold text-white mb-2">{{ __('api.try') }}</h3>
                                        @if($e['params'])
                                            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 mb-3">
                                                @foreach($e['params'] as $name => $p)
                                                    <label class="block min-w-0"><span class="block text-xs text-gray-400 mb-1 font-mono">{{ $name }}</span>
                                                        @if(isset($p['enum']))
                                                            <select name="{{ $name }}" data-in="{{ $p['in'] }}" class="w-full bg-gray-900 border-gray-700 rounded text-sm text-gray-100">
                                                                @unless($p['required'])<option value=""></option>@endunless
                                                                @foreach($p['enum'] as $value)<option @selected((string) ($e['try'][$name] ?? '') === (string) $value)>{{ $value }}</option>@endforeach
                                                            </select>
                                                        @else
                                                            <input name="{{ $name }}" data-in="{{ $p['in'] }}" value="{{ $e['try'][$name] ?? '' }}" placeholder="{{ $p['default'] ?? '' }}" @required($p['required'])
                                                                @if($p['type'] === 'int') type="number" @isset($p['min']) min="{{ $p['min'] }}" @endisset @isset($p['max']) max="{{ $p['max'] }}" @endisset @else type="text" @endif
                                                                class="w-full bg-gray-900 border-gray-700 rounded text-sm text-gray-100">
                                                        @endif
                                                    </label>
                                                @endforeach
                                            </div>
                                        @endif
                                        <div class="flex flex-wrap items-center gap-3">
                                            @unless($e['type'])<button class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-sm font-medium">{{ __('api.send') }}</button>@endunless
                                            <a data-open href="{{ $url }}" target="_blank" rel="noopener" class="text-amber-400 hover:text-amber-300 underline">{{ __('api.open') }}</a>
                                            <span data-status role="status" class="text-xs text-gray-400"></span>
                                        </div>
                                        <pre data-result hidden tabindex="0" class="mt-3 bg-gray-900 rounded-lg p-3 max-h-96 overflow-auto text-xs text-gray-300"></pre>
                                    </form>
                                @endif
                            </div>

                            @if($fields)
                                <div>
                                    <h3 class="font-semibold text-white mb-2">{{ __('api.response') }}@if($e['status'] !== 200) <span class="text-gray-400 font-normal">({{ $e['status'] }})</span>@endif</h3>
                                    <ul class="bg-gray-900 rounded-lg p-3 space-y-1 text-xs text-gray-300 overflow-x-auto [&_code]:text-amber-300 [&_i]:not-italic [&_i]:text-gray-400">
@foreach($fields as [$depth, $name, $type, $text])<li @if($depth) style="padding-left:{{ $depth * 1.25 }}rem" @endif><code>{{ $name }}</code> <i>{{ $type }}</i> {{ $text ? __($text) : '' }}</li>@endforeach
                                    </ul>
                                </div>
                            @endif

                            @if($errors = ApiDocs::errors($e))
                                <div>
                                    <h3 class="font-semibold text-white mb-2">{{ __('api.errors') }}</h3>
                                    <ul class="space-y-1 text-gray-300">
                                        @foreach($errors as $status)<li><code class="text-red-400">{{ $status }}</code> {{ __('api.err.'.$status) }}</li>@endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
        </section>
    @endforeach

    <p class="mt-10 text-center text-sm text-gray-400">{{ __('api.questions') }} <a href="{{ route('contact') }}" class="text-amber-400 hover:text-amber-300 underline">{{ __('api.contact') }}</a></p>
</div>

<script>
(() => {
    const root = document.getElementById('api-docs'), host = @json(ApiDocs::HOST);
    const text = @json(['copied' => __('api.copied'), 'loading' => __('api.loading'), 'failed' => __('api.failed')]);
    const all = root.querySelectorAll('[data-endpoint]'), filter = document.getElementById('api-filter');
    const phpValue = v => Array.isArray(v) ? '[' + v.map(phpValue).join(', ') + ']'
        : v && typeof v === 'object' ? '[' + Object.entries(v).map(([k, x]) => phpValue(k) + ' => ' + phpValue(x)).join(', ') + ']'
        : typeof v === 'string' ? "'" + v.replace(/[\\']/g, '\\$&') + "'" : String(v);

    // Beispiele: curl kommt fertig vom Server, JavaScript und PHP entstehen hier aus denselben Angaben
    const code = (box, lang) => {
        const d = box.dataset, url = host + d.url, body = d.body && JSON.parse(d.body), json = body && !d.form;
        const auth = { token: ['Authorization', 'Bearer ' ], clan: ['X-Clan-Api-Key', ''] }[d.auth], name = d.auth === 'clan' ? 'key' : 'token';
        if (lang === 'curl') return d.method === 'GET' ? d.curl.replace(/^curl "[^"]*"/, () => 'curl "' + url + '"') : d.curl;
        const files = body && Object.keys(body).filter(k => String(body[k]).startsWith('@'));
        if (lang === 'js') {
            const head = [auth && `'${auth[0]}': ` + (auth[1] ? `'${auth[1]}' + ${name}` : name), json && "'Content-Type': 'application/json'"].filter(Boolean);
            const form = body && d.form ? 'const body = new FormData();\n' + Object.keys(body).map(k => `body.append('${k}', ${files.includes(k) ? 'input.files[0]' : JSON.stringify(String(body[k]))});\n`).join('') : '';
            const options = [d.method !== 'GET' && `method: '${d.method}'`, head.length && `headers: { ${head.join(', ')} }`, json && `body: JSON.stringify(${JSON.stringify(body)})`, form && 'body'].filter(Boolean);
            return form + `const res = await fetch('${url.replace(/'/g, "\\'")}'` + (options.length ? `, {\n  ${options.join(',\n  ')},\n}` : '') + ');\nif (!res.ok) throw new Error(res.status);\n' + (d.type ? 'const data = await res.blob();' : 'const data = await res.json();');
        }
        const head = [auth && `'${auth[0]}: ${auth[1]}' . $${name}`, json && "'Content-Type: application/json'"].filter(Boolean);
        const fields = json ? `json_encode(${phpValue(body)})` : body && '[' + Object.entries(body).map(([k, v]) => phpValue(k) + ' => ' + (files.includes(k) ? `new CURLFile(${phpValue(v.slice(1))})` : phpValue(String(v)))).join(', ') + ']';
        const options = ['CURLOPT_RETURNTRANSFER => true', 'CURLOPT_FAILONERROR => true', d.method === 'POST' && 'CURLOPT_POST => true', head.length && `CURLOPT_HTTPHEADER => [${head.join(', ')}]`, body && `CURLOPT_POSTFIELDS => ${fields}`].filter(Boolean);
        return `$curl = curl_init(${phpValue(url)});\ncurl_setopt_array($curl, [\n    ${options.join(',\n    ')},\n]);\n` + (d.type ? '$data = curl_exec($curl);' : '$data = json_decode(curl_exec($curl), true);');
    };
    const show = (box, lang) => {
        box.dataset.lang = lang;
        box.querySelectorAll('button[data-lang]').forEach(b => b.setAttribute('aria-pressed', b.dataset.lang === lang));
        box.querySelector('pre code').textContent = code(box, lang);
    };
    root.querySelectorAll('[data-example]').forEach(box => { box.dataset.curl = box.querySelector('pre code').textContent; });

    root.addEventListener('click', event => {
        const button = event.target.closest('button'), box = button?.closest('[data-example]');
        if (!box) return;
        if (button.dataset.lang) show(box, button.dataset.lang);
        if ('copy' in button.dataset) {
            navigator.clipboard?.writeText(box.querySelector('pre code').textContent).then(() => {
                const before = button.dataset.label ??= button.textContent;
                button.textContent = text.copied;
                setTimeout(() => { button.textContent = before; }, 1500);
            });
        }
    });

    // Ausprobieren: Felder → Adresse, Beispiele ziehen mit
    root.addEventListener('input', event => {
        const form = event.target.closest('[data-try]');
        if (!form) return;
        const box = form.closest('[data-example]'), query = new URLSearchParams();
        box.dataset.path ??= box.closest('[data-endpoint]').dataset.path;
        let path = box.dataset.path;
        form.querySelectorAll('[data-in]').forEach(field => {
            const value = field.value.trim();
            if (field.dataset.in === 'path') path = path.replace('{' + field.name + '}', encodeURIComponent(value));
            else if (value !== '') query.set(field.name, value);
        });
        box.dataset.url = path + (query.size ? '?' + query : '');
        form.querySelector('[data-open]').href = box.dataset.url;
        show(box, box.dataset.lang || 'curl');
    });
    root.addEventListener('submit', async event => {
        const form = event.target.closest('[data-try]');
        if (!form) return;
        event.preventDefault();
        const box = form.closest('[data-example]'), status = form.querySelector('[data-status]'), result = form.querySelector('[data-result]');
        if (box.dataset.type) return window.open(box.dataset.url, '_blank', 'noopener');
        status.textContent = text.loading;
        try {
            const start = performance.now(), res = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } }), data = await res.text();
            const age = res.headers.get('Age'), retry = res.headers.get('Retry-After');
            status.textContent = [res.status, Math.round(performance.now() - start) + ' ms', age && 'Age: ' + age, retry && 'Retry-After: ' + retry].filter(Boolean).join(' · ');
            let out = data;
            try { out = JSON.stringify(JSON.parse(data), null, 2); } catch {}
            result.textContent = out.length > 30000 ? out.slice(0, 30000) + '\n…' : out;
            result.hidden = false;
        } catch { status.textContent = text.failed; }
    });

    filter.addEventListener('input', () => {
        const words = filter.value.toLowerCase().split(/\s+/).filter(Boolean);
        let hits = 0;
        all.forEach(el => { el.hidden = !words.every(w => el.dataset.find.includes(w)); hits += !el.hidden; });
        root.querySelectorAll('[data-section]').forEach(s => { s.hidden = !s.querySelector('[data-endpoint]:not([hidden])'); });
        document.getElementById('api-none').hidden = hits > 0;
    });
    const reveal = () => {
        const target = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
        if (target?.tagName === 'DETAILS') { target.open = true; target.scrollIntoView(); }
    };
    addEventListener('hashchange', reveal);
    reveal();
})();
</script>
</x-layouts.app>

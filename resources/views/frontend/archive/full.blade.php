@php
    $size = isset($state['size']) ? number_format($state['size'] / 1024 ** 3, 1, ',', '.') . ' GB' : null;
    $built = isset($state['built_at']) ? \Illuminate\Support\Carbon::parse($state['built_at'])->timezone(config('app.timezone')) : null;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Wolffiles.eu – Komplett-Archiv</title>
    <link rel="icon" href="{{ asset('images/favicon.ico') }}">
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               background: #111827; color: #e5e7eb; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        .card { background: #1f2937; border: 1px solid #374151; border-radius: 12px; padding: 2rem; max-width: 34rem; width: calc(100% - 2rem); }
        img { height: 48px; display: block; margin-bottom: 1.25rem; }
        h1 { font-size: 1.4rem; margin: 0 0 .5rem; color: #fff; }
        p { color: #9ca3af; line-height: 1.5; margin: .5rem 0; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 1.25rem 0; }
        dt { color: #9ca3af; } dd { margin: 0; color: #f3f4f6; font-weight: 600; }
        .btn { display: inline-block; background: #f59e0b; color: #111827; font-weight: 700; padding: .8rem 1.4rem;
               border-radius: 8px; text-decoration: none; margin-top: .5rem; }
        .btn:hover { background: #fbbf24; }
        .note { font-size: .85rem; margin-top: 1.25rem; }
        .warn { color: #fbbf24; }
    </style>
</head>
<body>
<div class="card">
    <img src="{{ asset('images/wolffiles_logo.png') }}" alt="Wolffiles.eu">
    <h1>Komplett-Archiv</h1>
    <p>Alle freigegebenen Dateien von Wolffiles.eu in einer ZIP-Datei, sortiert nach Kategorien.
       Eine Übersicht aller Dateien steht in <code>_index.csv</code> im Archiv.</p>

    @if (!empty($state['key']))
        <dl>
            <dt>Stand</dt><dd>{{ $built?->format('d.m.Y H:i') }}</dd>
            <dt>Dateien</dt><dd>{{ number_format($state['files'] ?? 0, 0, ',', '.') }}</dd>
            <dt>Größe</dt><dd>{{ $size }}</dd>
        </dl>
        <a class="btn" href="{{ route('archive.full.download', ['token' => $token]) }}" rel="nofollow">ZIP herunterladen</a>
        <p class="note">Sehr große Datei – am besten mit einem Download-Manager laden, der abgebrochene Downloads fortsetzen kann.
            Der Download-Link gilt 12 Stunden.</p>
        @if ($building)
            <p class="note warn">Gerade wird ein neuer Stand erstellt. Dieser Download bleibt bis dahin gültig.</p>
        @endif
    @else
        <p class="warn" style="margin-top:1.25rem">Das Archiv wird gerade zum ersten Mal erstellt. Bitte später noch einmal vorbeischauen.</p>
    @endif

    <p class="note">Das Archiv wird jede Nacht um 0:00 Uhr aktualisiert, wenn neue Dateien dazugekommen sind. Bitte diesen Link nicht öffentlich teilen.</p>
</div>
</body>
</html>

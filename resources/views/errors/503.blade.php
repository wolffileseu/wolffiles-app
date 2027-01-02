{{-- Wartungsseite. Wird beim Update vorab gespeichert (artisan down --render) und ohne Laravel ausgeliefert: kein Vite, keine Datenbank, keine fremden Dateien. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="20">
    <title>Update | Wolffiles.eu</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#111827;background-image:radial-gradient(circle at 50% 0,#374151,#111827 65%);color:#e5e7eb;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center}
        main{max-width:520px;width:100%;background:#1f2937;border:1px solid #374151;border-radius:16px;padding:40px 28px;box-shadow:0 20px 50px rgba(0,0,0,.4)}
        .logo{font-size:30px;font-weight:800;color:#fbbf24;letter-spacing:.02em;margin:0 0 28px}
        h1{font-size:24px;color:#fff;margin:0 0 12px}p{margin:0 0 10px;color:#d1d5db;line-height:1.6}
        .bar{height:8px;border-radius:99px;background:#374151;overflow:hidden;margin:28px 0}.bar i{display:block;height:100%;width:40%;border-radius:99px;background:linear-gradient(90deg,#f59e0b,#ea580c);animation:l 1.6s ease-in-out infinite}
        @@keyframes l{0%{transform:translateX(-110%)}100%{transform:translateX(260%)}}
        @@media (prefers-reduced-motion:reduce){.bar i{animation:none;width:100%}}
        small{color:#9ca3af}
    </style>
</head>
<body>
<main>
    <p class="logo">Wolffiles.eu</p>
    <h1 id="t">We are updating Wolffiles</h1>
    <p id="a">New features are being installed. This usually takes less than two minutes.</p>
    <div class="bar" role="progressbar" aria-label="Update"><i></i></div>
    <small id="b">This page reloads by itself as soon as we are back.</small>
</main>
<script>
    var T = {
        de: ['Wolffiles wird gerade aktualisiert', 'Wir spielen neue Funktionen ein. Das dauert meist weniger als zwei Minuten.', 'Die Seite lädt von selbst neu, sobald wir zurück sind.'],
        fr: ['Wolffiles est en cours de mise à jour', 'Nous installons des nouveautés. Cela prend en général moins de deux minutes.', 'La page se recharge toute seule dès notre retour.'],
        nl: ['Wolffiles wordt bijgewerkt', 'We installeren nieuwe functies. Dat duurt meestal minder dan twee minuten.', 'De pagina laadt vanzelf opnieuw zodra we terug zijn.'],
        pl: ['Trwa aktualizacja Wolffiles', 'Instalujemy nowe funkcje. Zwykle trwa to krócej niż dwie minuty.', 'Strona odświeży się sama, gdy wrócimy.'],
        tr: ['Wolffiles güncelleniyor', 'Yeni özellikler yükleniyor. Genellikle iki dakikadan kısa sürer.', 'Geri döndüğümüzde sayfa kendiliğinden yenilenir.'],
        fi: ['Wolffiles päivittyy', 'Asennamme uusia ominaisuuksia. Tämä kestää yleensä alle kaksi minuuttia.', 'Sivu latautuu itsestään, kun olemme takaisin.'],
        cs: ['Wolffiles se právě aktualizuje', 'Instalujeme nové funkce. Obvykle to trvá méně než dvě minuty.', 'Stránka se sama obnoví, jakmile budeme zpět.']
    }, l = (navigator.language || 'en').slice(0, 2).toLowerCase(), x = T[l];
    if (x) { document.documentElement.lang = l; document.getElementById('t').textContent = x[0]; document.getElementById('a').textContent = x[1]; document.getElementById('b').textContent = x[2]; }
</script>
</body>
</html>

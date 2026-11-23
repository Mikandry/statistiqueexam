@if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@else
    <link rel="stylesheet" href="{{ asset('css/tailwind-fallback.css') }}">
@endif
<link rel="stylesheet" href="{{ asset('css/font-awesome.min.css') }}">
{{-- Composants de l'application (CSS pur : rendu identique avec ou sans `npm run build`) --}}
<link rel="stylesheet" href="{{ asset('css/exam-ui.css') }}?v={{ @filemtime(public_path('css/exam-ui.css')) }}">
<style>
    :root {
        --app-font-sans: "Avenir Next", "Segoe UI", Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        --app-font-display: "Avenir Next", "Arial Narrow", "Segoe UI", Inter, ui-sans-serif, system-ui, sans-serif;
    }

    body {
        font-family: var(--app-font-sans);
    }
</style>
{{-- Thème clair et doux : chargé en dernier, il l'emporte sur les utilitaires Tailwind (qui sont dans @layer). --}}
<link rel="stylesheet" href="{{ asset('css/soft-theme.css') }}?v={{ @filemtime(public_path('css/soft-theme.css')) }}">
{{-- Bouton « retour en haut » : apparaît dès qu'on a défilé, sur toutes les pages longues. --}}
<style>
    .ui-to-top { position: fixed; right: 18px; bottom: 18px; z-index: 60; width: 42px; height: 42px; border-radius: 999px; border: 1px solid rgba(15, 23, 42, .15); background: #0f172a; color: #fff; font-size: 1.1rem; line-height: 1; cursor: pointer; box-shadow: 0 6px 18px rgba(15, 23, 42, .25); opacity: 0; pointer-events: none; transform: translateY(8px); transition: opacity .18s ease, transform .18s ease; }
    .ui-to-top.is-visible { opacity: 1; pointer-events: auto; transform: none; }
    .ui-to-top:hover { background: #0f766e; }
    @media print { .ui-to-top { display: none !important; } }
</style>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ui-to-top';
        btn.setAttribute('aria-label', 'Retour en haut de la page');
        btn.title = 'Retour en haut';
        btn.textContent = '↑';
        btn.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
        document.body.appendChild(btn);
        function toggle() { btn.classList.toggle('is-visible', window.scrollY > 600); }
        window.addEventListener('scroll', toggle, { passive: true });
        toggle();
    });
</script>

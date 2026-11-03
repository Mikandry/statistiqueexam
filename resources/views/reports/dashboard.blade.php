<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord {{ $payload['meta']['type'] }} {{ $payload['meta']['annee'] }}</title>
    {{-- Aucune ressource externe : le fichier fonctionne tel quel, hors connexion. --}}
    <style>
        :root { --ink: #0f172a; --ink2: #334155; --mut: #64748b; --line: #e2e8f0; --bg: #f1f5f9; --acc: #0f766e; --up: #15803d; --down: #b91c1c; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: var(--bg); color: var(--ink); font-size: 14px; }
        .wrap { max-width: 1500px; margin: 0 auto; padding: 18px 20px 50px; }
        header.top { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: flex-start; margin-bottom: 14px; }
        h1 { margin: 0; font-size: 1.5rem; }
        .sub { color: var(--mut); margin-top: 3px; }
        .acts { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .btn, button.btn { appearance: none; border: 1px solid #cbd5e1; background: #fff; color: var(--ink2); padding: 7px 13px; border-radius: 9px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.main { background: var(--acc); border-color: var(--acc); color: #fff; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 700; }
        .filters { position: sticky; top: 0; z-index: 20; display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; box-shadow: 0 2px 8px rgba(15, 23, 42, .06); }
        .filters label { display: flex; flex-direction: column; gap: 3px; font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--mut); }
        select, input[type=search], input[type=text] { height: 34px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 0 9px; font-size: 13px; background: #fff; min-width: 150px; }
        .kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(175px, 1fr)); gap: 10px; margin-bottom: 14px; }
        .kpi { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 11px 13px; }
        .kl { font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--mut); }
        .kv { font-size: 1.7rem; font-weight: 800; line-height: 1.15; }
        .ks { font-size: 12px; color: var(--mut); margin-top: 2px; }
        .up { color: var(--up); } .down { color: var(--down); }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-bottom: 14px; }
        @media (max-width: 1000px) { .grid { grid-template-columns: 1fr; } }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; min-width: 0; }
        .card h3 { margin: 0 0 8px; font-size: 14px; color: var(--ink2); }
        .muted { color: var(--mut); }
        .tabs { display: flex; gap: 6px; margin-bottom: 10px; }
        .tabs button, .pager button { border: 1px solid #cbd5e1; background: #fff; border-radius: 8px; padding: 6px 12px; cursor: pointer; font-weight: 600; font-size: 13px; }
        .tabs button.on { background: var(--ink); color: #fff; border-color: var(--ink); }
        .pager { display: flex; gap: 12px; align-items: center; justify-content: center; margin-top: 10px; color: var(--mut); }
        .pager button:disabled { opacity: .4; cursor: default; }
        .tw { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; font-size: 13px; }
        th { background: #0f766e; color: #fff; text-align: left; padding: 7px 9px; cursor: pointer; white-space: nowrap; user-select: none; }
        th.r, td.r { text-align: right; font-variant-numeric: tabular-nums; }
        td { padding: 6px 9px; border-bottom: 1px solid var(--line); }
        tbody tr:nth-child(even) td { background: #f8fafc; }
        .foot { margin-top: 16px; color: var(--mut); font-size: 12px; text-align: center; }
        @media print { .filters, .acts, .pager, .tabs { display: none; } body { background: #fff; } }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <div>
            <h1>Tableau de bord — {{ $payload['meta']['type'] }} {{ $payload['meta']['annee'] }}</h1>
            <div class="sub" id="scope"></div>
            <div class="sub">Édité le {{ $payload['meta']['generated'] }}@if($payload['meta']['has_prev']) · comparé à {{ $payload['meta']['annee_prev'] }}@endif</div>
        </div>
        <div class="acts">
            @if($offline)
                <span class="badge">Version hors ligne — données figées au {{ $payload['meta']['generated'] }}</span>
            @else
                <form method="GET" action="{{ route('reports.dashboard') }}" class="acts">
                    <select name="annee" onchange="this.form.submit()">@foreach($years as $y)<option value="{{ $y }}" {{ $filters['annee'] === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach</select>
                    <select name="type_examen" onchange="this.form.submit()">@foreach(['BEPC', 'CEPE'] as $t)<option value="{{ $t }}" {{ $filters['type_examen'] === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach</select>
                    <select name="annee_prev" onchange="this.form.submit()">
                        @foreach($prevYears as $y)<option value="{{ $y }}" {{ $filters['annee_prev'] === $y ? 'selected' : '' }}>vs {{ $y }}</option>@endforeach
                        @if($filters['annee_prev'] !== '' && ! in_array($filters['annee_prev'], $prevYears, true))<option value="{{ $filters['annee_prev'] }}" selected>vs {{ $filters['annee_prev'] }} (aucune donnée)</option>@endif
                        <option value="none" {{ ($query['annee_prev'] ?? '') === 'none' ? 'selected' : '' }}>Sans comparaison</option>
                    </select>
                </form>
                <a class="btn" href="{{ route('reports.index', $query) }}">← Centre des rapports</a>
                <a class="btn main" href="{{ route('reports.dashboard.offline', $query) }}">Télécharger la version hors ligne</a>
            @endif
            <button class="btn" id="btnPrint" type="button">Imprimer</button>
        </div>
    </header>

    <section class="filters">
        <label>DREN<select id="fDren"></select></label>
        <label>CISCO<select id="fCisco"></select></label>
        <label>Rechercher<input id="fQ" type="search" placeholder="Centre, CISCO…"></label>
        <label>Mesure des graphiques
            <select id="fMetric"><option value="n">Candidats</option><option value="s">Salles</option><option value="h">Handicap</option></select>
        </label>
        <button class="btn" id="fReset" type="button">Réinitialiser</button>
    </section>

    <section class="kpis" id="kpis"></section>

    <section class="grid">
        <div class="card"><h3 id="t1"></h3><div id="chart1"></div></div>
        <div class="card"><h3 id="t2"></h3><div id="chart2"></div></div>
        <div class="card"><h3 id="t3"></h3><div id="chart3"></div></div>
        <div class="card"><h3 id="t4"></h3><div id="chart4"></div></div>
    </section>

    <section class="card">
        <div class="acts" style="justify-content: space-between; margin-bottom: 8px">
            <div class="tabs" id="tabs"></div>
            <button class="btn" id="btnCsv" type="button">Exporter ce tableau (CSV)</button>
        </div>
        <div class="tw"><table id="tbl"></table></div>
        <div class="pager" id="pager"></div>
    </section>

    <p class="foot">Cliquez sur un en-tête de colonne pour trier. Les filtres DREN / CISCO / recherche recalculent tous les chiffres et graphiques.</p>
</div>

<script type="application/json" id="data">{!! json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR) !!}</script>
<script>
@include('reports.partials.dashboard-js')
</script>
</body>
</html>

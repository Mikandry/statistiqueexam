<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord {{ $payload['meta']['type'] }} {{ $payload['meta']['annee'] }}</title>
    {{-- Aucune ressource externe : le fichier fonctionne tel quel, hors connexion. --}}
    <style>
        :root { --ink: #25324b; --ink2: #47556e; --mut: #7b8aa0; --line: #e8edf5; --bg: #f5f7fb; --acc: #1a9f93; --acc2: #27b0a4; --up: #1e8a5b; --down: #c4455d; --shadow: 0 1px 2px rgba(37,50,75,.035), 0 8px 28px rgba(37,50,75,.055); }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: var(--ink); font-size: 14px; -webkit-font-smoothing: antialiased;
            background: radial-gradient(900px 520px at 6% -6%, rgba(125,190,255,.20), transparent 62%), radial-gradient(820px 500px at 104% 2%, rgba(165,145,255,.15), transparent 58%), radial-gradient(760px 520px at 58% 112%, rgba(90,200,180,.13), transparent 62%), var(--bg); background-attachment: fixed; }
        .wrap { max-width: 1480px; margin: 0 auto; padding: 30px 28px 64px; }
        header.top { display: flex; flex-wrap: wrap; gap: 16px; justify-content: space-between; align-items: flex-end; margin-bottom: 22px; }
        h1 { margin: 0; font-size: 1.85rem; font-weight: 650; letter-spacing: -.02em; }
        .sub { color: var(--mut); margin-top: 5px; line-height: 1.5; }
        .acts { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .btn, button.btn { appearance: none; border: 1px solid #dbe3ee; background: #fff; color: var(--ink2); padding: 9px 16px; border-radius: 12px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; transition: transform .18s ease, box-shadow .2s ease, background .18s ease; }
        .btn:hover { background: #f4f8fc; transform: translateY(-1px); }
        .btn.main { background: linear-gradient(135deg, var(--acc2), var(--acc)); border-color: transparent; color: #fff; box-shadow: 0 6px 18px rgba(26,159,147,.28); }
        .btn.main:hover { box-shadow: 0 10px 24px rgba(26,159,147,.34); background: linear-gradient(135deg, var(--acc2), var(--acc)); }
        .badge { display: inline-block; padding: 6px 14px; border-radius: 999px; background: #fdf2dc; color: #8a5a10; font-size: 12px; font-weight: 650; }
        .filters { position: sticky; top: 10px; z-index: 20; display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; background: rgba(255,255,255,.88); backdrop-filter: blur(10px); border: 1px solid var(--line); border-radius: 20px; padding: 16px 20px; margin-bottom: 22px; box-shadow: var(--shadow); }
        .filters label { display: flex; flex-direction: column; gap: 6px; font-size: 11px; font-weight: 650; text-transform: uppercase; letter-spacing: .06em; color: var(--mut); }
        select, input[type=search], input[type=text] { height: 40px; border: 1px solid #dbe3ee; border-radius: 12px; padding: 0 13px; font-size: 13px; background: #fbfcfe; color: var(--ink); min-width: 160px; transition: border-color .18s ease, box-shadow .18s ease; }
        select:focus, input:focus { outline: none; border-color: #8fd3cc; box-shadow: 0 0 0 4px rgba(26,159,147,.14); background: #fff; }
        .kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px; margin-bottom: 22px; }
        .kpi { background: linear-gradient(180deg, #fff 0%, #f6f9fc 100%); border: 1px solid var(--line); border-radius: 20px; padding: 18px 20px; box-shadow: var(--shadow); }
        .kl { font-size: 11px; font-weight: 650; text-transform: uppercase; letter-spacing: .07em; color: var(--mut); }
        .kl::before { content: ""; display: inline-block; width: 8px; height: 8px; margin-right: 9px; border-radius: 50%; background: var(--acc); vertical-align: 1px; opacity: .9; }
        .kv { margin-top: 10px; font-size: 1.75rem; font-weight: 650; letter-spacing: -.02em; line-height: 1.1; }
        .ks { font-size: 12px; color: var(--mut); margin-top: 5px; }
        .up { color: var(--up); } .down { color: var(--down); }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-bottom: 22px; }
        @media (max-width: 1000px) { .grid { grid-template-columns: 1fr; } .wrap { padding: 22px 16px 48px; } }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 22px; padding: 22px 24px; min-width: 0; box-shadow: var(--shadow); }
        .card h3 { margin: 0 0 14px; font-size: 14px; font-weight: 650; color: var(--ink2); }
        h2.sec { margin: 6px 2px 14px; font-size: .74rem; font-weight: 650; letter-spacing: .12em; text-transform: uppercase; color: #98a5b9; }
        .muted { color: var(--mut); }
        .tabs { display: inline-flex; gap: 4px; padding: 5px; border-radius: 16px; background: #eaf0f8; }
        .tabs button { border: 0; background: transparent; border-radius: 12px; padding: 8px 16px; cursor: pointer; font-weight: 600; font-size: 13px; color: var(--ink2); transition: background .18s ease; }
        .tabs button:hover { background: rgba(255,255,255,.7); }
        .tabs button.on { background: #fff; color: var(--ink); box-shadow: 0 2px 10px rgba(37,50,75,.09); }
        .pager { display: flex; gap: 14px; align-items: center; justify-content: center; margin-top: 16px; color: var(--mut); }
        .pager button { border: 1px solid #dbe3ee; background: #fff; border-radius: 10px; padding: 7px 14px; cursor: pointer; font-weight: 600; font-size: 13px; color: var(--ink2); }
        .pager button:hover:not(:disabled) { background: #f4f8fc; }
        .pager button:disabled { opacity: .4; cursor: default; }
        .tw { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; font-size: 13px; }
        th { background: #f6f8fc; color: var(--mut); text-align: left; padding: 13px 16px; cursor: pointer; white-space: nowrap; user-select: none; font-size: 11.5px; font-weight: 650; letter-spacing: .06em; text-transform: uppercase; border-bottom: 1px solid var(--line); }
        th.on { color: var(--acc); }
        th.r, td.r { text-align: right; font-variant-numeric: tabular-nums; }
        td { padding: 14px 16px; border-bottom: 1px solid #eff3f9; }
        tbody tr:hover td { background: #fafbfe; }
        .foot { margin-top: 22px; color: #98a5b9; font-size: 12px; text-align: center; }
        @media print { .filters, .acts, .pager, .tabs { display: none; } body { background: #fff; } .card, .kpi { box-shadow: none; } }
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

    <section id="progSection" style="display:none">
        <h2 class="sec">Programmes PS et PE : volumes et écarts</h2>
        <div class="grid">
            <div class="card"><h3 id="t5"></h3><div id="chart5"></div></div>
            <div class="card"><h3 id="t6"></h3><div id="chart6"></div></div>
            <div class="card"><h3 id="t7"></h3><div id="chart7"></div></div>
            <div class="card"><h3 id="t8"></h3><div id="chart8"></div></div>
        </div>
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

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centre des rapports</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .rc-sticky { position: sticky; top: 8px; z-index: 30; }
        .rc-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 14px; }
        .rc-card { display: flex; flex-direction: column; gap: 8px; padding: 16px 18px; }
        .rc-card h3 { margin: 0; font-size: 1.02rem; font-weight: 750; }
        .rc-card p { margin: 0; color: var(--ui-muted); font-size: .85rem; flex: 1; }
        .rc-formats { display: flex; flex-wrap: wrap; gap: 6px; }
        .rc-strip { display: flex; flex-wrap: wrap; gap: 8px 18px; align-items: center; padding: 10px 18px; font-size: .85rem; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $isAdmin = (bool) auth()->user()?->isAdmin();
    $link = fn (string $output, string $format, array $extra = []) => route('reports.generate', ['output' => $output, 'format' => $format] + $extra + $query);
    $filtersActive = ($filters['dren_id'] ?? 0) || ($filters['cisco_id'] ?? 0) || ($filters['cc_id'] ?? 0);
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Centre des rapports</h1>
                        <p class="ui-sub">Tous les récapitulatifs, classements, comparaisons et exports au même endroit. Choisissez l'examen et le périmètre, puis le format : aperçu, PDF, Word, Excel ou CSV.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn accent" href="{{ route('reports.dashboard', $query) }}">Tableau de bord interactif</a>
                        <a class="ui-btn" href="{{ route('reports.dashboard.offline', $query) }}">Version hors ligne (.html)</a>
                        @if($isAdmin)<a class="ui-btn ghost" href="{{ route('reports.previous.index', ['annee' => $filters['annee'], 'type_examen' => $filters['type_examen']]) }}">Données de comparaison</a>@endif
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                @if($filters['annee'] === '')
                    <div class="ui-note warn">Aucune répartition n'a encore été saisie : les rapports seront disponibles dès la première saisie.</div>
                @endif

                <form method="GET" class="ui-card rc-sticky" id="rcFilters">
                    <div class="ui-filter">
                        <label class="ui-field" style="min-width:120px"><span>Année scolaire</span>
                            <select name="annee" class="ui-select" data-submit>
                                @foreach($years as $y)<option value="{{ $y }}" {{ $filters['annee'] === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:110px"><span>Examen</span>
                            <select name="type_examen" class="ui-select" data-submit>
                                @foreach(['BEPC', 'CEPE'] as $t)<option value="{{ $t }}" {{ $filters['type_examen'] === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:150px"><span>Comparer avec</span>
                            <select name="annee_prev" class="ui-select" data-submit>
                                @foreach($prevYears as $y)<option value="{{ $y }}" {{ ! $noPrev && $filters['annee_prev'] === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach
                                @if($filters['annee_prev'] !== '' && ! in_array($filters['annee_prev'], $prevYears, true))
                                    <option value="{{ $filters['annee_prev'] }}" selected>{{ $filters['annee_prev'] }} (aucune donnée)</option>
                                @endif
                                <option value="none" {{ $noPrev ? 'selected' : '' }}>Aucune comparaison</option>
                            </select>
                        </label>
                        <label class="ui-field"><span>DREN</span>
                            <select name="dren_id" id="rcDren" class="ui-select"><option value="">Toutes</option></select>
                        </label>
                        <label class="ui-field"><span>CISCO</span>
                            <select name="cisco_id" id="rcCisco" class="ui-select"><option value="">Toutes</option></select>
                        </label>
                        <label class="ui-field"><span>Centre de correction</span>
                            <select name="cc_id" id="rcCc" class="ui-select"><option value="">Tous</option></select>
                        </label>
                        <div class="ui-row">
                            <button type="submit" class="ui-btn">Appliquer</button>
                            @if($filtersActive)<a class="ui-btn ghost" href="{{ route('reports.index', array_diff_key($query, ['dren_id' => 1, 'cisco_id' => 1, 'cc_id' => 1])) }}">Tout le pays</a>@endif
                        </div>
                    </div>
                    <div class="rc-strip" style="border-top:1px solid var(--ui-line)">
                        <span><b>{{ $filters['type_examen'] }} {{ $filters['annee'] }}</b></span>
                        @if($filters['annee_prev'] !== '' && ! $noPrev)
                            @if($prevInfo && ($prevInfo['centres'] > 0 || $prevInfo['ciscos'] > 0 || $prevInfo['manual']))
                                <span class="ui-badge green">Comparé à {{ $filters['annee_prev'] }}</span>
                                @if($prevInfo['centres'] > 0)<span class="ui-muted">import par centre : {{ number_format($prevInfo['centres'], 0, ',', ' ') }} lignes</span>
                                @elseif($prevInfo['ciscos'] > 0)<span class="ui-muted">import par CISCO : {{ $prevInfo['ciscos'] }} lignes</span>@endif
                                @if($prevInfo['manual'])<span class="ui-muted">totaux nationaux saisis</span>@endif
                            @else
                                <span class="ui-badge amber">Aucune donnée pour {{ $filters['annee_prev'] }}</span>
                                @if($isAdmin)<a href="{{ route('reports.previous.index', ['tab' => 'import', 'annee_prev' => $filters['annee_prev'], 'type_examen' => $filters['type_examen']]) }}">Importer ou saisir l'année précédente →</a>@endif
                            @endif
                        @else
                            <span class="ui-badge">Sans comparaison</span>
                        @endif
                    </div>
                </form>

                <div class="rc-cards">
                    @foreach($outputs as $key => $out)
                        <div class="ui-card rc-card">
                            <div class="ui-row" style="justify-content:space-between; gap:6px">
                                <h3>{{ $out['title'] }}</h3>
                                <span class="ui-badge {{ str_contains($out['mode'], 'automatique') ? 'violet' : 'blue' }}">{{ $out['mode'] }}</span>
                            </div>
                            <p>{{ $out['description'] }}</p>
                            <div class="rc-formats">
                                @foreach($out['formats'] as $f)
                                    <a class="ui-btn sm {{ in_array($f, ['pdf', 'xlsx'], true) && ($key === 'general' && $f === 'pdf' || $key === 'export' && $f === 'xlsx') ? 'accent' : 'ghost' }}"
                                       href="{{ $link($key, $f) }}" {{ $f === 'html' ? '' : 'download' }}>{{ $formats[$f] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <div class="ui-card rc-card" style="border-color: var(--ui-accent)">
                        <div class="ui-row" style="justify-content:space-between"><h3>Rapport personnalisé</h3><span class="ui-badge accent">Sur mesure</span></div>
                        <p>Choisissez les sections, les types de graphiques, le titre et le nombre de lignes. Enregistrez le modèle pour le réutiliser.</p>
                        <div class="rc-formats">
                            <a class="ui-btn accent sm" href="{{ route('reports.configure', $query) }}">Composer un rapport</a>
                        </div>
                        @foreach($templates as $tpl)
                            <div class="ui-row" style="gap:6px; border-top:1px solid var(--ui-line); padding-top:8px">
                                <span class="strong ui-sm" style="flex:1; min-width:120px">{{ $tpl->name }}</span>
                                @foreach(['pdf' => 'PDF', 'docx' => 'Word', 'xlsx' => 'Excel'] as $f => $label)
                                    <a class="ui-btn ghost sm" download href="{{ route('reports.generate', ['output' => 'custom', 'format' => $f, 'template' => $tpl->id] + $query) }}">{{ $label }}</a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="ui-card ui-card-b pad ui-sm ui-muted">
                    Besoin des anciens écrans ? <a href="{{ route('repartition.stats.report') }}">Rapport statistique (ancien)</a> ·
                    <a href="{{ route('repartition.dashboard') }}">Dashboard de répartition</a> ·
                    <a href="{{ route('admin.anomalies.index') }}">Anomalies et corrections</a>
                </div>
            </div>
        </main>
    </div>
</div>
<script>
    (function () {
        const geo = @json($geo);
        const current = { dren: {{ (int) $filters['dren_id'] }}, cisco: {{ (int) $filters['cisco_id'] }}, cc: {{ (int) $filters['cc_id'] }} };
        const form = document.getElementById('rcFilters');
        const dren = document.getElementById('rcDren');
        const cisco = document.getElementById('rcCisco');
        const cc = document.getElementById('rcCc');

        function fill(select, items, placeholder, selected, label) {
            select.innerHTML = '';
            const first = document.createElement('option');
            first.value = '';
            first.textContent = placeholder;
            select.appendChild(first);
            items.forEach(function (item) {
                const o = document.createElement('option');
                o.value = String(item.id);
                o.textContent = label ? label(item) : item.nom;
                o.selected = Number(selected) === Number(item.id);
                select.appendChild(o);
            });
        }
        function ciscoItems() { return dren.value ? geo.ciscos.filter(function (c) { return String(c.dren_id) === dren.value; }) : geo.ciscos; }
        function ccItems() {
            if (cisco.value) { return geo.ccs.filter(function (c) { return String(c.cisco_id) === cisco.value; }); }
            if (dren.value) {
                const ids = ciscoItems().map(function (c) { return c.id; });
                return geo.ccs.filter(function (c) { return ids.indexOf(c.cisco_id) !== -1; });
            }
            return geo.ccs.slice(0, 400);
        }

        fill(dren, geo.drens, 'Toutes', current.dren);
        fill(cisco, ciscoItems(), 'Toutes', current.cisco);
        fill(cc, ccItems(), 'Tous', current.cc);

        dren.addEventListener('change', function () { fill(cisco, ciscoItems(), 'Toutes', 0); fill(cc, ccItems(), 'Tous', 0); form.submit(); });
        cisco.addEventListener('change', function () { fill(cc, ccItems(), 'Tous', 0); form.submit(); });
        cc.addEventListener('change', function () { form.submit(); });
        form.querySelectorAll('[data-submit]').forEach(function (el) { el.addEventListener('change', function () { form.submit(); }); });
    })();
</script>
</body>
</html>

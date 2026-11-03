<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Composer un rapport</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .cf-sections { display: flex; flex-direction: column; }
        .cf-row { display: grid; grid-template-columns: minmax(0, 1fr) 190px 150px; gap: 12px; align-items: center; padding: 10px 18px; border-top: 1px solid var(--ui-line); }
        .cf-row:first-child { border-top: 0; }
        .cf-row.is-off { opacity: .55; }
        .cf-head { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: var(--ui-muted); font-weight: 700; }
        @media (max-width: 800px) { .cf-row { grid-template-columns: 1fr; } }
        .cf-tpl { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 18px; border-top: 1px solid var(--ui-line); }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $selected = $config['sections'];
    $routeQuery = array_diff_key($query, ['annee_prev' => 1]);
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <div class="ui-crumb"><a href="{{ route('reports.index', $query) }}">Centre des rapports</a> › Rapport personnalisé</div>
                        <h1 class="ui-title">Composer un rapport</h1>
                        <p class="ui-sub">Cochez ce qui doit figurer dans le rapport, choisissez le graphique de chaque partie, puis générez-le en PDF, Word ou Excel. Les chiffres sont les mêmes que dans les autres sorties.</p>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                <form method="GET" action="{{ route('reports.generate', ['output' => 'custom', 'format' => 'html']) }}" id="cfForm" class="ui-page">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}" disabled>
                    @if($template)<input type="hidden" name="template_loaded" value="{{ $template->id }}">@endif

                    {{-- 1. Périmètre --}}
                    <div class="ui-card">
                        <div class="ui-card-h"><h2>1 · Périmètre</h2><small>Année, examen, comparaison et zone géographique</small></div>
                        <div class="ui-filter">
                            <label class="ui-field" style="min-width:120px"><span>Année scolaire</span>
                                <select name="annee" class="ui-select">@foreach($years as $y)<option value="{{ $y }}" {{ $filters['annee'] === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach</select>
                            </label>
                            <label class="ui-field" style="min-width:110px"><span>Examen</span>
                                <select name="type_examen" class="ui-select">@foreach(['BEPC', 'CEPE'] as $t)<option value="{{ $t }}" {{ $filters['type_examen'] === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach</select>
                            </label>
                            <label class="ui-field" style="min-width:150px"><span>Comparer avec</span>
                                <select name="annee_prev" class="ui-select">
                                    @foreach($prevYears as $y)<option value="{{ $y }}" {{ $filters['annee_prev'] === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach
                                    @if($filters['annee_prev'] !== '' && ! in_array($filters['annee_prev'], $prevYears, true))<option value="{{ $filters['annee_prev'] }}" selected>{{ $filters['annee_prev'] }} (aucune donnée)</option>@endif
                                    <option value="none" {{ ($query['annee_prev'] ?? '') === 'none' ? 'selected' : '' }}>Aucune comparaison</option>
                                </select>
                            </label>
                            <label class="ui-field"><span>DREN</span><select name="dren_id" id="cfDren" class="ui-select"><option value="">Toutes</option></select></label>
                            <label class="ui-field"><span>CISCO</span><select name="cisco_id" id="cfCisco" class="ui-select"><option value="">Toutes</option></select></label>
                            <label class="ui-field"><span>Centre de correction</span><select name="cc_id" id="cfCc" class="ui-select"><option value="">Tous</option></select></label>
                        </div>
                    </div>

                    {{-- 2. Contenu --}}
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div><h2>2 · Contenu du rapport</h2><small>Section, type de graphique, affichage</small></div>
                            <div class="ui-row">
                                <button type="button" class="ui-btn ghost sm" data-all="1">Tout cocher</button>
                                <button type="button" class="ui-btn ghost sm" data-all="0">Tout décocher</button>
                            </div>
                        </div>
                        <div class="cf-sections">
                            <div class="cf-row cf-head"><span>Section</span><span>Graphique</span><span>Afficher</span></div>
                            @foreach($sections as $key => $label)
                                <div class="cf-row {{ in_array($key, $selected, true) ? '' : 'is-off' }}" data-row>
                                    <label class="ui-check"><input type="checkbox" name="sections[]" value="{{ $key }}" {{ in_array($key, $selected, true) ? 'checked' : '' }} data-section> <span>{{ $label }}</span></label>
                                    <select name="charts[{{ $key }}]" class="ui-select">
                                        @foreach($chartChoices as $value => $text)<option value="{{ $value }}" {{ ($config['charts'][$key] ?? 'none') === $value ? 'selected' : '' }}>{{ $text }}</option>@endforeach
                                    </select>
                                    <select name="display[{{ $key }}]" class="ui-select">
                                        @foreach(['both' => 'Tableau + graphique', 'table' => 'Tableau seul', 'chart' => 'Graphique seul'] as $value => $text)<option value="{{ $value }}" {{ ($config['display'][$key] ?? 'both') === $value ? 'selected' : '' }}>{{ $text }}</option>@endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 3. Présentation --}}
                    <div class="ui-card">
                        <div class="ui-card-h"><h2>3 · Présentation</h2><small>Titre, en-têtes officiels, volume</small></div>
                        <div class="ui-filter">
                            <label class="ui-field" style="min-width:260px; flex:1"><span>Titre du rapport</span><input class="ui-input" name="title" value="{{ $config['title'] }}" placeholder="Ex. Rapport de la session BEPC 2026"></label>
                            <label class="ui-field" style="min-width:260px; flex:1"><span>Sous-titre</span><input class="ui-input" name="subtitle" value="{{ $config['subtitle'] }}"></label>
                            <label class="ui-field" style="min-width:220px"><span>Ligne d'en-tête 1</span><input class="ui-input" name="organisation_1" value="{{ $config['organisation_1'] }}"></label>
                            <label class="ui-field" style="min-width:220px"><span>Ligne d'en-tête 2</span><input class="ui-input" name="organisation_2" value="{{ $config['organisation_2'] }}"></label>
                            <label class="ui-field" style="min-width:200px"><span>Préparé par</span><input class="ui-input" name="author" value="{{ $config['author'] }}"></label>
                            <label class="ui-field" style="width:130px"><span>Top N (graphiques)</span><input class="ui-input" type="number" min="3" max="50" name="top_n" value="{{ $config['top_n'] }}"></label>
                            <label class="ui-field" style="width:170px"><span>Lignes max. (PDF/Word)</span><input class="ui-input" type="number" min="20" max="5000" name="max_rows" value="{{ $config['max_rows'] }}"></label>
                            <label class="ui-check"><input type="checkbox" name="cover" value="1" {{ $config['cover'] ? 'checked' : '' }}> Page de garde</label>
                        </div>
                    </div>

                    {{-- 4. Générer --}}
                    <div class="ui-card">
                        <div class="ui-card-h"><h2>4 · Générer</h2></div>
                        <div class="ui-card-b pad ui-row">
                            <button class="ui-btn" type="submit">Aperçu</button>
                            <button class="ui-btn accent" type="submit" formaction="{{ route('reports.generate', ['output' => 'custom', 'format' => 'pdf']) }}">PDF</button>
                            <button class="ui-btn" type="submit" formaction="{{ route('reports.generate', ['output' => 'custom', 'format' => 'docx']) }}">Word</button>
                            <button class="ui-btn" type="submit" formaction="{{ route('reports.generate', ['output' => 'custom', 'format' => 'xlsx']) }}">Excel</button>
                            <span class="ui-spacer"></span>
                            <input class="ui-input" style="width:240px" name="name" value="{{ $template->name ?? '' }}" placeholder="Nom du modèle à enregistrer">
                            <button class="ui-btn ghost" type="submit" formmethod="POST" formaction="{{ route('reports.templates.store') }}" onclick="this.form._token.disabled = false;">Enregistrer comme modèle</button>
                        </div>
                    </div>
                </form>

                @if($templates->isNotEmpty())
                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Modèles enregistrés</h2></div>
                        @foreach($templates as $tpl)
                            <div class="cf-tpl">
                                <span class="strong" style="flex:1; min-width:180px">{{ $tpl->name }} @if($template && $template->id === $tpl->id)<span class="ui-badge accent">chargé</span>@endif</span>
                                <a class="ui-btn ghost sm" href="{{ route('reports.configure', ['template' => $tpl->id] + $query) }}">Charger</a>
                                @foreach(['pdf' => 'PDF', 'docx' => 'Word', 'xlsx' => 'Excel'] as $f => $label)
                                    <a class="ui-btn ghost sm" download href="{{ route('reports.generate', ['output' => 'custom', 'format' => $f, 'template' => $tpl->id] + $query) }}">{{ $label }}</a>
                                @endforeach
                                <form method="POST" action="{{ route('reports.templates.destroy', $tpl) }}" data-confirm="Supprimer le modèle « {{ $tpl->name }} » ?" onsubmit="return confirm(this.dataset.confirm);">
                                    @csrf
                                    @method('DELETE')
                                    <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </main>
    </div>
</div>
<script>
    (function () {
        // Sections décochées = lignes grisées ; boutons « tout cocher / décocher ».
        document.querySelectorAll('[data-section]').forEach(function (box) {
            box.addEventListener('change', function () { box.closest('[data-row]').classList.toggle('is-off', !box.checked); });
        });
        document.querySelectorAll('[data-all]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.querySelectorAll('[data-section]').forEach(function (box) { box.checked = btn.getAttribute('data-all') === '1'; box.dispatchEvent(new Event('change')); });
            });
        });

        // Périmètre : DREN > CISCO > centre de correction.
        const geo = @json($geo);
        const current = { dren: {{ (int) $filters['dren_id'] }}, cisco: {{ (int) $filters['cisco_id'] }}, cc: {{ (int) $filters['cc_id'] }} };
        const dren = document.getElementById('cfDren');
        const cisco = document.getElementById('cfCisco');
        const cc = document.getElementById('cfCc');
        function fill(select, items, placeholder, selected) {
            select.innerHTML = '';
            const first = document.createElement('option');
            first.value = ''; first.textContent = placeholder; select.appendChild(first);
            items.forEach(function (item) {
                const o = document.createElement('option');
                o.value = String(item.id); o.textContent = item.nom; o.selected = Number(selected) === Number(item.id);
                select.appendChild(o);
            });
        }
        function ciscoItems() { return dren.value ? geo.ciscos.filter(function (c) { return String(c.dren_id) === dren.value; }) : geo.ciscos; }
        function ccItems() {
            if (cisco.value) { return geo.ccs.filter(function (c) { return String(c.cisco_id) === cisco.value; }); }
            if (dren.value) { const ids = ciscoItems().map(function (c) { return c.id; }); return geo.ccs.filter(function (c) { return ids.indexOf(c.cisco_id) !== -1; }); }
            return geo.ccs.slice(0, 400);
        }
        fill(dren, geo.drens, 'Toutes', current.dren);
        fill(cisco, ciscoItems(), 'Toutes', current.cisco);
        fill(cc, ccItems(), 'Tous', current.cc);
        dren.addEventListener('change', function () { fill(cisco, ciscoItems(), 'Toutes', 0); fill(cc, ccItems(), 'Tous', 0); });
        cisco.addEventListener('change', function () { fill(cc, ccItems(), 'Tous', 0); });
    })();
</script>
</body>
</html>

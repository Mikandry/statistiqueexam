<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Âges min et max des candidats</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .ag-edit > summary { list-style: none; cursor: pointer; display: inline-flex; }
        .ag-edit > summary::-webkit-details-marker { display: none; }
        .ag-edit-form { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: 8px; min-width: 520px; padding: 10px; border: 1px solid var(--ui-line); border-radius: 12px; background: #fbfcfe; }
        .ag-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        @media (max-width: 1100px) { .ag-two { grid-template-columns: 1fr; } }
        .ag-form { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; padding: 20px 24px; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $q = ['annee' => $f['annee'], 'type_examen' => $f['type'], 'n' => $f['n'], 'ref' => $f['ref']];
    $pctVerif = $totals->n > 0 ? round($totals->verif / $totals->n * 100) : 0;
    $pctCalled = $totals->n > 0 ? round($totals->called / $totals->n * 100) : 0;
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Âges minimum et maximum</h1>
                        <p class="ui-sub">Chaque CISCO (ou DREN) signale au moins <b>{{ $minPerZone }} candidats</b> : le plus jeune et le plus âgé. La plateforme affiche les {{ $f['n'] }} plus jeunes et les {{ $f['n'] }} plus âgés, la couverture par CISCO / DREN, et vous cochez « source vérifiée » et « déjà appelé ».</p>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif
                @if(session('import_errors'))<div class="ui-note warn">@foreach(session('import_errors') as $m)<div>{{ $m }}</div>@endforeach</div>@endif

                <form method="GET" class="ui-card" id="filterForm">
                    <div class="ui-filter">
                        <label class="ui-field" style="min-width:130px"><span>Année scolaire</span>
                            <input class="ui-input" name="annee" value="{{ $f['annee'] }}" list="yearsList" pattern="\d{4}-\d{4}">
                            <datalist id="yearsList">@foreach($years as $y)<option value="{{ $y }}">@endforeach</datalist>
                        </label>
                        <label class="ui-field" style="min-width:110px"><span>Examen</span>
                            <select class="ui-select" name="type_examen" onchange="this.form.submit()"><option value="BEPC" {{ $f['type'] === 'BEPC' ? 'selected' : '' }}>BEPC</option><option value="CEPE" {{ $f['type'] === 'CEPE' ? 'selected' : '' }}>CEPE</option></select>
                        </label>
                        <label class="ui-field" style="min-width:110px"><span>Afficher</span>
                            <select class="ui-select" name="n" onchange="this.form.submit()"><option value="5" {{ $f['n'] === 5 ? 'selected' : '' }}>5 par liste</option><option value="10" {{ $f['n'] === 10 ? 'selected' : '' }}>10 par liste</option></select>
                        </label>
                        <label class="ui-field"><span>DREN</span><select class="ui-select" name="dren_id" id="fDren"><option value="">Toutes</option></select></label>
                        <label class="ui-field"><span>CISCO</span><select class="ui-select" name="cisco_id" id="fCisco"><option value="">Toutes</option></select></label>
                        <label class="ui-field" style="min-width:110px"><span>Genre</span>
                            <select class="ui-select" name="genre"><option value="">Tous</option><option value="M" {{ $f['genre'] === 'M' ? 'selected' : '' }}>Garçons</option><option value="F" {{ $f['genre'] === 'F' ? 'selected' : '' }}>Filles</option></select>
                        </label>
                        <label class="ui-field" style="min-width:150px"><span>Âge calculé au</span><input class="ui-input" type="date" name="ref" value="{{ $f['ref'] }}"></label>
                        <label class="ui-field" style="min-width:170px; flex:1"><span>Nom du candidat</span><input class="ui-input" type="search" name="q" value="{{ $f['q'] }}" placeholder="Rechercher…"></label>
                        <input type="hidden" name="niveau" value="{{ $f['niveau'] }}">
                        <div class="ui-row"><button class="ui-btn" type="submit">Filtrer</button><a class="ui-btn ghost" href="{{ route('ages.index', ['annee' => $f['annee'], 'type_examen' => $f['type']]) }}">Réinitialiser</a></div>
                    </div>
                </form>

                <div class="ui-grid c5 keep2">
                    <div class="ui-kpi accent"><div class="l">Candidats saisis</div><div class="v">{{ number_format($totals->n, 0, ',', ' ') }}</div><div class="n">{{ $totals->garcons }} garçon(s) · {{ $totals->filles }} fille(s)</div></div>
                    <div class="ui-kpi {{ $covered === $zones && $zones > 0 ? 'green' : 'amber' }}"><div class="l">{{ $f['niveau'] === 'dren' ? 'DREN couvertes' : 'CISCO couvertes' }}</div><div class="v">{{ $covered }} / {{ $zones }}</div><div class="n">au moins {{ $minPerZone }} candidats</div></div>
                    <div class="ui-kpi blue"><div class="l">Source vérifiée</div><div class="v">{{ $pctVerif }} %</div><div class="n">{{ $totals->verif }} sur {{ $totals->n }}</div></div>
                    <div class="ui-kpi violet"><div class="l">Déjà appelés</div><div class="v">{{ $pctCalled }} %</div><div class="n">{{ $totals->called }} sur {{ $totals->n }}</div></div>
                    <div class="ui-kpi slate"><div class="l">Examen</div><div class="v">{{ $f['type'] }}</div><div class="n">{{ $f['annee'] }}</div></div>
                </div>

                <div class="ag-two">
                    @foreach([['Les '.$f['n'].' plus jeunes', $youngest], ['Les '.$f['n'].' plus âgés', $oldest]] as [$title, $rows])
                        <div class="ui-card">
                            <div class="ui-card-h"><h2>{{ $title }}</h2><small>{{ $f['type'] }} {{ $f['annee'] }} — âge au {{ \Illuminate\Support\Carbon::parse($f['ref'])->format('d/m/Y') }}</small></div>
                            <div class="ui-table-wrap">
                                <table class="ui-table">
                                    <thead><tr><th>#</th><th>Candidat</th><th>DREN / CISCO</th><th>Naissance</th><th>Âge</th><th>Genre</th><th>Suivi</th></tr></thead>
                                    <tbody>
                                    @forelse($rows as $i => $row)
                                        @include('ages._row', ['row' => $row, 'rank' => $i + 1, 'manage' => false, 'isAdmin' => $isAdmin])
                                    @empty
                                        <tr><td colspan="7" class="ui-empty">Aucun candidat saisi pour ces filtres.</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Couverture --}}
                <div class="ui-card">
                    <div class="ui-card-h">
                        <div><h2>Couverture par {{ $f['niveau'] === 'dren' ? 'DREN' : 'CISCO' }}</h2><small>Il faut au moins {{ $minPerZone }} candidats saisis (le plus jeune et le plus âgé).</small></div>
                        <div class="ui-row">
                            <a class="ui-btn sm {{ $f['niveau'] === 'cisco' ? '' : 'ghost' }}" href="{{ route('ages.index', request()->except(['niveau', 'page_couverture']) + ['niveau' => 'cisco']) }}">Par CISCO</a>
                            <a class="ui-btn sm {{ $f['niveau'] === 'dren' ? '' : 'ghost' }}" href="{{ route('ages.index', request()->except(['niveau', 'page_couverture']) + ['niveau' => 'dren']) }}">Par DREN</a>
                            <a class="ui-btn sm {{ $f['manque'] ? 'accent' : 'ghost' }}" href="{{ route('ages.index', request()->except(['manque', 'page_couverture']) + ($f['manque'] ? [] : ['manque' => 1])) }}">{{ $f['manque'] ? '✓ ' : '' }}Seulement les manquants</a>
                        </div>
                    </div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead><tr><th>DREN</th>@if($f['niveau'] === 'cisco')<th>CISCO</th>@endif<th class="num">Candidats</th><th>Plus jeune</th><th>Plus âgé</th><th class="num">Vérifiés</th><th class="num">Appelés</th><th>État</th></tr></thead>
                            <tbody>
                            @forelse($coverage as $z)
                                <tr>
                                    <td class="strong">{{ $z->dren }}</td>
                                    @if($f['niveau'] === 'cisco')<td>{{ $z->cisco }}</td>@endif
                                    <td class="num strong">{{ $z->n }}</td>
                                    <td>{{ $z->plus_jeune ? \Illuminate\Support\Carbon::parse($z->plus_jeune)->format('d/m/Y') : '—' }}</td>
                                    <td>{{ $z->plus_age ? \Illuminate\Support\Carbon::parse($z->plus_age)->format('d/m/Y') : '—' }}</td>
                                    <td class="num">{{ $z->verif }}</td>
                                    <td class="num">{{ $z->called }}</td>
                                    <td>
                                        @if($z->n >= $minPerZone)<span class="ui-badge green">Complet</span>
                                        @elseif($z->n === 1)<span class="ui-badge amber">Il en manque 1</span>
                                        @else<span class="ui-badge red">Aucun candidat</span>@endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="ui-empty">{{ $f['manque'] ? 'Toutes les zones sont complètes.' : 'Aucune zone.' }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($coverage->hasPages())<div style="padding:14px 24px; border-top:1px solid var(--ui-line)">{{ $coverage->links() }}</div>@endif
                </div>

                {{-- Saisie --}}
                <div class="ui-card">
                    <div class="ui-card-h"><div><h2>Ajouter un candidat</h2><small>Pour {{ $f['type'] }} {{ $f['annee'] }}. Le nom est enregistré en majuscules.</small></div></div>
                    <form method="POST" action="{{ route('ages.store') }}" id="addForm">
                        @csrf
                        <input type="hidden" name="annee" value="{{ $f['annee'] }}"><input type="hidden" name="type_examen" value="{{ $f['type'] }}">
                        <div class="ag-form">
                            <label class="ui-field"><span>DREN</span><select class="ui-select" name="dren_id" id="aDren" required><option value="">Choisir…</option></select></label>
                            <label class="ui-field"><span>CISCO (facultatif si collecte par DREN)</span><select class="ui-select" name="cisco_id" id="aCisco"><option value="">—</option></select></label>
                            <label class="ui-field"><span>Nom</span><input class="ui-input" name="nom" value="{{ old('nom') }}" required maxlength="120"></label>
                            <label class="ui-field"><span>Prénom(s)</span><input class="ui-input" name="prenom" value="{{ old('prenom') }}" maxlength="160"></label>
                            <label class="ui-field"><span>Date de naissance</span><input class="ui-input" type="date" name="date_naissance" value="{{ old('date_naissance') }}" required max="{{ now()->format('Y-m-d') }}"></label>
                            <label class="ui-field"><span>Genre</span><select class="ui-select" name="genre" required><option value="">Choisir…</option><option value="M" {{ old('genre') === 'M' ? 'selected' : '' }}>Garçon</option><option value="F" {{ old('genre') === 'F' ? 'selected' : '' }}>Fille</option></select></label>
                            <label class="ui-field"><span>Remarque</span><input class="ui-input" name="remarque" value="{{ old('remarque') }}" maxlength="500"></label>
                            <div style="display:flex; flex-direction:column; gap:8px; justify-content:center">
                                <label class="ui-check"><input type="checkbox" name="source_verifiee" value="1"> Source vérifiée</label>
                                <label class="ui-check"><input type="checkbox" name="appele" value="1"> Déjà appelé</label>
                            </div>
                        </div>
                        <div class="ui-card-b pad ui-row" style="border-top:1px solid var(--ui-line)"><button class="ui-btn accent" type="submit">Enregistrer le candidat</button></div>
                    </form>
                </div>

                <div class="ui-card">
                    <div class="ui-card-h"><div><h2>Importer une liste (Excel ou CSV)</h2><small>Plusieurs candidats d'un coup : DREN, CISCO, nom, prénom(s), date de naissance, genre.</small></div><a class="ui-btn ghost sm" href="{{ route('ages.template') }}">Télécharger le modèle</a></div>
                    <form method="POST" action="{{ route('ages.import') }}" enctype="multipart/form-data" class="ui-card-b pad ui-row">
                        @csrf
                        <input type="hidden" name="annee" value="{{ $f['annee'] }}"><input type="hidden" name="type_examen" value="{{ $f['type'] }}">
                        <input class="ui-input" type="file" name="file" required accept=".xlsx,.xls,.ods,.csv,.txt" style="max-width:420px; padding-top:8px">
                        <button class="ui-btn accent" type="submit">Importer pour {{ $f['type'] }} {{ $f['annee'] }}</button>
                    </form>
                </div>

                {{-- Liste complète --}}
                <div class="ui-card">
                    <div class="ui-card-h"><div><h2>Tous les candidats saisis</h2><small>{{ number_format($list->total(), 0, ',', ' ') }} candidat(s) — les plus récents d'abord</small></div></div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead><tr><th>Candidat</th><th>DREN / CISCO</th><th>Naissance</th><th>Âge</th><th>Genre</th><th>Suivi</th><th></th></tr></thead>
                            <tbody>
                            @forelse($list as $row)
                                @include('ages._row', ['row' => $row, 'manage' => true, 'isAdmin' => $isAdmin])
                            @empty
                                <tr><td colspan="7" class="ui-empty">Aucun candidat saisi.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($list->hasPages())<div style="padding:14px 24px; border-top:1px solid var(--ui-line)">{{ $list->links() }}</div>@endif
                </div>
            </div>
        </main>
    </div>
</div>
<script>
    window.AGES = { drens: @json($drens), ciscos: @json($ciscos), dren: {{ (int) $f['dren_id'] }}, cisco: {{ (int) $f['cisco_id'] }}, token: @json(csrf_token()) };
</script>
<script>
@verbatim
(function () {
    'use strict';
    var D = window.AGES;
    function fill(select, items, placeholder, selected) {
        select.innerHTML = '';
        var first = document.createElement('option'); first.value = ''; first.textContent = placeholder; select.appendChild(first);
        items.forEach(function (it) { var o = document.createElement('option'); o.value = String(it.id); o.textContent = it.nom; o.selected = Number(selected) === Number(it.id); select.appendChild(o); });
    }
    function cascade(drenId, ciscoId, drenSel, ciscoSel, auto) {
        var dren = document.getElementById(drenId), cisco = document.getElementById(ciscoId);
        if (!dren || !cisco) { return; }
        function ciscos() { return dren.value ? D.ciscos.filter(function (c) { return String(c.dren_id) === dren.value; }) : (auto ? [] : D.ciscos); }
        fill(dren, D.drens, auto ? 'Choisir…' : 'Toutes', drenSel);
        fill(cisco, ciscos(), auto ? '—' : 'Toutes', ciscoSel);
        dren.addEventListener('change', function () { fill(cisco, ciscos(), auto ? '—' : 'Toutes', 0); });
    }
    cascade('fDren', 'fCisco', D.dren, D.cisco, false);
    cascade('aDren', 'aCisco', 0, 0, true);

    // « Source vérifiée » et « déjà appelé » : enregistrés immédiatement, sans recharger la page.
    document.addEventListener('change', function (e) {
        var box = e.target.closest ? e.target.closest('[data-toggle]') : null;
        if (!box) { return; }
        fetch(box.getAttribute('data-url'), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': D.token, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ champ: box.getAttribute('data-toggle'), valeur: box.checked ? 1 : 0 })
        }).then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); })
          .then(function (d) { box.parentNode.title = box.checked ? ('Fait par ' + (d.par || '') + ' le ' + (d.le || '')) : 'Non coché'; })
          .catch(function () { box.checked = !box.checked; alert('Enregistrement impossible : réessayez.'); });
    });
})();
@endverbatim
</script>
</body>
</html>

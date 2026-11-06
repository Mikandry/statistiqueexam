<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Statistiques</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        nav[role="navigation"] svg { width: 16px; height: 16px; }
        nav[role="navigation"] a, nav[role="navigation"] span { font-size: 12px; }
        .st-sticky { position: sticky; top: 8px; z-index: 30; }
        .st-toggle { width: 28px; height: 28px; border-radius: 8px; border: 1px solid var(--ui-line-2); background: #fff; cursor: pointer; font-size: .8rem; color: var(--ui-ink-2); }
        .st-toggle[aria-expanded="true"] { background: var(--ui-ink); color: #fff; border-color: var(--ui-ink); }
        .st-detail > td { background: #f8fafc; padding: 14px 16px !important; }
        .st-detail-grid { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 16px; }
        @media (max-width: 1000px) { .st-detail-grid { grid-template-columns: 1fr; } }
        .st-rooms { max-height: 320px; overflow: auto; border: 1px solid var(--ui-line); border-radius: 10px; background: #fff; }
        .st-rooms .ui-table th { top: 0; }
        .st-eff { width: 90px; height: 32px; padding: 0 8px; border: 1px solid var(--ui-line-2); border-radius: 8px; text-align: right; font-variant-numeric: tabular-nums; }
        .st-panel { border: 1px solid var(--ui-line); border-radius: 10px; background: #fff; padding: 12px 14px; }
        .st-panel + .st-panel { margin-top: 12px; }
        .st-panel h4 { margin: 0 0 8px; font-size: .8rem; font-weight: 750; letter-spacing: .04em; text-transform: uppercase; color: var(--ui-muted); }
        .st-settings > summary { cursor: pointer; list-style: none; }
        .st-settings > summary::-webkit-details-marker { display: none; }
        .st-settings[open] .st-caret { transform: rotate(90deg); }
        .st-caret { display: inline-block; transition: transform .15s ease; color: var(--ui-muted); }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Administration Statistiques</h1>
                        <p class="ui-sub">Une ligne par centre. Dépliez un centre pour corriger ses effectifs, changer son point de largage ou effacer ses données.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn ghost" href="{{ route('bepc.repartition.create') }}">Saisie</a>
                        <a class="ui-btn {{ $pendingCorrections > 0 ? 'accent' : 'ghost' }}" href="{{ route('admin.anomalies.index') }}">
                            Anomalies et corrections
                            @if($pendingCorrections > 0)<span class="ui-badge amber">{{ $pendingCorrections }} demande(s)</span>@endif
                        </a>
                        <a class="ui-btn ghost" href="{{ route('admin.users.index') }}">Utilisateurs</a>
                        <a class="ui-btn ghost" href="{{ route('admin.references.index') }}">Référentiels</a>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                @if($pendingCorrections > 0)
                    <div class="ui-note warn">
                        {{ $pendingCorrections }} demande(s) de correction envoyée(s) par des utilisateurs attendent votre décision.
                        <a href="{{ route('admin.anomalies.index', ['tab' => 'demandes']) }}"><strong>Les traiter</strong></a>
                    </div>
                @endif

                <details class="ui-card st-settings">
                    <summary class="ui-card-h">
                        <div>
                            <h2><span class="st-caret">▸</span> Paramètres généraux</h2>
                            <small>Marges, capacités, pages par matière, axes et points de largage, ordre de tirage</small>
                        </div>
                        <span class="ui-badge">Replié par défaut</span>
                    </summary>
                    <div class="ui-card-b pad" style="border-top:1px solid var(--ui-line)">
                        @include('admin.statistics._general-settings')
                    </div>
                </details>

                {{-- Filtres : restent visibles pendant le défilement --}}
                <form method="GET" class="ui-card st-sticky" id="statsFilterForm">
                    <div class="ui-filter">
                        <label class="ui-field" style="min-width:110px"><span>Année</span>
                            <select id="annee" name="annee" class="ui-select">
                                <option value="">Toutes</option>
                                @foreach($annees as $annee)
                                    <option value="{{ $annee }}" {{ $filters['annee'] === $annee ? 'selected' : '' }}>{{ $annee }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:100px"><span>Examen</span>
                            <select id="type_examen" name="type_examen" class="ui-select">
                                <option value="ALL" {{ $filters['type_examen'] === 'ALL' ? 'selected' : '' }}>Tous</option>
                                <option value="BEPC" {{ $filters['type_examen'] === 'BEPC' ? 'selected' : '' }}>BEPC</option>
                                <option value="CEPE" {{ $filters['type_examen'] === 'CEPE' ? 'selected' : '' }}>CEPE</option>
                            </select>
                        </label>
                        <label class="ui-field"><span>DREN</span>
                            <select id="dren_id" name="dren_id" class="ui-select">
                                <option value="">Toutes</option>
                                @foreach($drens as $dren)
                                    <option value="{{ $dren->id }}" {{ (int) $filters['dren_id'] === (int) $dren->id ? 'selected' : '' }}>{{ $dren->nom }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field"><span>CISCO</span>
                            <select id="cisco_id" name="cisco_id" class="ui-select">
                                <option value="">Toutes</option>
                            </select>
                        </label>
                        <label class="ui-field"><span>Centre de correction</span>
                            <select id="centre_correction_id" name="centre_correction_id" class="ui-select">
                                <option value="">Tous</option>
                            </select>
                        </label>
                        <label class="ui-field"><span>Axe</span>
                            <select name="axe" class="ui-select">
                                <option value="">Tous</option>
                                @foreach($axeOptions as $option)
                                    <option value="{{ $option }}" {{ $filters['axe'] === $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field"><span>Point de largage</span>
                            <select name="point" class="ui-select">
                                <option value="">Tous</option>
                                @foreach($pointOptions as $option)
                                    <option value="{{ $option }}" {{ $filters['point'] === $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:180px; flex:1"><span>Nom du centre d'écrit</span>
                            <input id="centre_search" name="centre_search" type="search" value="{{ $filters['centre_search'] }}" placeholder="Rechercher…" class="ui-input">
                        </label>
                        {{-- Le centre exact reste filtrable (liens, signets) sans charger des milliers d'options --}}
                        <input type="hidden" id="centre_ecrit_id" name="centre_ecrit_id" value="{{ $filters['centre_ecrit_id'] ?: '' }}">
                        <div class="ui-row">
                            <button class="ui-btn" type="submit">Filtrer</button>
                            <a class="ui-btn ghost" href="{{ route('admin.statistics.index') }}">Réinitialiser</a>
                        </div>
                    </div>
                    @if($filters['centre_ecrit_id'] > 0)
                        <div class="ui-note info" style="margin:0 18px 14px">
                            Filtré sur un seul centre d'écrit.
                            <a href="{{ route('admin.statistics.index', array_filter(request()->except(['centre_ecrit_id', 'page']))) }}"><strong>Retirer ce filtre</strong></a>
                        </div>
                    @endif
                </form>

                <div class="ui-card">
                    <div class="ui-card-h">
                        <div>
                            <h2>{{ number_format($groups->total(), 0, ',', ' ') }} centre(s) saisi(s)</h2>
                            <small>Page {{ $groups->currentPage() }} sur {{ $groups->lastPage() }} · 25 centres par page</small>
                        </div>
                        <div class="ui-row">
                            <button type="button" class="ui-btn ghost sm" data-rows="open">Tout déplier</button>
                            <button type="button" class="ui-btn ghost sm" data-rows="close">Tout replier</button>
                        </div>
                    </div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead>
                            <tr>
                                <th style="width:44px"></th>
                                <th>Centre d'écrit</th>
                                <th>DREN / CISCO</th>
                                <th>Année</th>
                                <th class="num">Salles</th>
                                <th class="num">Candidats</th>
                                <th>Axe · point de largage</th>
                                <th>Saisi par</th>
                            </tr>
                            </thead>
                            @forelse($groups as $group)
                                @php
                                    $centre = $centres->get($group->centre_ecrit_id);
                                    $key = $group->centre_ecrit_id.'|'.$group->annee;
                                    $salles = $sallesByGroup->get($key, collect());
                                    $rowId = 'detail-'.$loop->index;
                                    $cisco = $centre?->centreCorrection?->cisco;
                                    $label = $centre?->nom ?? ('Centre #'.$group->centre_ecrit_id);
                                    $inconsistent = (int) $group->nb_points > 1 || (int) $group->nb_axes > 1;
                                    $missing = trim((string) $group->point) === '' || trim((string) $group->axe) === '';
                                @endphp
                                <tbody>
                                <tr>
                                    <td>
                                        <button type="button" class="st-toggle" data-toggle-row="{{ $rowId }}" aria-expanded="{{ $autoOpen ? 'true' : 'false' }}" aria-label="Détails du centre {{ $label }}">{{ $autoOpen ? '−' : '+' }}</button>
                                    </td>
                                    <td class="strong">
                                        {{ $label }}
                                        <span class="sub">Correction : {{ $centre?->centreCorrection?->nom ?? '-' }} · #{{ $group->centre_ecrit_id }}</span>
                                    </td>
                                    <td>
                                        {{ $cisco?->dren?->nom ?? '-' }}
                                        <span class="sub">{{ $cisco?->nom ?? '-' }}</span>
                                    </td>
                                    <td>
                                        {{ $group->annee }}
                                        <span class="sub">{{ (int) $group->is_cepe === 1 ? 'CEPE' : 'BEPC' }}</span>
                                    </td>
                                    <td class="num">{{ number_format((int) $group->salles, 0, ',', ' ') }}</td>
                                    <td class="num strong">{{ number_format((int) $group->total_candidats, 0, ',', ' ') }}</td>
                                    <td>
                                        {{ $group->axe ?: '—' }}
                                        <span class="sub">{{ $group->point ?: '—' }}</span>
                                        @if($inconsistent)
                                            <span class="ui-badge red">axe/point multiples</span>
                                        @elseif($missing)
                                            <span class="ui-badge amber">à compléter</span>
                                        @endif
                                    </td>
                                    <td>{{ $group->saisi_par ?: '—' }}</td>
                                </tr>
                                <tr class="st-detail" id="{{ $rowId }}" {{ $autoOpen ? '' : 'hidden' }}>
                                    <td colspan="8">
                                        <div class="st-detail-grid">
                                            <form method="POST" action="{{ route('admin.statistics.bulk-update') }}" class="st-panel">
                                                @csrf
                                                <input type="hidden" name="centre_ecrit_id" value="{{ $group->centre_ecrit_id }}">
                                                <h4>Effectifs par salle</h4>
                                                @if(isset($withCategories[$key]))
                                                    <p class="ui-sm" style="margin:0 0 8px; color:var(--ui-amber)">Ce centre a un détail par programme (PS / PE). Modifier un total ici sans le détail sera signalé comme anomalie : pour un changement de répartition, ressaisissez le centre.</p>
                                                @endif
                                                <div class="st-rooms">
                                                    <table class="ui-table">
                                                        <thead><tr><th>Langue / option</th><th class="num">Salle</th><th class="num">Effectif</th></tr></thead>
                                                        <tbody>
                                                        @foreach($salles as $salle)
                                                            <tr>
                                                                <td>{{ $salle->langue }}</td>
                                                                <td class="num strong">{{ $salle->numero_salle }}</td>
                                                                <td class="num"><input class="st-eff" type="number" min="0" max="1000" name="rows[{{ $salle->id }}][effectif]" value="{{ $salle->effectif }}" aria-label="Effectif salle {{ $salle->numero_salle }}"></td>
                                                            </tr>
                                                        @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <div class="ui-row" style="margin-top:10px">
                                                    <button type="submit" class="ui-btn accent sm">Enregistrer les effectifs</button>
                                                    <span class="ui-muted ui-sm">Seul l'effectif est modifiable : salle, année et langue sont verrouillées.</span>
                                                </div>
                                            </form>

                                            <div>
                                                <div class="st-panel">
                                                    <h4>Axe et point de largage</h4>
                                                    @include('admin.partials.dispatch-change-form', [
                                                        'centreId' => $group->centre_ecrit_id,
                                                        'annee' => $group->annee,
                                                        'axe' => $inconsistent ? null : $group->axe,
                                                        'point' => $inconsistent ? null : $group->point,
                                                        'axeChoices' => $axeOptions,
                                                        'pointChoices' => $pointOptions,
                                                        'extraPoints' => array_filter([$cisco?->nom]),
                                                    ])
                                                    @if($inconsistent)
                                                        <p class="ui-sm" style="color:var(--ui-red); margin:8px 0 0">Les salles de ce centre n'ont pas toutes le même axe/point : choisissez les bons pour tout uniformiser.</p>
                                                    @endif
                                                </div>
                                                <div class="st-panel">
                                                    <h4>Effacer les données</h4>
                                                    <form method="POST" action="{{ route('admin.statistics.destroy-centre', $group->centre_ecrit_id) }}"
                                                          data-confirm="Supprimer toutes les statistiques {{ $group->annee }} du centre {{ $label }} ? Cette action est enregistrée dans l'historique."
                                                          onsubmit="return confirm(this.dataset.confirm);">
                                                        @csrf
                                                        @method('DELETE')
                                                        <input type="hidden" name="annee" value="{{ $group->annee }}">
                                                        <button type="submit" class="ui-btn danger sm">Supprimer la saisie {{ $group->annee }}</button>
                                                    </form>
                                                    <p class="ui-muted ui-sm" style="margin:8px 0 0">Le centre pourra être ressaisi ensuite. La suppression est tracée (nombre de lignes et de candidats).</p>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                </tbody>
                            @empty
                                <tbody><tr><td colspan="8" class="ui-empty">Aucune statistique ne correspond à ces filtres.</td></tr></tbody>
                            @endforelse
                        </table>
                    </div>
                    @if($groups->hasPages())
                        <div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $groups->links() }}</div>
                    @endif
                </div>
            </div>
        </main>
    </div>
</div>
@php
    $ciscosJs = $ciscos->map(fn ($item) => [
        'id' => $item->id,
        'dren_id' => $item->dren_id,
        'label' => ($item->dren->nom ?? '-').' / '.$item->nom,
    ])->values()->all();

    $centresCorrectionJs = $centresCorrection->map(fn ($item) => [
        'id' => $item->id,
        'cisco_id' => $item->cisco_id,
        'label' => ($item->cisco->nom ?? '-').' / '.$item->nom.' ('.$item->type_examen.')',
    ])->values()->all();
@endphp
<script>
    (function () {
        // ---- Lignes dépliables ----
        function setRow(btn, open) {
            const row = document.getElementById(btn.getAttribute('data-toggle-row'));
            if (!row) { return; }
            row.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.textContent = open ? '−' : '+';
        }
        document.querySelectorAll('[data-toggle-row]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setRow(btn, btn.getAttribute('aria-expanded') !== 'true');
            });
        });
        document.querySelectorAll('[data-rows]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const open = btn.getAttribute('data-rows') === 'open';
                document.querySelectorAll('[data-toggle-row]').forEach(function (b) { setRow(b, open); });
            });
        });

        // ---- Filtres en cascade DREN > CISCO > centre de correction ----
        const dren = document.getElementById('dren_id');
        const cisco = document.getElementById('cisco_id');
        const cc = document.getElementById('centre_correction_id');
        const ciscos = @json($ciscosJs);
        const centres = @json($centresCorrectionJs);
        if (!dren || !cisco || !cc) { return; }

        const LIMIT = 300; // au-delà, on invite à préciser le filtre plutôt que d'afficher des milliers d'options

        function fill(select, items, placeholder, selected) {
            select.innerHTML = '';
            const first = document.createElement('option');
            first.value = '';
            first.textContent = placeholder;
            select.appendChild(first);
            items.slice(0, LIMIT).forEach(function (item) {
                const o = document.createElement('option');
                o.value = String(item.id);
                o.textContent = item.label;
                o.selected = String(selected || '') === String(item.id);
                select.appendChild(o);
            });
            if (items.length > LIMIT) {
                const more = document.createElement('option');
                more.disabled = true;
                more.textContent = '… ' + (items.length - LIMIT) + ' autres : choisissez une CISCO pour affiner';
                select.appendChild(more);
            }
        }

        function refreshCiscos(selected) {
            const items = dren.value ? ciscos.filter(function (c) { return String(c.dren_id) === String(dren.value); }) : ciscos;
            fill(cisco, items, 'Toutes', selected);
        }

        function refreshCentres(selected) {
            let items = centres;
            if (cisco.value) {
                items = centres.filter(function (c) { return String(c.cisco_id) === String(cisco.value); });
            } else if (dren.value) {
                const ids = ciscos.filter(function (c) { return String(c.dren_id) === String(dren.value); }).map(function (c) { return String(c.id); });
                items = centres.filter(function (c) { return ids.indexOf(String(c.cisco_id)) !== -1; });
            }
            fill(cc, items, 'Tous', selected);
        }

        dren.addEventListener('change', function () { refreshCiscos(''); refreshCentres(''); });
        cisco.addEventListener('change', function () { refreshCentres(''); });

        refreshCiscos(@json((string) ($filters['cisco_id'] ?: '')));
        refreshCentres(@json((string) ($filters['centre_correction_id'] ?: '')));
    })();
</script>
</body>
</html>

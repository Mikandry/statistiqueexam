<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prévisualisation Dispatching</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .dp-sticky { position: sticky; top: 8px; z-index: 30; }
        .dp-axe > summary, .dp-point > summary, .dp-order > summary { cursor: pointer; list-style: none; }
        .dp-axe > summary::-webkit-details-marker, .dp-point > summary::-webkit-details-marker, .dp-order > summary::-webkit-details-marker { display: none; }
        .dp-caret { display: inline-block; transition: transform .15s ease; color: var(--ui-muted); }
        details[open] > summary .dp-caret { transform: rotate(90deg); }
        .dp-axe-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 14px 18px; }
        .dp-axe-head h2 { margin: 0; font-size: 1.05rem; font-weight: 750; }
        .dp-point { border-top: 1px solid var(--ui-line); }
        .dp-point-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 18px; background: #f8fafc; }
        .dp-point-head strong { font-size: .9rem; }
        .dp-axe-nav { display: flex; flex-wrap: wrap; gap: 6px; }
        .dp-chip { display: inline-flex; gap: 6px; align-items: center; padding: 5px 12px; border-radius: 999px; background: #fff; border: 1px solid var(--ui-line-2); font-size: .8rem; font-weight: 650; color: var(--ui-ink-2) !important; text-decoration: none !important; }
        .dp-chip:hover { border-color: var(--ui-accent); color: var(--ui-accent-ink) !important; }
        .dp-chip b { font-variant-numeric: tabular-nums; color: var(--ui-muted); font-weight: 650; }
        .dp-change > summary { cursor: pointer; display: inline-block; list-style: none; font-size: .75rem; font-weight: 700; color: var(--ui-blue); }
        .dp-change > summary::-webkit-details-marker { display: none; }
        .dp-change[open] { min-width: 330px; }
        .dp-change form { margin-top: 6px; }
        .dp-order-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px; max-height: 340px; overflow: auto; padding: 2px; }
        .dp-order-item { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border: 1px solid var(--ui-line); border-radius: 10px; background: #fff; }
        .dp-order-item input { width: 64px; height: 34px; text-align: center; font-weight: 700; border: 1px solid var(--ui-line-2); border-radius: 8px; }
        .dp-order-item span { flex: 1; min-width: 0; font-size: .85rem; font-weight: 600; overflow-wrap: anywhere; }
    </style>
</head>
<body class="bg-slate-100 text-slate-900">
@php
    $exportParams = [
        'annee' => $filters['annee'],
        'type_examen' => $filters['type_examen'],
        'dren' => $filters['dren'],
    ];
    if (($dispatchingOrder['selected_axe'] ?? '') !== '') {
        $exportParams['order_axe'] = $dispatchingOrder['selected_axe'];
        $exportParams['point_order_positions'] = $dispatchingOrder['positions'] ?? [];
    }
    $hasListFilter = $axeFilter !== '' || $pointFilter !== '' || $search !== '';
    $openAxes = $hasListFilter || $dispatchingByAxe->count() === 1;
    $canEdit = $canEditDispatch;
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">

                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Dispatching</h1>
                        <p class="ui-sub">Centres regroupés par axe puis par point de largage. Filtrez par axe ou par point pour ne voir qu'une partie de la liste.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn ghost" href="{{ route('repartition.dashboard', ['annee' => $filters['annee'], 'type_examen' => $filters['type_examen'], 'dren' => $filters['dren']]) }}">Dashboard</a>
                        <a class="ui-btn" href="{{ route('repartition.export.dispatching', $exportParams) }}">Exporter Excel</a>
                        <a class="ui-btn accent" href="{{ route('repartition.dispatching.colis', array_filter(['annee' => $filters['annee'], 'type_examen' => $filters['type_examen'], 'dren' => $filters['dren'], 'axe' => $axeFilter, 'point' => $pointFilter], fn ($v) => $v !== '')) }}">Colis · Fiche de largage · Accusé</a>
                        @if($canEdit)
                            <a class="ui-btn ghost" href="{{ route('admin.anomalies.index', ['tab' => 'anomalies']) }}">Anomalies</a>
                        @endif
                    </div>
                </div>

                @if(session('success'))<div class="ui-note ok">{{ session('success') }}</div>@endif
                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                {{-- Filtres : restent visibles pendant le défilement --}}
                <form method="GET" action="{{ route('repartition.export.dispatching.preview') }}" class="ui-card dp-sticky" id="dispatchFilterForm">
                    <div class="ui-filter">
                        <label class="ui-field" style="min-width:120px"><span>Année</span>
                            <select name="annee" class="ui-select" data-autosubmit>
                                <option value="">Toutes</option>
                                @foreach($annees as $annee)
                                    <option value="{{ $annee }}" {{ $filters['annee'] === $annee ? 'selected' : '' }}>{{ $annee }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:110px"><span>Examen</span>
                            <select name="type_examen" class="ui-select" data-autosubmit>
                                <option value="ALL" {{ $filters['type_examen'] === 'ALL' ? 'selected' : '' }}>Tous</option>
                                <option value="BEPC" {{ $filters['type_examen'] === 'BEPC' ? 'selected' : '' }}>BEPC</option>
                                <option value="CEPE" {{ $filters['type_examen'] === 'CEPE' ? 'selected' : '' }}>CEPE</option>
                            </select>
                        </label>
                        <label class="ui-field"><span>DREN</span>
                            <select name="dren" class="ui-select" data-autosubmit>
                                <option value="">Toutes</option>
                                @foreach($drens as $dren)
                                    <option value="{{ $dren }}" {{ $filters['dren'] === $dren ? 'selected' : '' }}>{{ $dren }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field"><span>Axe</span>
                            <select name="axe" id="filterAxe" class="ui-select" data-autosubmit>
                                <option value="">Tous les axes</option>
                                @foreach($axeOptions as $option)
                                    <option value="{{ $option }}" {{ $axeFilter === $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field"><span>Point de largage</span>
                            <select name="point" class="ui-select" data-autosubmit>
                                <option value="">{{ $axeFilter !== '' ? 'Tous les points de cet axe' : 'Tous les points' }}</option>
                                @foreach($pointOptions as $option)
                                    <option value="{{ $option }}" {{ $pointFilter === $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:170px; flex:1"><span>Centre ou CISCO</span>
                            <input type="search" name="q" value="{{ $search }}" class="ui-input" placeholder="Rechercher…">
                        </label>
                        <div class="ui-row">
                            <button class="ui-btn" type="submit">Filtrer</button>
                            @if($hasListFilter || $filters['dren'] !== '' || $filters['annee'] !== '' || $filters['type_examen'] !== 'ALL')
                                <a class="ui-btn ghost" href="{{ route('repartition.export.dispatching.preview') }}">Réinitialiser</a>
                            @endif
                        </div>
                    </div>
                </form>

                <div class="ui-grid c5 keep2">
                    <div class="ui-kpi accent"><div class="l">Centres</div><div class="v">{{ number_format($globalStats['total_centres'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi blue"><div class="l">Candidats</div><div class="v">{{ number_format($globalStats['total_candidats'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi violet"><div class="l">Salles</div><div class="v">{{ number_format($globalStats['total_salles'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi amber"><div class="l">Axes</div><div class="v">{{ number_format($globalStats['total_axes'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi slate"><div class="l">Points de largage</div><div class="v">{{ number_format($globalStats['total_points'], 0, ',', ' ') }}</div></div>
                </div>

                {{-- Ordre de livraison : replié par défaut, c'est un réglage occasionnel --}}
                <details class="ui-card dp-order" {{ request()->has('order_axe') ? 'open' : '' }}>
                    <summary class="dp-axe-head">
                        <span class="dp-caret">▸</span>
                        <h2>Ordre de livraison des points</h2>
                        <span class="ui-muted ui-sm">axe : {{ ($dispatchingOrder['selected_axe'] ?? '') !== '' ? $dispatchingOrder['selected_axe'] : '—' }}</span>
                    </summary>
                    <form method="GET" action="{{ route('repartition.export.dispatching.preview') }}" class="ui-card-b pad" style="border-top:1px solid var(--ui-line)">
                        @csrf
                        <input type="hidden" name="annee" value="{{ $filters['annee'] }}">
                        <input type="hidden" name="type_examen" value="{{ $filters['type_examen'] }}">
                        <input type="hidden" name="dren" value="{{ $filters['dren'] }}">
                        <input type="hidden" name="axe" value="{{ $axeFilter }}">
                        <input type="hidden" name="point" value="{{ $pointFilter }}">
                        <input type="hidden" name="q" value="{{ $search }}">

                        <div class="ui-row" style="margin-bottom:12px; align-items:flex-end">
                            <label class="ui-field" style="min-width:260px"><span>Axe à ordonner</span>
                                <select id="order_axe" name="order_axe" class="ui-select">
                                    @forelse(($dispatchingOrder['axes'] ?? collect()) as $axe)
                                        <option value="{{ $axe }}" {{ ($dispatchingOrder['selected_axe'] ?? '') === $axe ? 'selected' : '' }}>{{ $axe }}</option>
                                    @empty
                                        <option value="">Aucun axe disponible</option>
                                    @endforelse
                                </select>
                            </label>
                            <button class="ui-btn ghost" type="submit">Afficher les points</button>
                            <button class="ui-btn" type="submit">Prévisualiser l'ordre</button>
                            <button class="ui-btn accent" type="submit" formmethod="POST" formaction="{{ route('repartition.export.dispatching.order.save') }}">Enregistrer cet ordre</button>
                            <button class="ui-btn ghost" type="submit" formaction="{{ route('repartition.export.dispatching') }}">Télécharger avec cet ordre</button>
                        </div>

                        @if(($dispatchingOrder['ordered_points'] ?? collect())->isNotEmpty())
                            <div class="dp-order-grid">
                                @foreach(($dispatchingOrder['ordered_points'] ?? collect()) as $point)
                                    <label class="dp-order-item">
                                        <input type="number" min="1" name="point_order_positions[{{ $point }}]" value="{{ (int) (($dispatchingOrder['positions'][$point] ?? $loop->iteration)) }}">
                                        <span>{{ $point }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <div class="ui-note info">Choisissez un axe contenant des points de largage.</div>
                        @endif
                    </form>
                </details>

                @if($dispatchingByAxe->count() > 1)
                    <div class="dp-axe-nav" aria-label="Aller à un axe">
                        @foreach($dispatchingByAxe as $axe => $axeRows)
                            <a class="dp-chip" href="#axe-{{ $loop->iteration }}" data-open-target="axe-{{ $loop->iteration }}">{{ $axe }} <b>{{ $axeRows->count() }}</b></a>
                        @endforeach
                        <span class="ui-spacer"></span>
                        <button type="button" class="ui-btn ghost sm" data-toggle-all="open">Tout déplier</button>
                        <button type="button" class="ui-btn ghost sm" data-toggle-all="close">Tout replier</button>
                    </div>
                @elseif($dispatchingByAxe->count() === 1)
                    <div class="ui-row">
                        <button type="button" class="ui-btn ghost sm" data-toggle-all="open">Tout déplier</button>
                        <button type="button" class="ui-btn ghost sm" data-toggle-all="close">Tout replier</button>
                    </div>
                @endif

                <div id="dispatch-list" class="ui-page">
                    @forelse($dispatchingByAxe as $axe => $axeRows)
                        @php $pointGroups = $axeRows->groupBy('point_largage'); @endphp
                        <details class="ui-card dp-axe" id="axe-{{ $loop->iteration }}" {{ $openAxes ? 'open' : '' }}>
                            <summary class="dp-axe-head">
                                <span class="dp-caret">▸</span>
                                <h2>{{ $axe }}</h2>
                                <span class="ui-badge accent">{{ $pointGroups->count() }} point(s)</span>
                                <span class="ui-badge">{{ $axeRows->count() }} centre(s)</span>
                                <span class="ui-badge blue">{{ number_format($axeRows->sum('candidats'), 0, ',', ' ') }} candidats</span>
                                <span class="ui-badge violet">{{ number_format($axeRows->sum('salles'), 0, ',', ' ') }} salles</span>
                            </summary>

                            @foreach($pointGroups as $point => $pointRows)
                                <details class="dp-point" {{ ($pointFilter !== '' || $search !== '' || $pointGroups->count() === 1) ? 'open' : '' }}>
                                    <summary class="dp-point-head">
                                        <span class="dp-caret">▸</span>
                                        <strong>{{ $point }}</strong>
                                        <span class="ui-badge">{{ $pointRows->count() }} centre(s)</span>
                                        <span class="ui-badge blue">{{ number_format($pointRows->sum('candidats'), 0, ',', ' ') }} candidats</span>
                                        <span class="ui-badge violet">{{ number_format($pointRows->sum('salles'), 0, ',', ' ') }} salles</span>
                                    </summary>
                                    <div class="ui-table-wrap">
                                        <table class="ui-table">
                                            <thead>
                                            <tr>
                                                <th>DREN</th>
                                                <th>CISCO</th>
                                                <th>Centre</th>
                                                <th>Code</th>
                                                <th class="num">PS</th>
                                                <th class="num">PE</th>
                                                <th class="num">ESP</th>
                                                <th class="num">ALL</th>
                                                <th class="num">ANG</th>
                                                <th class="num">B</th>
                                                <th class="num">Salles</th>
                                                <th class="num">Total</th>
                                                @if($canEdit)<th>Axe / point</th>@endif
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach($pointRows as $row)
                                                <tr>
                                                    <td>{{ $row['dren'] }}</td>
                                                    <td>{{ $row['cisco'] }}</td>
                                                    <td class="strong">{{ $row['centre_ecrit'] }}</td>
                                                    <td>{{ $row['code_centre'] }}</td>
                                                    <td class="num">{{ $row['ps'] ? number_format($row['ps'], 0, ',', ' ') : '—' }}</td>
                                                    <td class="num">{{ $row['pe'] ? number_format($row['pe'], 0, ',', ' ') : '—' }}</td>
                                                    <td class="num">{{ number_format($row['esp'], 0, ',', ' ') }}</td>
                                                    <td class="num">{{ number_format($row['allemand'], 0, ',', ' ') }}</td>
                                                    <td class="num">{{ number_format($row['anglais'], 0, ',', ' ') }}</td>
                                                    <td class="num">{{ number_format($row['option_b'], 0, ',', ' ') }}</td>
                                                    <td class="num">{{ number_format($row['salles'], 0, ',', ' ') }}</td>
                                                    <td class="num strong">{{ number_format($row['candidats'], 0, ',', ' ') }}</td>
                                                    @if($canEdit)
                                                        <td>
                                                            <details class="dp-change">
                                                                <summary>Changer</summary>
                                                                @include('admin.partials.dispatch-change-form', [
                                                                    'centreId' => $row['centre_ecrit_id'],
                                                                    'annee' => $row['annee'],
                                                                    'axe' => $row['axe_dispatching'] === 'AXE NON RENSEIGNE' ? null : $row['axe_dispatching'],
                                                                    'point' => $row['point_largage'] === 'POINT NON RENSEIGNE' ? null : $row['point_largage'],
                                                                    'axeChoices' => $configuredAxes,
                                                                    'pointChoices' => $configuredPoints,
                                                                    'extraPoints' => [$row['cisco']],
                                                                ])
                                                            </details>
                                                        </td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            @endforeach
                        </details>
                    @empty
                        <div class="ui-card ui-empty">Aucun centre ne correspond à ces filtres.</div>
                    @endforelse
                </div>
            </div>
        </main>
    </div>
</div>
<script>
    (function () {
        const form = document.getElementById('dispatchFilterForm');
        if (form) {
            const axe = document.getElementById('filterAxe');
            const point = form.querySelector('select[name="point"]');
            form.querySelectorAll('[data-autosubmit]').forEach(function (el) {
                el.addEventListener('change', function () {
                    // Changer d'axe invalide le point choisi : on le remet à « tous » avant d'envoyer.
                    if (el === axe && point) { point.value = ''; }
                    form.submit();
                });
            });
        }

        document.querySelectorAll('[data-toggle-all]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const open = btn.getAttribute('data-toggle-all') === 'open';
                document.querySelectorAll('#dispatch-list details').forEach(function (d) { d.open = open; });
            });
        });

        // Un clic sur un axe de la barre le déplie avant d'y aller.
        document.querySelectorAll('[data-open-target]').forEach(function (a) {
            a.addEventListener('click', function () {
                const target = document.getElementById(a.getAttribute('data-open-target'));
                if (target) { target.open = true; }
            });
        });
    })();
</script>
</body>
</html>

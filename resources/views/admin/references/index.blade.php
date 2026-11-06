<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Référentiels</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        nav[role="navigation"] svg { width: 16px; height: 16px; }
        nav[role="navigation"] a, nav[role="navigation"] span { font-size: 12px; }
        .rf-crumbs { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: .85rem; }
        .rf-crumb { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: var(--ui-accent-soft); color: var(--ui-accent-ink) !important; font-weight: 650; text-decoration: none !important; }
        .rf-crumb.root { background: #e2e8f0; color: var(--ui-ink-2) !important; }
        .rf-crumb a { color: inherit !important; text-decoration: none !important; font-weight: 800; }
        .rf-sep { color: var(--ui-muted); }
        .ui-table tr.is-selected td { background: var(--ui-accent-soft); }
        .rf-edit > td { background: #f8fafc; padding: 12px 14px !important; }
        .rf-edit form { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
        .rf-edit .ui-field { min-width: 180px; flex: 1; }
        .rf-add > summary { cursor: pointer; list-style: none; }
        .rf-add > summary::-webkit-details-marker { display: none; }
        .rf-add-body { padding: 14px 18px; border-top: 1px solid var(--ui-line); background: #f8fafc; }
        .rf-add-body form { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
        .rf-add-body .ui-field { min-width: 190px; flex: 1; }
        .rf-scroll { max-height: 440px; overflow: auto; }
        .rf-inline { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .rf-inline .ui-input { max-width: 340px; }
        .rf-search { display: flex; gap: 8px; align-items: center; }
        .rf-search .ui-input { width: 230px; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $level = (string) request()->query('level', '');
    if (! in_array($level, ['dren', 'cisco', 'cc', 'ce', 'dispatch', 'inscription'], true)) {
        $level = $selectedCentreCorrectionId > 0 ? 'ce' : ($selectedCiscoId > 0 ? 'cc' : ($selectedDrenId > 0 ? 'cisco' : 'dren'));
    }

    // Lien vers un état de navigation : une valeur null/0 retire le paramètre ; pages et recherches repartent de zéro.
    $ref = function (array $over = []) use ($selectedProvinceId, $selectedDrenId, $selectedCiscoId, $selectedCentreCorrectionId, $selectedTypeExamen, $level) {
        $params = array_merge([
            'filter_province_id' => $selectedProvinceId,
            'filter_dren_id' => $selectedDrenId,
            'filter_cisco_id' => $selectedCiscoId,
            'filter_centre_correction_id' => $selectedCentreCorrectionId,
            'filter_type_examen' => $selectedTypeExamen,
            'level' => $level,
        ], $over);

        return route('admin.references.index', array_filter($params, fn ($v) => $v !== null && $v !== '' && $v !== 0)).'#ref-work';
    };

    $hiddenSelection = function () use ($selectedProvinceId, $selectedDrenId, $selectedCiscoId, $selectedCentreCorrectionId, $selectedTypeExamen) {
        $html = '';
        foreach (['filter_province_id' => $selectedProvinceId, 'filter_dren_id' => $selectedDrenId, 'filter_cisco_id' => $selectedCiscoId, 'filter_centre_correction_id' => $selectedCentreCorrectionId, 'filter_type_examen' => $selectedTypeExamen] as $name => $value) {
            if ($value !== 0 && $value !== '') {
                $html .= '<input type="hidden" name="'.$name.'" value="'.e($value).'">';
            }
        }

        return new \Illuminate\Support\HtmlString($html);
    };

    $zeroStats = ['drens' => 0, 'ciscos' => 0, 'centres_correction' => 0, 'centres_ecrit' => 0];
    $orphans = $provinceStats[0] ?? $zeroStats;
    $hasOrphans = array_sum($orphans) > 0;
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Référentiels</h1>
                        <p class="ui-sub">Choisissez une province, puis une DREN, puis une CISCO : seuls les centres concernés s'affichent, par pages, avec recherche.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn ghost" href="{{ route('admin.anomalies.index', ['tab' => 'doublons']) }}">Noms en double</a>
                        <a class="ui-btn ghost" href="{{ route('admin.statistics.index') }}">Statistiques</a>
                        <a class="ui-btn ghost" href="{{ route('admin.users.index') }}">Utilisateurs</a>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                <div class="ui-grid c5 keep2">
                    <div class="ui-kpi slate"><div class="l">Provinces</div><div class="v">{{ number_format($totals['provinces'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi accent"><div class="l">DREN</div><div class="v">{{ number_format($totals['drens'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi blue"><div class="l">CISCO</div><div class="v">{{ number_format($totals['ciscos'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi violet"><div class="l">Centres de correction</div><div class="v">{{ number_format($totals['centres_correction'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi amber"><div class="l">Centres d'écrit</div><div class="v">{{ number_format($totals['centres_ecrit'], 0, ',', ' ') }}</div></div>
                </div>

                {{-- ===== Étape 1 : provinces (tableau) ===== --}}
                <div class="ui-card" id="zone-filtres-referentiels">
                    <div class="ui-card-h">
                        <div>
                            <h2>1 · Province</h2>
                            <small>Cliquez sur une province pour ne voir que ses DREN, CISCO et centres.</small>
                        </div>
                        <div class="ui-row" title="Type d'examen des centres affichés">
                            @foreach(['BEPC' => 'BEPC', 'CEPE' => 'CEPE', 'ALL' => 'Tous'] as $value => $label)
                                <a class="ui-btn sm {{ $selectedTypeExamen === $value ? '' : 'ghost' }}" href="{{ $ref(['filter_type_examen' => $value]) }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    </div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead>
                            <tr>
                                <th>Province</th>
                                <th class="num">DREN</th>
                                <th class="num">CISCO</th>
                                <th class="num">Centres de correction</th>
                                <th class="num">Centres d'écrit</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr class="{{ $selectedProvinceId === 0 ? 'is-selected' : '' }}">
                                <td class="strong">Toutes les provinces</td>
                                <td class="num">{{ number_format($totals['drens'], 0, ',', ' ') }}</td>
                                <td class="num">{{ number_format($totals['ciscos'], 0, ',', ' ') }}</td>
                                <td class="num">{{ number_format($totals['centres_correction'], 0, ',', ' ') }}</td>
                                <td class="num">{{ number_format($totals['centres_ecrit'], 0, ',', ' ') }}</td>
                                <td style="text-align:right"><a class="ui-btn ghost sm" href="{{ $ref(['filter_province_id' => null, 'filter_dren_id' => null, 'filter_cisco_id' => null, 'filter_centre_correction_id' => null, 'level' => 'dren']) }}">Voir tout</a></td>
                            </tr>
                            @foreach($provinces as $province)
                                @php $st = $provinceStats[$province->id] ?? $zeroStats; @endphp
                                <tr class="{{ $selectedProvinceId === (int) $province->id ? 'is-selected' : '' }}">
                                    <td class="strong">{{ $province->nom }}</td>
                                    <td class="num">{{ number_format($st['drens'], 0, ',', ' ') }}</td>
                                    <td class="num">{{ number_format($st['ciscos'], 0, ',', ' ') }}</td>
                                    <td class="num">{{ number_format($st['centres_correction'], 0, ',', ' ') }}</td>
                                    <td class="num">{{ number_format($st['centres_ecrit'], 0, ',', ' ') }}</td>
                                    <td style="text-align:right"><a class="ui-btn {{ $selectedProvinceId === (int) $province->id ? 'accent' : 'ghost' }} sm" href="{{ $ref(['filter_province_id' => $province->id, 'filter_dren_id' => null, 'filter_cisco_id' => null, 'filter_centre_correction_id' => null, 'level' => 'dren']) }}">Ouvrir ▸</a></td>
                                </tr>
                            @endforeach
                            @if($hasOrphans)
                                <tr class="{{ $selectedProvinceId === -1 ? 'is-selected' : '' }}">
                                    <td class="strong">Sans province <span class="ui-badge amber">à rattacher</span></td>
                                    <td class="num">{{ number_format($orphans['drens'], 0, ',', ' ') }}</td>
                                    <td class="num">{{ number_format($orphans['ciscos'], 0, ',', ' ') }}</td>
                                    <td class="num">{{ number_format($orphans['centres_correction'], 0, ',', ' ') }}</td>
                                    <td class="num">{{ number_format($orphans['centres_ecrit'], 0, ',', ' ') }}</td>
                                    <td style="text-align:right"><a class="ui-btn ghost sm" href="{{ $ref(['filter_province_id' => -1, 'filter_dren_id' => null, 'filter_cisco_id' => null, 'filter_centre_correction_id' => null, 'level' => 'dren']) }}">Ouvrir ▸</a></td>
                                </tr>
                            @endif
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- ===== Fil d'Ariane ===== --}}
                <div class="rf-crumbs" id="ref-work">
                    <span class="ui-muted">Vous êtes dans :</span>
                    <span class="rf-crumb root">{{ $selectedProvince ? '' : ($selectedProvinceId === -1 ? 'Sans province' : 'Toutes les provinces') }}@if($selectedProvince){{ $selectedProvince->nom }} <a href="{{ $ref(['filter_province_id' => null, 'filter_dren_id' => null, 'filter_cisco_id' => null, 'filter_centre_correction_id' => null]) }}" title="Retirer">×</a>@endif</span>
                    @if($selectedDren)
                        <span class="rf-sep">›</span>
                        <span class="rf-crumb">{{ $selectedDren->nom }} <a href="{{ $ref(['filter_dren_id' => null, 'filter_cisco_id' => null, 'filter_centre_correction_id' => null, 'level' => 'dren']) }}" title="Retirer">×</a></span>
                    @endif
                    @if($selectedCisco)
                        <span class="rf-sep">›</span>
                        <span class="rf-crumb">{{ $selectedCisco->nom }} <a href="{{ $ref(['filter_cisco_id' => null, 'filter_centre_correction_id' => null, 'level' => 'cisco']) }}" title="Retirer">×</a></span>
                    @endif
                    @if($selectedCentreCorrection)
                        <span class="rf-sep">›</span>
                        <span class="rf-crumb">{{ $selectedCentreCorrection->nom }} <a href="{{ $ref(['filter_centre_correction_id' => null, 'level' => 'cc']) }}" title="Retirer">×</a></span>
                    @endif
                </div>

                {{-- ===== Niveaux : un seul tableau affiché à la fois ===== --}}
                <div class="ui-tabs">
                    <a class="ui-tab {{ $level === 'dren' ? 'is-active' : '' }}" href="{{ $ref(['level' => 'dren']) }}">2 · DREN ({{ number_format($drensPage->total(), 0, ',', ' ') }})</a>
                    <a class="ui-tab {{ $level === 'cisco' ? 'is-active' : '' }}" href="{{ $ref(['level' => 'cisco']) }}">3 · CISCO ({{ number_format($ciscosPage->total(), 0, ',', ' ') }})</a>
                    <a class="ui-tab {{ $level === 'cc' ? 'is-active' : '' }}" href="{{ $ref(['level' => 'cc']) }}">4 · Centres de correction ({{ number_format($centresCorrectionPage->total(), 0, ',', ' ') }})</a>
                    <a class="ui-tab {{ $level === 'ce' ? 'is-active' : '' }}" href="{{ $ref(['level' => 'ce']) }}">5 · Centres d'écrit ({{ number_format($centresEcritPage->total(), 0, ',', ' ') }})</a>
                    <a class="ui-tab {{ $level === 'dispatch' ? 'is-active' : '' }}" href="{{ $ref(['level' => 'dispatch']) }}">Axes et points de largage</a>
                    <a class="ui-tab {{ $level === 'inscription' ? 'is-active' : '' }}" href="{{ $ref(['level' => 'inscription']) }}">Inscriptions BEPC (PS / PE)</a>
                </div>

                {{-- ---------------- DREN ---------------- --}}
                @if($level === 'dren')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <h2>DREN{{ $selectedProvince ? ' de '.$selectedProvince->nom : '' }}</h2>
                            <form method="GET" class="rf-search">
                                {{ $hiddenSelection() }}
                                <input type="hidden" name="level" value="dren">
                                <input type="search" name="q_dren" value="{{ $search['dren'] }}" placeholder="Rechercher une DREN…" class="ui-input sm">
                                <button class="ui-btn sm" type="submit">Chercher</button>
                            </form>
                        </div>
                        <details class="rf-add">
                            <summary class="ui-card-h" style="border-top:1px solid var(--ui-line)"><span class="ui-btn accent sm">+ Ajouter une DREN</span></summary>
                            <div class="rf-add-body">
                                <form method="POST" action="{{ route('admin.references.drens.store') }}">
                                    @csrf
                                    <label class="ui-field"><span>Nom</span><input class="ui-input" name="nom" required></label>
                                    <label class="ui-field"><span>Province</span>
                                        <select class="ui-select" name="province_id" required>
                                            <option value="">Choisir…</option>
                                            @foreach($provinces as $province)
                                                <option value="{{ $province->id }}" {{ $selectedProvinceId === (int) $province->id ? 'selected' : '' }}>{{ $province->nom }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button class="ui-btn accent" type="submit">Ajouter</button>
                                </form>
                            </div>
                        </details>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>DREN</th><th>Province</th><th class="num">CISCO</th><th class="num">Centres de correction</th><th class="num">Centres d'écrit</th><th>Actions</th></tr></thead>
                                <tbody>
                                @forelse($drensPage as $dren)
                                    @php $counts = $drenCounts[$dren->id] ?? ['ciscos' => 0, 'centres_correction' => 0, 'centres_ecrit' => 0]; @endphp
                                    <tr class="{{ $selectedDrenId === (int) $dren->id ? 'is-selected' : '' }}">
                                        <td class="strong">{{ $dren->nom }}</td>
                                        <td>{{ $dren->provinceRef->nom ?? $dren->province ?? '—' }}</td>
                                        <td class="num">{{ $counts['ciscos'] }}</td>
                                        <td class="num">{{ $counts['centres_correction'] }}</td>
                                        <td class="num">{{ $counts['centres_ecrit'] }}</td>
                                        <td>
                                            <div class="rf-inline">
                                                <a class="ui-btn accent sm" href="{{ $ref(['filter_dren_id' => $dren->id, 'filter_province_id' => $dren->province_id ?: $selectedProvinceId, 'filter_cisco_id' => null, 'filter_centre_correction_id' => null, 'level' => 'cisco']) }}">Ouvrir ▸</a>
                                                <button type="button" class="ui-btn ghost sm" data-edit="dren-{{ $dren->id }}">Modifier</button>
                                                <form method="POST" action="{{ route('admin.references.drens.destroy', $dren) }}" data-confirm="Supprimer la DREN {{ $dren->nom }} et tout son contenu (CISCO, centres) ?" onsubmit="return confirm(this.dataset.confirm);">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="rf-edit" id="edit-dren-{{ $dren->id }}" hidden>
                                        <td colspan="6">
                                            <form method="POST" action="{{ route('admin.references.drens.update', $dren) }}">
                                                @csrf
                                                @method('PUT')
                                                <label class="ui-field"><span>Nom</span><input class="ui-input" name="nom" value="{{ $dren->nom }}" required></label>
                                                <label class="ui-field"><span>Province</span>
                                                    <select class="ui-select" name="province_id">
                                                        <option value="">— aucune —</option>
                                                        @foreach($provinces as $province)
                                                            <option value="{{ $province->id }}" {{ (int) $dren->province_id === (int) $province->id ? 'selected' : '' }}>{{ $province->nom }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <button class="ui-btn accent" type="submit">Enregistrer</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="ui-empty">Aucune DREN{{ $search['dren'] !== '' ? ' ne correspond à la recherche' : '' }}.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($drensPage->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $drensPage->links() }}</div>@endif
                    </div>
                @endif

                {{-- ---------------- CISCO ---------------- --}}
                @if($level === 'cisco')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <h2>CISCO{{ $selectedDren ? ' de '.$selectedDren->nom : ($selectedProvince ? ' de '.$selectedProvince->nom : '') }}</h2>
                            <form method="GET" class="rf-search">
                                {{ $hiddenSelection() }}
                                <input type="hidden" name="level" value="cisco">
                                <input type="search" name="q_cisco" value="{{ $search['cisco'] }}" placeholder="Rechercher une CISCO…" class="ui-input sm">
                                <button class="ui-btn sm" type="submit">Chercher</button>
                            </form>
                        </div>
                        <details class="rf-add">
                            <summary class="ui-card-h" style="border-top:1px solid var(--ui-line)"><span class="ui-btn accent sm">+ Ajouter une CISCO</span></summary>
                            <div class="rf-add-body">
                                <form method="POST" action="{{ route('admin.references.ciscos.store') }}">
                                    @csrf
                                    <label class="ui-field"><span>DREN</span>
                                        <select class="ui-select" name="dren_id" required>
                                            <option value="">Choisir…</option>
                                            @foreach($drens as $dren)
                                                @continue($selectedProvinceId > 0 && (int) $dren->province_id !== $selectedProvinceId)
                                                <option value="{{ $dren->id }}" {{ $selectedDrenId === (int) $dren->id ? 'selected' : '' }}>{{ $dren->nom }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="ui-field"><span>Nom de la CISCO</span><input class="ui-input" name="nom" required></label>
                                    <button class="ui-btn accent" type="submit">Ajouter</button>
                                </form>
                            </div>
                        </details>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>CISCO</th><th>DREN</th><th class="num">Centres de correction</th><th class="num">Centres d'écrit</th><th>Actions</th></tr></thead>
                                <tbody>
                                @forelse($ciscosPage as $cisco)
                                    @php $counts = $ciscoCounts[$cisco->id] ?? ['centres_correction' => 0, 'centres_ecrit' => 0]; @endphp
                                    <tr class="{{ $selectedCiscoId === (int) $cisco->id ? 'is-selected' : '' }}">
                                        <td class="strong">{{ $cisco->nom }}</td>
                                        <td>{{ $cisco->dren->nom ?? '— sans DREN —' }}</td>
                                        <td class="num">{{ $counts['centres_correction'] }}</td>
                                        <td class="num">{{ $counts['centres_ecrit'] }}</td>
                                        <td>
                                            <div class="rf-inline">
                                                <a class="ui-btn accent sm" href="{{ $ref(['filter_cisco_id' => $cisco->id, 'filter_dren_id' => $cisco->dren_id ?: $selectedDrenId, 'filter_centre_correction_id' => null, 'level' => 'cc']) }}">Ouvrir ▸</a>
                                                <button type="button" class="ui-btn ghost sm" data-edit="cisco-{{ $cisco->id }}">Modifier</button>
                                                <form method="POST" action="{{ route('admin.references.ciscos.destroy', $cisco) }}" data-confirm="Supprimer la CISCO {{ $cisco->nom }} et tous ses centres ?" onsubmit="return confirm(this.dataset.confirm);">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="rf-edit" id="edit-cisco-{{ $cisco->id }}" hidden>
                                        <td colspan="5">
                                            <form method="POST" action="{{ route('admin.references.ciscos.update', $cisco) }}">
                                                @csrf
                                                @method('PUT')
                                                <label class="ui-field"><span>Nom</span><input class="ui-input" name="nom" value="{{ $cisco->nom }}" required></label>
                                                <label class="ui-field"><span>DREN</span>
                                                    <select class="ui-select" name="dren_id">
                                                        <option value="">— sans DREN (historique) —</option>
                                                        @foreach($drens as $dren)
                                                            <option value="{{ $dren->id }}" {{ (int) $cisco->dren_id === (int) $dren->id ? 'selected' : '' }}>{{ $dren->nom }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label class="ui-field"><span>Province (si sans DREN)</span>
                                                    <select class="ui-select" name="province_id">
                                                        <option value="">—</option>
                                                        @foreach($provinces as $province)
                                                            <option value="{{ $province->id }}" {{ (int) $cisco->province_id === (int) $province->id ? 'selected' : '' }}>{{ $province->nom }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <button class="ui-btn accent" type="submit">Enregistrer</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="ui-empty">Aucune CISCO{{ $search['cisco'] !== '' ? ' ne correspond à la recherche' : '' }}.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($ciscosPage->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $ciscosPage->links() }}</div>@endif
                    </div>
                @endif

                {{-- ---------------- CENTRES DE CORRECTION ---------------- --}}
                @if($level === 'cc')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <h2>Centres de correction{{ $selectedCisco ? ' · '.$selectedCisco->nom : ($selectedDren ? ' · '.$selectedDren->nom : '') }}</h2>
                            <form method="GET" class="rf-search">
                                {{ $hiddenSelection() }}
                                <input type="hidden" name="level" value="cc">
                                <input type="search" name="q_cc" value="{{ $search['cc'] }}" placeholder="Rechercher un centre…" class="ui-input sm">
                                <button class="ui-btn sm" type="submit">Chercher</button>
                            </form>
                        </div>
                        <details class="rf-add">
                            <summary class="ui-card-h" style="border-top:1px solid var(--ui-line)"><span class="ui-btn accent sm">+ Ajouter un centre de correction ({{ $centreTypeForForms }})</span></summary>
                            <div class="rf-add-body">
                                <form method="POST" action="{{ route('admin.references.centres-correction.store') }}" data-cascade data-type="{{ $centreTypeForForms }}" data-dren="{{ $selectedDrenId }}" data-cisco="{{ $selectedCiscoId }}">
                                    @csrf
                                    <input type="hidden" name="type_examen" value="{{ $centreTypeForForms }}">
                                    <label class="ui-field"><span>DREN</span>
                                        <select class="ui-select" data-cs="dren">
                                            <option value="">Toutes</option>
                                            @foreach($drens as $dren)<option value="{{ $dren->id }}">{{ $dren->nom }}</option>@endforeach
                                        </select>
                                    </label>
                                    <label class="ui-field"><span>CISCO</span>
                                        <select class="ui-select" name="cisco_id" data-cs="cisco" required><option value="">Choisir…</option></select>
                                    </label>
                                    <label class="ui-field"><span>Nom du centre</span><input class="ui-input" name="nom" required></label>
                                    <label class="ui-check"><input type="checkbox" name="is_eps_gym" value="1"> Centre EPS/GYM</label>
                                    <label class="ui-field" style="max-width:190px"><span>Candidats EPS</span><input class="ui-input" type="number" min="0" step="1" name="eps_capacity"></label>
                                    <button class="ui-btn accent" type="submit">Ajouter</button>
                                </form>
                            </div>
                        </details>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Centre de correction</th><th>DREN / CISCO</th><th>Examen</th><th>EPS/GYM</th><th class="num">Centres d'écrit</th><th>Actions</th></tr></thead>
                                <tbody>
                                @forelse($centresCorrectionPage as $cc)
                                    <tr class="{{ $selectedCentreCorrectionId === (int) $cc->id ? 'is-selected' : '' }}">
                                        <td class="strong">{{ $cc->nom }}</td>
                                        <td>{{ $cc->cisco->dren->nom ?? '-' }}<span class="sub">{{ $cc->cisco->nom ?? '-' }}</span></td>
                                        <td><span class="ui-badge {{ $cc->type_examen === 'CEPE' ? 'violet' : 'blue' }}">{{ $cc->type_examen }}</span></td>
                                        <td>{{ $cc->is_eps_gym ? 'Oui'.($cc->eps_capacity !== null ? ' · '.$cc->eps_capacity : '') : '—' }}</td>
                                        <td class="num">{{ $centreCorrectionCounts[$cc->id] ?? 0 }}</td>
                                        <td>
                                            <div class="rf-inline">
                                                <a class="ui-btn accent sm" href="{{ $ref(['filter_centre_correction_id' => $cc->id, 'filter_cisco_id' => $cc->cisco_id, 'level' => 'ce']) }}">Ouvrir ▸</a>
                                                <button type="button" class="ui-btn ghost sm" data-edit="cc-{{ $cc->id }}">Modifier</button>
                                                <form method="POST" action="{{ route('admin.references.centres-correction.destroy', $cc) }}" data-confirm="Supprimer le centre de correction {{ $cc->nom }} et ses centres d'écrit ?" onsubmit="return confirm(this.dataset.confirm);">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="rf-edit" id="edit-cc-{{ $cc->id }}" hidden>
                                        <td colspan="6">
                                            <form method="POST" action="{{ route('admin.references.centres-correction.update', $cc) }}">
                                                @csrf
                                                @method('PUT')
                                                <label class="ui-field"><span>Nom</span><input class="ui-input" name="nom" value="{{ $cc->nom }}" required></label>
                                                <label class="ui-field"><span>CISCO</span>
                                                    {{-- La liste complète n'est chargée qu'à l'ouverture (voir script) --}}
                                                    <select class="ui-select" name="cisco_id" data-lazy="ciscos" required>
                                                        <option value="{{ $cc->cisco_id }}" selected>{{ ($cc->cisco->dren->nom ?? '-').' / '.($cc->cisco->nom ?? '-') }}</option>
                                                    </select>
                                                </label>
                                                <label class="ui-field" style="max-width:130px"><span>Examen</span>
                                                    <select class="ui-select" name="type_examen" required>
                                                        <option value="BEPC" {{ $cc->type_examen === 'BEPC' ? 'selected' : '' }}>BEPC</option>
                                                        <option value="CEPE" {{ $cc->type_examen === 'CEPE' ? 'selected' : '' }}>CEPE</option>
                                                    </select>
                                                </label>
                                                <label class="ui-check"><input type="checkbox" name="is_eps_gym" value="1" {{ $cc->is_eps_gym ? 'checked' : '' }}> EPS/GYM</label>
                                                <label class="ui-field" style="max-width:170px"><span>Candidats EPS</span><input class="ui-input" type="number" min="0" step="1" name="eps_capacity" value="{{ $cc->eps_capacity ?? '' }}"></label>
                                                <button class="ui-btn accent" type="submit">Enregistrer</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="ui-empty">Aucun centre de correction{{ $search['cc'] !== '' ? ' ne correspond à la recherche' : ' ici' }}.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($centresCorrectionPage->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $centresCorrectionPage->links() }}</div>@endif
                    </div>
                @endif

                {{-- ---------------- CENTRES D'ÉCRIT ---------------- --}}
                @if($level === 'ce')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <h2>Centres d'écrit{{ $selectedCentreCorrection ? ' · '.$selectedCentreCorrection->nom : ($selectedCisco ? ' · '.$selectedCisco->nom : '') }}</h2>
                            <form method="GET" class="rf-search">
                                {{ $hiddenSelection() }}
                                <input type="hidden" name="level" value="ce">
                                <input type="search" name="q_ce" value="{{ $search['ce'] }}" placeholder="Rechercher un centre…" class="ui-input sm">
                                <button class="ui-btn sm" type="submit">Chercher</button>
                            </form>
                        </div>
                        <details class="rf-add">
                            <summary class="ui-card-h" style="border-top:1px solid var(--ui-line)"><span class="ui-btn accent sm">+ Ajouter un centre d'écrit ({{ $centreTypeForForms }})</span></summary>
                            <div class="rf-add-body">
                                <form method="POST" action="{{ route('admin.references.centres-ecrit.store') }}" data-cascade data-type="{{ $centreTypeForForms }}" data-dren="{{ $selectedDrenId }}" data-cisco="{{ $selectedCiscoId }}" data-cc="{{ $selectedCentreCorrectionId }}">
                                    @csrf
                                    <input type="hidden" name="type_examen" value="{{ $centreTypeForForms }}">
                                    <label class="ui-field"><span>DREN</span>
                                        <select class="ui-select" data-cs="dren">
                                            <option value="">Toutes</option>
                                            @foreach($drens as $dren)<option value="{{ $dren->id }}">{{ $dren->nom }}</option>@endforeach
                                        </select>
                                    </label>
                                    <label class="ui-field"><span>CISCO</span>
                                        <select class="ui-select" data-cs="cisco"><option value="">Toutes</option></select>
                                    </label>
                                    <label class="ui-field"><span>Centre de correction</span>
                                        <select class="ui-select" name="centre_correction_id" data-cs="cc" required><option value="">Choisir…</option></select>
                                    </label>
                                    <label class="ui-field"><span>Nom du centre d'écrit</span><input class="ui-input" name="nom" required></label>
                                    <label class="ui-check"><input type="checkbox" name="same_site_as_correction" value="1"> Même lieu que le centre de correction</label>
                                    <button class="ui-btn accent" type="submit">Ajouter</button>
                                </form>
                            </div>
                        </details>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Centre d'écrit</th><th>Centre de correction</th><th>DREN / CISCO</th><th>Examen</th><th>Même site</th><th>Actions</th></tr></thead>
                                <tbody>
                                @forelse($centresEcritPage as $ce)
                                    @php $ceCisco = $ce->centreCorrection?->cisco; @endphp
                                    <tr>
                                        <td class="strong">{{ $ce->nom }}</td>
                                        <td>{{ $ce->centreCorrection->nom ?? '-' }}</td>
                                        <td>{{ $ceCisco?->dren?->nom ?? '-' }}<span class="sub">{{ $ceCisco?->nom ?? '-' }}</span></td>
                                        <td><span class="ui-badge {{ $ce->type_examen === 'CEPE' ? 'violet' : 'blue' }}">{{ $ce->type_examen }}</span></td>
                                        <td>{{ $ce->same_site_as_correction ? 'Oui' : '—' }}</td>
                                        <td>
                                            <div class="rf-inline">
                                                <button type="button" class="ui-btn ghost sm" data-edit="ce-{{ $ce->id }}">Modifier</button>
                                                <form method="POST" action="{{ route('admin.references.centres-ecrit.destroy', $ce) }}" data-confirm="Supprimer le centre d'écrit {{ $ce->nom }} ?" onsubmit="return confirm(this.dataset.confirm);">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="rf-edit" id="edit-ce-{{ $ce->id }}" hidden>
                                        <td colspan="6">
                                            <form method="POST" action="{{ route('admin.references.centres-ecrit.update', $ce) }}">
                                                @csrf
                                                @method('PUT')
                                                <label class="ui-field"><span>Nom</span><input class="ui-input" name="nom" value="{{ $ce->nom }}" required></label>
                                                <label class="ui-field"><span>Centre de correction</span>
                                                    <select class="ui-select" name="centre_correction_id" data-lazy="cc" required>
                                                        <option value="{{ $ce->centre_correction_id }}" selected>{{ ($ceCisco?->dren?->nom ?? '-').' / '.($ceCisco?->nom ?? '-').' / '.($ce->centreCorrection->nom ?? '-') }}</option>
                                                    </select>
                                                </label>
                                                <label class="ui-field" style="max-width:130px"><span>Examen</span>
                                                    <select class="ui-select" name="type_examen" required>
                                                        <option value="BEPC" {{ $ce->type_examen === 'BEPC' ? 'selected' : '' }}>BEPC</option>
                                                        <option value="CEPE" {{ $ce->type_examen === 'CEPE' ? 'selected' : '' }}>CEPE</option>
                                                    </select>
                                                </label>
                                                <label class="ui-check"><input type="checkbox" name="same_site_as_correction" value="1" {{ $ce->same_site_as_correction ? 'checked' : '' }}> Même site</label>
                                                <button class="ui-btn accent" type="submit">Enregistrer</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="ui-empty">Aucun centre d'écrit{{ $search['ce'] !== '' ? ' ne correspond à la recherche' : ' ici' }}.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($centresEcritPage->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $centresEcritPage->links() }}</div>@endif
                    </div>
                @endif

                {{-- ---------------- INSCRIPTIONS BEPC : PROGRAMMES PS / PE ---------------- --}}
                @if($level === 'inscription')
                    @php $langueChoices = ['Allemand', 'Espagnol', 'Anglais']; @endphp
                    <form method="POST" action="{{ route('admin.references.inscription.update') }}" class="ui-page" id="inscriptionForm">
                        @csrf
                        @method('PUT')
                        <div class="ui-card">
                            <div class="ui-card-h">
                                <div>
                                    <h2>Saisie BEPC par programme</h2>
                                    <small>Définit les champs affichés dans la saisie, pour chaque salle. Le total de la salle est la somme de ces champs.</small>
                                </div>
                            </div>
                            <div class="ui-card-b pad" style="display:flex; flex-direction:column; gap:12px">
                                <label class="ui-check"><input type="checkbox" name="enabled" value="1" {{ $inscriptionConfig['enabled'] ? 'checked' : '' }}>
                                    <span><b>Activer la saisie détaillée par programme</b> (sinon, un seul total par salle comme avant)</span></label>
                                <label class="ui-check"><input type="checkbox" name="pe_anglais_obligatoire" value="1" {{ $inscriptionConfig['pe_anglais_obligatoire'] ? 'checked' : '' }}>
                                    <span><b>Anglais obligatoire pour le programme PE</b> : un seul champ PE (au lieu de « avec » et « sans » anglais)</span></label>
                                <div class="ui-filter" style="padding:0">
                                    @foreach($inscriptionConfig['programmes'] as $code => $label)
                                        <label class="ui-field" style="min-width:220px"><span>Libellé du programme {{ $code }}</span>
                                            <input class="ui-input" name="programmes[{{ $code }}]" value="{{ $label }}" maxlength="80"></label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="ui-card">
                            <div class="ui-card-h">
                                <div>
                                    <h2>Champs de saisie par salle</h2>
                                    <small>Programme PS : option A (avec une langue) ou option B (sans langue). Programme PE : pas d'option, anglais avec ou sans. L'ordre ci-dessous est celui du formulaire.</small>
                                </div>
                                <button type="button" class="ui-btn accent sm" id="addCategory">+ Ajouter un champ</button>
                            </div>
                            <datalist id="langueList">@foreach($langueChoices as $l)<option value="{{ $l }}">@endforeach</datalist>
                            <div class="ui-table-wrap">
                                <table class="ui-table" id="categoryTable">
                                    <thead><tr><th style="width:84px">Ordre</th><th>Programme</th><th>Option</th><th>Langue</th><th>Intitulé affiché</th><th>Actif</th><th>Saisies</th><th>Supprimer</th></tr></thead>
                                    <tbody>
                                    @foreach($inscriptionConfig['categories'] as $i => $cat)
                                        @php $used = $inscriptionUsage[$cat['code']] ?? 0; @endphp
                                        <tr data-cat-row>
                                            <td>
                                                <input type="hidden" name="categories[{{ $i }}][code]" value="{{ $cat['code'] }}">
                                                <button type="button" class="ui-btn ghost sm" data-move="-1" title="Monter">↑</button>
                                                <button type="button" class="ui-btn ghost sm" data-move="1" title="Descendre">↓</button>
                                            </td>
                                            <td><input class="ui-input sm" style="width:80px" name="categories[{{ $i }}][programme]" value="{{ $cat['programme'] }}" maxlength="12"></td>
                                            <td><input class="ui-input sm" style="width:70px" name="categories[{{ $i }}][option]" value="{{ $cat['option'] }}" maxlength="12" placeholder="A / B"></td>
                                            <td><input class="ui-input sm" style="width:130px" list="langueList" name="categories[{{ $i }}][langue]" value="{{ $cat['langue'] }}" maxlength="40" placeholder="(aucune)"></td>
                                            <td><input class="ui-input sm" style="min-width:200px" name="categories[{{ $i }}][label]" value="{{ $cat['label'] }}" maxlength="80" required></td>
                                            <td><input type="checkbox" name="categories[{{ $i }}][active]" value="1" {{ $cat['active'] ? 'checked' : '' }}></td>
                                            <td class="num">{{ $used > 0 ? number_format($used, 0, ',', ' ').' salle(s)' : '—' }}</td>
                                            <td>
                                                @if($used > 0)
                                                    <span class="ui-muted ui-sm" title="Des données existent : la catégorie sera seulement désactivée">désactiver</span>
                                                @else
                                                    <input type="checkbox" name="categories[{{ $i }}][remove]" value="1">
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="ui-card-b pad ui-row">
                                <button type="submit" class="ui-btn accent">Enregistrer la configuration</button>
                                <span class="ui-muted ui-sm">Une catégorie qui contient déjà des saisies ne peut pas être supprimée, seulement désactivée.</span>
                            </div>
                        </div>
                    </form>

                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Aperçu du formulaire de saisie</h2><small>Ce que verront les agents, pour chaque salle</small></div>
                        <div class="ui-card-b pad">
                            @if(! $inscriptionConfig['enabled'])
                                <div class="ui-note info">Saisie détaillée désactivée : un seul champ « Total candidats » par salle.</div>
                            @else
                                <div class="ui-grid c2">
                                    @foreach($inscriptionPreview as $group)
                                        <div class="ui-card" style="box-shadow:none">
                                            <div class="ui-card-h"><h2>{{ $group['title'] }}</h2></div>
                                            <div class="ui-card-b pad">
                                                @foreach($group['items'] as $item)
                                                    <div class="ui-kv"><span>@if($item['option'] !== '')<span class="ui-badge violet">Option {{ $item['option'] }}</span> @endif{{ $item['label'] }}</span><b>0</b></div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- ---------------- AXES ET POINTS DE LARGAGE ---------------- --}}
                @if($level === 'dispatch')
                    <div class="ui-split">
                        @foreach([
                            ['title' => 'Axes de dispatching', 'items' => $dispatchingAxes, 'store' => 'admin.references.dispatching-axes.store', 'update' => 'admin.references.dispatching-axes.update', 'destroy' => 'admin.references.dispatching-axes.destroy', 'placeholder' => 'Nom de l\'axe', 'noun' => 'l\'axe'],
                            ['title' => 'Points de largage (BEPC)', 'items' => $dispatchingDropPoints, 'store' => 'admin.references.dispatching-drop-points.store', 'update' => 'admin.references.dispatching-drop-points.update', 'destroy' => 'admin.references.dispatching-drop-points.destroy', 'placeholder' => 'Nom du point de largage', 'noun' => 'le point'],
                        ] as $list)
                            <div class="ui-card">
                                <div class="ui-card-h">
                                    <h2>{{ $list['title'] }}</h2>
                                    <span class="ui-badge">{{ count($list['items']) }}</span>
                                </div>
                                <div class="rf-add-body" style="border-top:0; border-bottom:1px solid var(--ui-line)">
                                    <form method="POST" action="{{ route($list['store']) }}">
                                        @csrf
                                        <label class="ui-field"><span>Ajouter</span><input class="ui-input" name="nom" placeholder="{{ $list['placeholder'] }}" required></label>
                                        <button class="ui-btn accent" type="submit">Ajouter</button>
                                    </form>
                                </div>
                                <div class="rf-scroll">
                                    <table class="ui-table">
                                        <tbody>
                                        @forelse($list['items'] as $index => $item)
                                            <tr>
                                                <td>
                                                    <form method="POST" action="{{ route($list['update'], $index) }}" class="rf-inline">
                                                        @csrf
                                                        @method('PUT')
                                                        <input class="ui-input sm" name="nom" value="{{ $item }}" required>
                                                        <button class="ui-btn ghost sm" type="submit">Modifier</button>
                                                    </form>
                                                </td>
                                                <td style="width:1%">
                                                    <form method="POST" action="{{ route($list['destroy'], $index) }}" data-confirm="Supprimer {{ $list['noun'] }} « {{ $item }} » ?" onsubmit="return confirm(this.dataset.confirm);">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td class="ui-empty">Aucun élément configuré.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </main>
    </div>
</div>
<script>
    window.REF = {
        ciscos: @json($ciscoOptions),
        ccs: @json($centreCorrectionOptions)
    };

    (function () {
        // ---- Inscriptions BEPC : ajouter une ligne, monter / descendre ----
        const catBody = document.querySelector('#categoryTable tbody');
        if (catBody) {
            let nextIndex = Date.now();
            document.getElementById('addCategory').addEventListener('click', function () {
                const i = nextIndex++;
                const tr = document.createElement('tr');
                tr.setAttribute('data-cat-row', '');
                tr.innerHTML = '<td><input type="hidden" name="categories[' + i + '][code]" value="">'
                    + '<button type="button" class="ui-btn ghost sm" data-move="-1">↑</button> <button type="button" class="ui-btn ghost sm" data-move="1">↓</button></td>'
                    + '<td><input class="ui-input sm" style="width:80px" name="categories[' + i + '][programme]" maxlength="12" placeholder="PS / PE"></td>'
                    + '<td><input class="ui-input sm" style="width:70px" name="categories[' + i + '][option]" maxlength="12" placeholder="A / B"></td>'
                    + '<td><input class="ui-input sm" style="width:130px" list="langueList" name="categories[' + i + '][langue]" maxlength="40" placeholder="(aucune)"></td>'
                    + '<td><input class="ui-input sm" style="min-width:200px" name="categories[' + i + '][label]" maxlength="80" required></td>'
                    + '<td><input type="checkbox" name="categories[' + i + '][active]" value="1" checked></td>'
                    + '<td class="num">—</td>'
                    + '<td><input type="checkbox" name="categories[' + i + '][remove]" value="1"></td>';
                catBody.appendChild(tr);
            });
            catBody.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-move]');
                if (!btn) { return; }
                const row = btn.closest('tr');
                const dir = parseInt(btn.getAttribute('data-move'), 10);
                if (dir < 0 && row.previousElementSibling) { catBody.insertBefore(row, row.previousElementSibling); }
                if (dir > 0 && row.nextElementSibling) { catBody.insertBefore(row.nextElementSibling, row); }
            });
        }
        function fill(select, items, placeholder, selected) {
            const keep = selected !== undefined ? String(selected) : String(select.value || '');
            select.innerHTML = '';
            const first = document.createElement('option');
            first.value = '';
            first.textContent = placeholder;
            select.appendChild(first);
            items.forEach(function (item) {
                const o = document.createElement('option');
                o.value = String(item.id);
                o.textContent = item.label;
                o.selected = keep === String(item.id);
                select.appendChild(o);
            });
        }

        // ---- Boutons « Modifier » : affichent la ligne d'édition (liste complète chargée à l'ouverture) ----
        document.querySelectorAll('[data-edit]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const row = document.getElementById('edit-' + btn.getAttribute('data-edit'));
                if (!row) { return; }
                row.hidden = !row.hidden;
                if (!row.hidden) {
                    row.querySelectorAll('select[data-lazy]').forEach(function (sel) {
                        if (sel.dataset.filled) { return; }
                        const source = sel.getAttribute('data-lazy') === 'ciscos' ? window.REF.ciscos : window.REF.ccs;
                        const current = sel.value;
                        sel.innerHTML = '';
                        source.forEach(function (item) {
                            const o = document.createElement('option');
                            o.value = String(item.id);
                            o.textContent = item.label;
                            o.selected = String(item.id) === current;
                            sel.appendChild(o);
                        });
                        sel.dataset.filled = '1';
                    });
                }
            });
        });

        // ---- Listes en cascade des formulaires d'ajout : DREN > CISCO > centre de correction ----
        document.querySelectorAll('form[data-cascade]').forEach(function (form) {
            const dren = form.querySelector('[data-cs="dren"]');
            const cisco = form.querySelector('[data-cs="cisco"]');
            const cc = form.querySelector('[data-cs="cc"]');
            const type = form.getAttribute('data-type');

            function ciscoItems() {
                return dren && dren.value
                    ? window.REF.ciscos.filter(function (c) { return String(c.dren_id) === String(dren.value); })
                    : window.REF.ciscos;
            }
            function refreshCiscos(selected) {
                if (cisco) { fill(cisco, ciscoItems().map(function (c) { return { id: c.id, label: dren && dren.value ? c.nom : c.label }; }), cc ? 'Toutes' : 'Choisir…', selected); }
            }
            function refreshCcs(selected) {
                if (!cc) { return; }
                let items = window.REF.ccs.filter(function (c) { return c.type_examen === type; });
                if (cisco && cisco.value) {
                    items = items.filter(function (c) { return String(c.cisco_id) === String(cisco.value); });
                } else if (dren && dren.value) {
                    const ids = ciscoItems().map(function (c) { return String(c.id); });
                    items = items.filter(function (c) { return ids.indexOf(String(c.cisco_id)) !== -1; });
                }
                fill(cc, items.map(function (c) { return { id: c.id, label: cisco && cisco.value ? c.nom : c.label }; }), 'Choisir…', selected);
            }

            if (dren) { dren.addEventListener('change', function () { refreshCiscos(''); refreshCcs(''); }); }
            if (cisco) { cisco.addEventListener('change', function () { refreshCcs(''); }); }

            // Valeurs de départ = sélection de navigation en cours.
            if (dren && form.getAttribute('data-dren') !== '0') { dren.value = form.getAttribute('data-dren'); }
            refreshCiscos(form.getAttribute('data-cisco') !== '0' ? form.getAttribute('data-cisco') : '');
            refreshCcs(form.getAttribute('data-cc') && form.getAttribute('data-cc') !== '0' ? form.getAttribute('data-cc') : '');
        });
    })();
</script>
</body>
</html>

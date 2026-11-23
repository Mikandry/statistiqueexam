<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Anomalies et corrections</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        nav[role="navigation"] svg { width: 16px; height: 16px; }
        nav[role="navigation"] a, nav[role="navigation"] span { font-size: 12px; }
        .an-sticky { position: sticky; top: 8px; z-index: 30; }
        .an-tabs .ui-tab { display: inline-flex; gap: 8px; align-items: center; }
        .an-decide { display: flex; flex-direction: column; gap: 6px; min-width: 250px; }
        .an-decide textarea, .an-decide input[type=text] { width: 100%; border: 1px solid var(--ui-line-2); border-radius: 8px; padding: 6px 8px; font-size: .8rem; }
        .an-change > summary { cursor: pointer; list-style: none; font-size: .78rem; font-weight: 700; color: var(--ui-blue); }
        .an-change > summary::-webkit-details-marker { display: none; }
        .an-change[open] { min-width: 330px; }
        .an-change form { margin-top: 6px; }
        .an-meta { margin: 0; padding: 0; list-style: none; font-size: .8rem; color: var(--ui-ink-2); }
        .an-meta li { padding: 1px 0; }
        .an-meta b { color: var(--ui-muted); font-weight: 650; }
        .an-arrow { font-weight: 750; font-variant-numeric: tabular-nums; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $typeColors = ['effectif' => 'blue', 'point_largage' => 'violet', 'axe' => 'violet', 'suppression' => 'red', 'autre' => ''];
    $actionLabels = [
        'admin_modification_effectif' => ['Effectif corrigé', 'blue'],
        'admin_modification_globale_effectifs' => ['Effectifs corrigés (plusieurs salles)', 'blue'],
        'admin_changement_dispatching_centre' => ['Axe / point de largage changé', 'violet'],
        'admin_suppression_stats_centre' => ['Données du centre effacées', 'red'],
        'admin_renommage_doublon_centre_correction' => ['Centre de correction renommé', 'amber'],
        'admin_renommage_doublon_centre_ecrit' => ['Centre d\'écrit renommé', 'amber'],
        'correction_demandee' => ['Demande de correction', 'amber'],
        'correction_acceptee' => ['Demande acceptée', 'green'],
        'correction_refusee' => ['Demande refusée', ''],
    ];
    $metaLabels = [
        'centre' => 'Centre', 'annee' => 'Année', 'ancien' => 'Avant', 'nouveau' => 'Après', 'salle_id' => 'Salle n°ID', 'numero_salle' => 'Salle',
        'langue' => 'Langue', 'ancien_axe' => 'Ancien axe', 'nouvel_axe' => 'Nouvel axe', 'ancien_point' => 'Ancien point', 'nouveau_point' => 'Nouveau point',
        'lignes' => 'Lignes', 'candidats' => 'Candidats perdus', 'source' => 'Origine', 'lignes_modifiees' => 'Salles modifiées', 'type' => 'Type',
        'ancien_nom' => 'Ancien nom', 'nouveau_nom' => 'Nouveau nom', 'demande_id' => 'Demande n°', 'type_examen' => 'Examen',
    ];
    $hiddenMeta = ['centre_ecrit_id', 'centre_correction_id', 'demandeur_id', 'changements', 'salle_id'];
    $url = fn (array $over = []) => route('admin.anomalies.index', array_filter(array_merge(['tab' => $tab], $over), fn ($v) => $v !== null && $v !== ''));
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Anomalies et corrections</h1>
                        <p class="ui-sub">Un seul endroit pour les erreurs de saisie : demandes des utilisateurs, anomalies détectées automatiquement, noms de centres en double et historique de ce qui a été corrigé ou effacé.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn ghost" href="{{ route('admin.statistics.index') }}">Statistiques</a>
                        <a class="ui-btn ghost" href="{{ route('admin.references.index') }}">Référentiels</a>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                <div class="ui-tabs an-tabs an-sticky">
                    <a class="ui-tab {{ $tab === 'demandes' ? 'is-active' : '' }}" href="{{ route('admin.anomalies.index', ['tab' => 'demandes']) }}">
                        Demandes de correction
                        @if($counts['demandes'] > 0)<span class="ui-badge amber">{{ $counts['demandes'] }}</span>@endif
                    </a>
                    <a class="ui-tab {{ $tab === 'anomalies' ? 'is-active' : '' }}" href="{{ route('admin.anomalies.index', ['tab' => 'anomalies']) }}">
                        Anomalies de saisie
                        <span class="ui-badge {{ $counts['anomalies'] > 0 ? 'red' : 'green' }}">{{ $counts['anomalies'] }}</span>
                    </a>
                    <a class="ui-tab {{ $tab === 'doublons' ? 'is-active' : '' }}" href="{{ route('admin.anomalies.index', ['tab' => 'doublons']) }}">
                        Noms en double
                        <span class="ui-badge {{ $counts['doublons'] > 0 ? 'amber' : 'green' }}">{{ $counts['doublons'] }}</span>
                    </a>
                    <a class="ui-tab {{ $tab === 'historique' ? 'is-active' : '' }}" href="{{ route('admin.anomalies.index', ['tab' => 'historique']) }}">Historique</a>
                </div>

                {{-- ====================== DEMANDES ====================== --}}
                @if($tab === 'demandes')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div>
                                <h2>Demandes envoyées par les utilisateurs</h2>
                                <small>« Accepter » applique la correction demandée ; vous pouvez aussi corriger directement dans Statistiques.</small>
                            </div>
                            <div class="ui-row">
                                @foreach(['pending' => 'En attente', 'approved' => 'Acceptées', 'rejected' => 'Refusées', 'all' => 'Toutes'] as $value => $label)
                                    <a class="ui-btn sm {{ $status === $value ? '' : 'ghost' }}" href="{{ $url(['status' => $value]) }}">{{ $label }}</a>
                                @endforeach
                            </div>
                        </div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Demandeur</th>
                                    <th>Centre</th>
                                    <th>Correction demandée</th>
                                    <th>Motif</th>
                                    <th>Décision</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($requests as $req)
                                    <tr>
                                        <td class="num">{{ $req->created_at?->format('d/m/Y H:i') }}</td>
                                        <td>{{ $req->user->name ?? '—' }}</td>
                                        <td>
                                            <span class="strong">{{ $req->centre_label ?: '—' }}</span>
                                            @if($req->annee)<span class="sub">Année {{ $req->annee }}</span>@endif
                                            @if($req->centre_ecrit_id)
                                                <a class="ui-sm" href="{{ route('admin.statistics.index', array_filter(['centre_ecrit_id' => $req->centre_ecrit_id, 'annee' => $req->annee])) }}">Corriger directement →</a>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="ui-badge {{ $typeColors[$req->type] ?? '' }}">{{ $req->typeLabel() }}</span>
                                            @if($req->type === 'effectif')
                                                <span class="sub">Salle n°ID {{ $req->repartition_salle_id }} : <span class="an-arrow">{{ $req->old_value }} → {{ $req->new_value }}</span></span>
                                            @elseif(in_array($req->type, ['point_largage', 'axe'], true))
                                                <span class="sub">{{ $req->old_value ?: '∅' }} <span class="an-arrow">→</span> <b>{{ $req->new_value }}</b></span>
                                            @endif
                                        </td>
                                        <td style="max-width:280px">{{ $req->reason }}</td>
                                        <td>
                                            @if($req->isPending())
                                                <form method="POST" action="{{ route('admin.anomalies.approve', $req) }}" class="an-decide">
                                                    @csrf
                                                    <input type="text" name="admin_note" maxlength="1000" placeholder="Note pour l'utilisateur (facultatif)">
                                                    <div class="ui-row">
                                                        <button type="submit" class="ui-btn accent sm"
                                                                @if($req->type === 'suppression') data-confirm="Effacer les données de ce centre ?" onclick="return confirm(this.dataset.confirm)" @endif>
                                                            {{ $req->isAutoApplicable() ? 'Accepter et appliquer' : 'Marquer traitée' }}
                                                        </button>
                                                        <button type="submit" class="ui-btn ghost sm" formaction="{{ route('admin.anomalies.reject', $req) }}">Refuser</button>
                                                    </div>
                                                </form>
                                            @else
                                                <span class="ui-badge {{ $req->status === 'approved' ? 'green' : 'red' }}">{{ $req->status === 'approved' ? 'Acceptée' : 'Refusée' }}</span>
                                                <span class="sub">{{ $req->resolver->name ?? '—' }} · {{ $req->resolved_at?->format('d/m/Y H:i') }}</span>
                                                @if($req->admin_note)<span class="sub">« {{ $req->admin_note }} »</span>@endif
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="ui-empty">Aucune demande {{ $status === 'pending' ? 'en attente' : 'pour ce filtre' }}.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($requests->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $requests->links() }}</div>@endif
                    </div>
                @endif

                {{-- ====================== ANOMALIES ====================== --}}
                @if($tab === 'anomalies')
                    <form method="GET" class="ui-card">
                        <input type="hidden" name="tab" value="anomalies">
                        <div class="ui-filter">
                            <label class="ui-field" style="min-width:260px"><span>Type d'anomalie</span>
                                <select name="type" class="ui-select" onchange="this.form.submit()">
                                    <option value="">Toutes ({{ $counts['anomalies'] }})</option>
                                    @foreach($anomalyTypes as $key => $meta)
                                        @if(($anomalyTypeCounts[$key] ?? 0) > 0)
                                            <option value="{{ $key }}" {{ $type === $key ? 'selected' : '' }}>{{ $meta['label'] }} ({{ $anomalyTypeCounts[$key] }})</option>
                                        @endif
                                    @endforeach
                                </select>
                            </label>
                            <label class="ui-field" style="min-width:220px; flex:1"><span>Centre, CISCO ou DREN</span>
                                <input type="search" name="q" value="{{ $q }}" class="ui-input" placeholder="Rechercher…">
                            </label>
                            <div class="ui-row">
                                <button type="submit" class="ui-btn">Filtrer</button>
                                @if($type !== '' || $q !== '')<a class="ui-btn ghost" href="{{ route('admin.anomalies.index', ['tab' => 'anomalies']) }}">Réinitialiser</a>@endif
                            </div>
                        </div>
                    </form>

                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div>
                                <h2>{{ number_format($anomalies->total(), 0, ',', ' ') }} anomalie(s)</h2>
                                <small>Détection automatique : point/axe manquant ou hors liste, saisie incohérente, effectifs douteux (salle &gt; {{ \App\Services\AnomalyDetectionService::EFFECTIF_SALLE_MAX }}).</small>
                            </div>
                        </div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead>
                                <tr>
                                    <th>Anomalie</th>
                                    <th>Centre</th>
                                    <th>Année</th>
                                    <th>Détail</th>
                                    <th>Saisi par</th>
                                    <th>Corriger</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($anomalies as $a)
                                    <tr>
                                        <td><span class="ui-badge {{ $a['severity'] }}">{{ $a['label'] }}</span></td>
                                        <td>
                                            <span class="strong">{{ $a['centre'] }}</span>
                                            <span class="sub">{{ $a['dren'] }} / {{ $a['cisco'] }}</span>
                                        </td>
                                        <td>{{ $a['annee'] }}</td>
                                        <td style="max-width:360px">{{ $a['detail'] }}</td>
                                        <td>{{ $a['saisi_par'] ?: '—' }}</td>
                                        <td>
                                            @if(in_array($a['type'], ['point_manquant', 'axe_manquant', 'incoherence', 'point_hors_liste', 'axe_hors_liste', 'point_cepe'], true))
                                                <details class="an-change">
                                                    <summary>Changer l'axe / le point</summary>
                                                    @include('admin.partials.dispatch-change-form', [
                                                        'centreId' => $a['centre_ecrit_id'],
                                                        'annee' => $a['annee'],
                                                        'axe' => $a['axe'],
                                                        'point' => $a['point'],
                                                        'axeChoices' => $axeOptions,
                                                        'pointChoices' => $pointOptions,
                                                        'extraPoints' => [$a['cisco']],
                                                    ])
                                                </details>
                                            @else
                                                <a class="ui-btn ghost sm" href="{{ route('admin.statistics.index', ['centre_ecrit_id' => $a['centre_ecrit_id'], 'annee' => $a['annee']]) }}">Ouvrir dans Statistiques</a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="ui-empty">Aucune anomalie détectée. 🎉</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($anomalies->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $anomalies->links() }}</div>@endif
                    </div>
                @endif

                {{-- ====================== DOUBLONS ====================== --}}
                @if($tab === 'doublons')
                    <div class="ui-note info">Deux centres du même type d'examen portant le même nom (casse et espaces ignorés) prêtent à confusion dans les exports. Renommez-en un pour les distinguer.</div>

                    @foreach([
                        ['title' => 'Centres de correction', 'groups' => $duplicateCorrection, 'route' => 'admin.references.centres-correction.duplicate-name.update', 'kind' => 'correction'],
                        ['title' => 'Centres d\'écrit', 'groups' => $duplicateEcrit, 'route' => 'admin.references.centres-ecrit.duplicate-name.update', 'kind' => 'ecrit'],
                    ] as $section)
                        <div class="ui-card">
                            <div class="ui-card-h">
                                <h2>{{ $section['title'] }}</h2>
                                <span class="ui-badge {{ $section['groups']->count() > 0 ? 'amber' : 'green' }}">{{ $section['groups']->count() }} groupe(s)</span>
                            </div>
                            @forelse($section['groups'] as $group)
                                <details class="ui-details" style="border-top:1px solid var(--ui-line); padding:10px 18px" {{ $loop->first ? 'open' : '' }}>
                                    <summary>{{ $group['nom'] }} <span class="ui-badge">{{ $group['type_examen'] ?: '—' }}</span> <span class="ui-badge amber">{{ $group['count'] }} fois</span></summary>
                                    <div class="ui-table-wrap" style="margin-top:8px">
                                        <table class="ui-table">
                                            <thead><tr><th>DREN</th><th>CISCO</th>@if($section['kind'] === 'ecrit')<th>Centre de correction</th>@endif<th>Nouveau nom</th></tr></thead>
                                            <tbody>
                                            @foreach($group['centres'] as $centre)
                                                @php $cisco = $section['kind'] === 'ecrit' ? $centre->centreCorrection?->cisco : $centre->cisco; @endphp
                                                <tr>
                                                    <td>{{ $cisco?->dren?->nom ?? '-' }}</td>
                                                    <td>{{ $cisco?->nom ?? '-' }}</td>
                                                    @if($section['kind'] === 'ecrit')<td>{{ $centre->centreCorrection?->nom ?? '-' }}</td>@endif
                                                    <td>
                                                        <form method="POST" action="{{ route($section['route'], $centre->id) }}" class="ui-row" style="gap:6px">
                                                            @csrf
                                                            @method('PUT')
                                                            <input type="text" name="nom" value="{{ $centre->nom }}" required maxlength="255" class="ui-input sm" style="min-width:240px; width:auto">
                                                            <button type="submit" class="ui-btn accent sm">Renommer</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            @empty
                                <div class="ui-empty">Aucun doublon.</div>
                            @endforelse
                        </div>
                    @endforeach
                @endif

                {{-- ====================== HISTORIQUE ====================== --}}
                @if($tab === 'historique')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div>
                                <h2>Historique des corrections et suppressions</h2>
                                <small>Qui a changé ou effacé quoi, avec les anciennes valeurs. Le journal d'accès complet reste dans « Historique IP ».</small>
                            </div>
                        </div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détails</th></tr></thead>
                                <tbody>
                                @forelse($history as $log)
                                    @php
                                        $meta = is_array($log->meta) ? $log->meta : [];
                                        [$actionLabel, $actionColor] = $actionLabels[$log->action] ?? [$log->action, ''];
                                    @endphp
                                    <tr>
                                        <td class="num">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                        <td>{{ $log->user->name ?? '—' }}</td>
                                        <td><span class="ui-badge {{ $actionColor }}">{{ $actionLabel }}</span></td>
                                        <td>
                                            <ul class="an-meta">
                                                @foreach($meta as $key => $value)
                                                    @continue(in_array($key, $hiddenMeta, true) || is_array($value) || $value === null || $value === '')
                                                    <li><b>{{ $metaLabels[$key] ?? $key }} :</b> {{ $value }}</li>
                                                @endforeach
                                                @if(! empty($meta['changements']) && is_array($meta['changements']))
                                                    <li><b>Salles :</b>
                                                        @foreach($meta['changements'] as $c)
                                                            <span class="ui-badge">{{ $c['langue'] ?? '' }} s.{{ $c['salle'] ?? '?' }} : {{ $c['ancien'] ?? '?' }}→{{ $c['nouveau'] ?? '?' }}</span>
                                                        @endforeach
                                                    </li>
                                                @endif
                                            </ul>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="ui-empty">Aucune correction enregistrée pour le moment.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($history->hasPages())<div style="padding:14px 18px; border-top:1px solid var(--ui-line)">{{ $history->links() }}</div>@endif
                    </div>
                @endif
            </div>
        </main>
    </div>
</div>
</body>
</html>

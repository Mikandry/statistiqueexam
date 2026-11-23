<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Répartition équitable</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .ev-sticky { position: sticky; top: 8px; z-index: 30; }
        .ev-group { border: 1px solid var(--ui-line); border-radius: 12px; background: #fff; padding: 12px 14px; }
        .ev-group h3 { margin: 0 0 8px; font-size: .95rem; }
        .ev-groups { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 12px; padding: 14px 18px; }
        .ev-textarea { width: 100%; min-height: 96px; padding: 8px 10px; border: 1px solid var(--ui-line-2); border-radius: 9px; font-size: .85rem; font-family: inherit; }
        .ev-dren { max-height: 360px; overflow: auto; }
        .ev-agent > summary { cursor: pointer; list-style: none; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 18px; border-top: 1px solid var(--ui-line); }
        .ev-agent > summary::-webkit-details-marker { display: none; }
        .ev-agent[open] > summary { background: #f8fafc; }
        .ev-caret { display: inline-block; transition: transform .15s ease; color: var(--ui-muted); }
        details[open] > summary .ev-caret { transform: rotate(90deg); }
        .ev-bar { height: 8px; border-radius: 999px; background: #e2e8f0; min-width: 90px; flex: 1; max-width: 160px; overflow: hidden; }
        .ev-bar > i { display: block; height: 100%; background: var(--ui-accent); }
        .ev-inline { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .ev-group-title { padding: 12px 18px; background: #f1f5f9; font-weight: 750; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; border-top: 1px solid var(--ui-line); }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $q = ['annee' => $filters['annee'], 'type_examen' => $filters['type_examen']];
    $stageUrl = fn (string $s) => route('repartition.equitable', array_filter($filters, fn ($v) => $v !== '') + $q + ['stage' => $s]);
    $groupsInit = $groups !== [] ? $groups : [
        ['name' => 'Groupe 1', 'comptage' => '', 'ge' => ''],
        ['name' => 'Groupe 2', 'comptage' => '', 'ge' => ''],
    ];
    $agentsByGroupStage = [];
    foreach ($agentStats as $a) { $agentsByGroupStage[$a['group_id'].'|'.$a['stage']][] = $a; }
    $stageLabel = $stages[$stage];
    $percentDone = $totals['tasks'] > 0 ? round($totals['done'] / $totals['tasks'] * 100) : 0;
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Répartition équitable</h1>
                        <p class="ui-sub">Créez vos groupes, listez les agents qui comptent les sujets (petites enveloppes, <b>PE</b>) puis ceux qui rangent les PE en grandes enveloppes (<b>GE</b>). Les PE sont partagés à parts égales (à un PE près) ; vous choisissez où s'arrêtent les groupes et les agents. Tout est tracé et s'imprime en fiches à signer.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn ghost" href="#impression">Imprimer les fiches</a>
                        <a class="ui-btn ghost" href="{{ route('repartition.livre.controle', $q) }}">Livre de contrôle</a>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif
                @if($filters['annee'] === '')<div class="ui-note warn">Aucune répartition saisie : le plan sera disponible dès la première saisie.</div>@endif

                <form method="GET" class="ui-card ev-sticky">
                    <input type="hidden" name="stage" value="{{ $stage }}">
                    <div class="ui-filter">
                        <label class="ui-field" style="min-width:120px"><span>Année</span>
                            <select name="annee" class="ui-select" onchange="this.form.submit()">@foreach($years as $y)<option value="{{ $y }}" {{ $filters['annee'] === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach</select>
                        </label>
                        <label class="ui-field" style="min-width:110px"><span>Examen</span>
                            <select name="type_examen" class="ui-select" onchange="this.form.submit()">@foreach(['BEPC', 'CEPE'] as $t)<option value="{{ $t }}" {{ $filters['type_examen'] === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach</select>
                        </label>
                        <label class="ui-field"><span>Province</span>
                            <select name="province" class="ui-select" onchange="this.form.submit()"><option value="">Toutes</option>@foreach($choices['provinces'] as $v)<option value="{{ $v }}" {{ $filters['province'] === $v ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select>
                        </label>
                        <label class="ui-field"><span>Région (DREN)</span>
                            <select name="dren" class="ui-select" onchange="this.form.submit()"><option value="">Toutes</option>@foreach($choices['drens'] as $v)<option value="{{ $v }}" {{ $filters['dren'] === $v ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select>
                        </label>
                        <label class="ui-field"><span>CISCO</span>
                            <select name="cisco" class="ui-select" onchange="this.form.submit()"><option value="">Toutes</option>@foreach($choices['ciscos'] as $v)<option value="{{ $v }}" {{ $filters['cisco'] === $v ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select>
                        </label>
                        <label class="ui-field" style="min-width:170px; flex:1"><span>Centre</span><input class="ui-input" type="search" name="centre_search" value="{{ $filters['centre_search'] }}" placeholder="Rechercher…"></label>
                        <div class="ui-row"><button class="ui-btn" type="submit">Filtrer</button>
                            @if(array_filter([$filters['province'], $filters['dren'], $filters['cisco'], $filters['centre_search']]))<a class="ui-btn ghost" href="{{ route('repartition.equitable', $q + ['stage' => $stage]) }}">Réinitialiser</a>@endif</div>
                    </div>
                </form>

                <div class="ui-grid c5 keep2">
                    <div class="ui-kpi accent"><div class="l">Centres</div><div class="v">{{ number_format($stats['centres'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi blue"><div class="l">Candidats</div><div class="v">{{ number_format($stats['candidats'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi violet"><div class="l">Salles</div><div class="v">{{ number_format($stats['salles'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi amber"><div class="l">Petites enveloppes (PE)</div><div class="v">{{ number_format($stats['pe'], 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi slate"><div class="l">Grandes enveloppes (GE)</div><div class="v">{{ number_format($stats['ge'], 0, ',', ' ') }}</div></div>
                </div>

                {{-- ============ 1. GROUPES ET AGENTS ============ --}}
                <form method="POST" action="{{ route('repartition.equitable.save') }}" class="ui-card" id="planForm">
                    @csrf
                    <input type="hidden" name="annee" value="{{ $filters['annee'] }}">
                    <input type="hidden" name="type_examen" value="{{ $filters['type_examen'] }}">
                    <div class="ui-card-h">
                        <div><h2>1 · Groupes et agents</h2><small>Autant de groupes que nécessaire ; autant d'agents que vous voulez dans chaque groupe (un nom par ligne).</small></div>
                        <div class="ui-row">
                            <label class="ui-field" style="width:120px"><span>Nombre de groupes</span><input class="ui-input" type="number" id="groupCount" min="1" max="24" value="{{ count($groupsInit) }}"></label>
                        </div>
                    </div>
                    <div class="ev-groups" id="groupBlocks"></div>

                    <div class="ui-card-h" style="border-top:1px solid var(--ui-line)">
                        <div><h2>Comment répartir</h2><small>Les parts sont toujours égales ; ces choix décident seulement où l'on a le droit de couper.</small></div>
                    </div>
                    <div class="ui-filter">
                        <label class="ui-field" style="min-width:260px"><span>Formation des groupes</span>
                            <select name="group_mode" id="groupMode" class="ui-select">
                                <option value="auto" {{ $settings['group_mode'] === 'auto' ? 'selected' : '' }}>Automatique : parts égales de PE</option>
                                <option value="manual" {{ $settings['group_mode'] === 'manual' ? 'selected' : '' }}>Manuelle : je choisis les DREN de chaque groupe</option>
                            </select>
                        </label>
                        <label class="ui-field" style="min-width:330px; flex:1" id="groupLevelWrap"><span>Un groupe s'arrête…</span>
                            <select name="group_level" class="ui-select">@foreach($groupLevels as $value => $label)<option value="{{ $value }}" {{ $settings['group_level'] === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select>
                        </label>
                        <label class="ui-field" style="min-width:330px; flex:1"><span>Entre les agents d'un groupe, on divise…</span>
                            <select name="agent_level" class="ui-select">@foreach($agentLevels as $value => $label)<option value="{{ $value }}" {{ $settings['agent_level'] === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select>
                        </label>
                    </div>

                    @if($preview !== [])
                        <div class="ui-card-h" style="border-top:1px solid var(--ui-line)">
                            <div><h2>Zones confiées à chaque groupe</h2><small>Aperçu avec les réglages enregistrés (il se met à jour quand vous enregistrez).</small></div>
                        </div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Groupe</th><th class="num">PE</th><th class="num">GE</th><th class="num">Centres</th><th>Régions / CISCO</th></tr></thead>
                                <tbody>
                                @php $previewPe = collect($preview)->pluck('pe')->filter(); $previewAvg = $previewPe->count() ? $previewPe->avg() : 0; @endphp
                                @foreach($groups as $g)
                                    @php $pv = $preview[$g['id']] ?? ['pe' => 0, 'ge' => 0, 'centres' => 0, 'zones' => []]; $gap = $previewAvg > 0 ? round(($pv['pe'] - $previewAvg) / $previewAvg * 100, 1) : 0; @endphp
                                    <tr>
                                        <td class="strong">{{ $g['name'] }}</td>
                                        <td class="num strong">{{ number_format($pv['pe'], 0, ',', ' ') }} <span class="sub">{{ $gap > 0 ? '+' : '' }}{{ number_format($gap, 1, ',', ' ') }} %</span></td>
                                        <td class="num">{{ number_format($pv['ge'], 0, ',', ' ') }}</td>
                                        <td class="num">{{ $pv['centres'] }}</td>
                                        <td class="ui-sm">{{ implode(' · ', $pv['zones']) ?: '—' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div id="manualBox">
                    <div class="ui-card-h" style="border-top:1px solid var(--ui-line)">
                        <div><h2>Régions (DREN) confiées à chaque groupe</h2><small>« Équilibrer » répartit les DREN pour que chaque groupe ait à peu près le même nombre de PE.</small></div>
                        <button type="button" class="ui-btn ghost sm" id="balanceDrens">Équilibrer les DREN</button>
                    </div>
                    <div class="ui-table-wrap ev-dren">
                        <table class="ui-table">
                            <thead><tr><th>Région (DREN)</th><th>Province</th><th class="num">Centres</th><th class="num">PE</th><th class="num">GE</th><th>Groupe</th></tr></thead>
                            <tbody id="drenRows"></tbody>
                            <tfoot id="drenTotals"></tfoot>
                        </table>
                    </div>
                    </div>
                    <div class="ui-card-b pad ui-row" style="border-top:1px solid var(--ui-line)">
                        <button class="ui-btn" type="submit">Enregistrer</button>
                        <button class="ui-btn accent" type="submit" name="generate" value="1">Enregistrer et répartir les centres entre les agents</button>
                        <span class="ui-muted ui-sm">Les centres déjà validés sont conservés à leur agent ; seul le reste est redistribué.</span>
                    </div>
                </form>

                {{-- ============ 2. RÉPARTITION ET SUIVI ============ --}}
                @if($planId !== null)
                    <div class="ui-tabs">
                        @foreach($stages as $key => $label)
                            <a class="ui-tab {{ $stage === $key ? 'is-active' : '' }}" href="{{ $stageUrl($key) }}">{{ $key === 'COMPTAGE' ? '2a' : '2b' }} · {{ $label }}</a>
                        @endforeach
                    </div>

                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div>
                                <h2>{{ $stageLabel }} — répartition et suivi</h2>
                                <small>{{ $totals['done'] }} / {{ $totals['tasks'] }} centre(s) validé(s) ({{ $percentDone }} %)@if($totals['unassigned'] > 0) · <b style="color:var(--ui-red)">{{ $totals['unassigned'] }} sans agent</b>@endif</small>
                            </div>
                            <form method="POST" action="{{ route('repartition.equitable.generate') }}" class="ev-inline" data-confirm="Répartir à nouveau les centres non validés ?" onsubmit="return confirm(this.dataset.confirm);">
                                @csrf
                                <input type="hidden" name="annee" value="{{ $filters['annee'] }}"><input type="hidden" name="type_examen" value="{{ $filters['type_examen'] }}"><input type="hidden" name="stage" value="{{ $stage }}">
                                <button class="ui-btn ghost sm" type="submit">Répartir à nouveau</button>
                            </form>
                        </div>

                        @php $current = null; @endphp
                        @forelse(array_filter($groups, fn ($g) => true) as $g)
                            @php
                                $list = $agentsByGroupStage[$g['id'].'|'.$stage] ?? [];
                                $loads = array_column($list, 'pe');
                                $avg = $loads ? array_sum($loads) / count($loads) : 0;
                                $spread = ($loads && $avg > 0) ? round((max($loads) - min($loads)) / $avg * 100, 1) : 0;
                            @endphp
                            <div class="ev-group-title">
                                <span>{{ $g['name'] }}</span>
                                <span class="ui-badge">{{ count($list) }} agent(s)</span>
                                @if($loads)
                                    <span class="ui-badge blue">moyenne {{ number_format($avg, 1, ',', ' ') }} PE / agent</span>
                                    <span class="ui-badge {{ $spread <= 10 ? 'green' : 'amber' }}">écart max–min {{ number_format($spread, 1, ',', ' ') }} %</span>
                                @else
                                    <span class="ui-badge red">aucun agent</span>
                                @endif
                            </div>
                            @foreach($list as $a)
                                @php
                                    $tasks = $tasksByAgent[$a['id']] ?? [];
                                    $pct = $a['centres'] > 0 ? round($a['done'] / $a['centres'] * 100) : 0;
                                @endphp
                                <details class="ev-agent">
                                    <summary>
                                        <span class="ev-caret">▸</span>
                                        <b style="min-width:160px">{{ $a['name'] }}</b>
                                        <span class="ui-badge">{{ $a['centres'] }} centre(s)@if($a['taches'] > $a['centres']) · {{ $a['taches'] }} tranches @endif</span>
                                        <span class="ui-badge amber">{{ $a['pe'] }} PE</span>
                                        @if($stage === 'GE')<span class="ui-badge violet">{{ $a['ge'] }} GE</span>@endif
                                        <span class="ui-badge blue">{{ number_format($a['candidats'], 0, ',', ' ') }} candidats</span>
                                        <span class="ev-bar"><i style="width: {{ $pct }}%"></i></span>
                                        <span class="ui-muted ui-sm">{{ $a['done'] }}/{{ $a['centres'] }}</span>
                                        <a class="ui-btn ghost sm" style="margin-left:auto" target="_blank" href="{{ route('repartition.equitable.print', $q + ['stage' => $stage, 'scope' => 'group', 'value' => $g['id']]) }}" onclick="event.stopPropagation()">Fiches du groupe</a>
                                    </summary>
                                    <div class="ui-table-wrap">
                                        <table class="ui-table">
                                            <thead><tr><th>Centre</th><th>CISCO / DREN</th><th>Tranche</th><th class="num">Candidats</th><th class="num">PE</th>@if($stage === 'GE')<th class="num">GE</th>@endif<th>Validation</th><th>Confier à un autre agent</th></tr></thead>
                                            <tbody>
                                            @foreach($tasks as $t)
                                                <tr>
                                                    <td class="strong">{{ $t->centre_ecrit }}</td>
                                                    <td>{{ $t->cisco }}<span class="sub">{{ $t->dren }}</span></td>
                                                    <td class="ui-sm">
                                                        @if($t->pe_from === null)Centre entier
                                                        @elseif($stage === 'GE')GE {{ $t->ge_from }}{{ $t->ge_to > $t->ge_from ? ' → '.$t->ge_to : '' }}<span class="sub">PE {{ $t->pe_from }} → {{ $t->pe_to }}</span>
                                                        @else PE {{ $t->pe_from }}{{ $t->pe_to > $t->pe_from ? ' → '.$t->pe_to : '' }}@endif
                                                    </td>
                                                    <td class="num">{{ number_format($t->candidats, 0, ',', ' ') }}</td>
                                                    <td class="num strong">{{ $t->pe }}</td>
                                                    @if($stage === 'GE')<td class="num">{{ $t->ge }}</td>@endif
                                                    <td>
                                                        @if($t->status === 'done')
                                                            <span class="ui-badge {{ (int) $t->done_pe === (int) $t->pe ? 'green' : 'amber' }}">✓ {{ $t->done_pe }} / {{ $t->pe }} PE</span>
                                                            <span class="sub">{{ $t->done_by ?: '—' }} · {{ \Illuminate\Support\Carbon::parse($t->done_at)->format('d/m H:i') }}</span>
                                                            <form method="POST" action="{{ route('repartition.equitable.task', $t->id) }}" style="margin-top:4px">@csrf<input type="hidden" name="action" value="undo"><button class="ui-btn ghost sm" type="submit">Annuler</button></form>
                                                        @else
                                                            <form method="POST" action="{{ route('repartition.equitable.task', $t->id) }}" class="ev-inline">
                                                                @csrf<input type="hidden" name="action" value="done">
                                                                <input class="ui-input sm" style="width:74px" type="number" min="0" name="value" value="{{ $t->pe }}" title="PE réellement comptées">
                                                                <button class="ui-btn accent sm" type="submit">Valider</button>
                                                            </form>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if(count($list) > 1)
                                                            <form method="POST" action="{{ route('repartition.equitable.task', $t->id) }}" class="ev-inline">
                                                                @csrf<input type="hidden" name="action" value="reassign">
                                                                <select class="ui-select" style="height:32px; width:auto; font-size:.8rem" name="agent_id">
                                                                    @foreach($list as $other)@if($other['id'] !== $a['id'])<option value="{{ $other['id'] }}">{{ $other['name'] }} ({{ $other['pe'] }} PE)</option>@endif @endforeach
                                                                </select>
                                                                <button class="ui-btn ghost sm" type="submit">Déplacer</button>
                                                            </form>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                            @if($tasks === [])<tr><td colspan="8" class="ui-empty">Aucun centre pour ces filtres.</td></tr>@endif
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            @endforeach
                        @empty
                            <div class="ui-empty">Enregistrez d'abord vos groupes.</div>
                        @endforelse

                        @if($unassigned->isNotEmpty())
                            <div class="ev-group-title" style="color:var(--ui-red)">Centres sans agent ({{ $unassigned->count() }}) — ajoutez des agents au groupe concerné puis « Répartir à nouveau »</div>
                            <div class="ui-table-wrap"><table class="ui-table"><tbody>
                                @foreach($unassigned->take(30) as $t)<tr><td class="strong">{{ $t->centre_ecrit }}</td><td>{{ $t->cisco }}</td><td>{{ $t->dren }}</td><td class="num">{{ $t->pe }} PE</td></tr>@endforeach
                            </tbody></table></div>
                        @endif
                    </div>

                    {{-- ============ 3. IMPRESSION ============ --}}
                    <form method="GET" action="{{ route('repartition.equitable.print') }}" target="_blank" class="ui-card" id="impression">
                        <input type="hidden" name="annee" value="{{ $filters['annee'] }}"><input type="hidden" name="type_examen" value="{{ $filters['type_examen'] }}">
                        <div class="ui-card-h"><div><h2>3 · Impression</h2><small>Fiches à signer, une par agent, ou récapitulatif pour l'administration. Au choix : tout, un groupe, une région, une CISCO ou une province.</small></div></div>
                        <div class="ui-filter">
                            <label class="ui-field" style="min-width:230px"><span>Document</span>
                                <select name="doc" class="ui-select" id="printDoc">
                                    <option value="fiches">Fiches agents (à signer)</option>
                                    <option value="recap">Récapitulatif administration (centres par agent)</option>
                                </select>
                            </label>
                            <label class="ui-field" style="min-width:230px" id="printStageWrap"><span>Étape</span>
                                <select name="stage" class="ui-select">@foreach($stages as $key => $label)<option value="{{ $key }}" {{ $stage === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select>
                            </label>
                            <label class="ui-field" style="min-width:170px"><span>Imprimer par</span>
                                <select name="scope" class="ui-select" id="printScope">
                                    <option value="all">Tout</option><option value="group">Groupe</option><option value="dren">Région (DREN)</option><option value="cisco">CISCO</option><option value="province">Province</option>
                                </select>
                            </label>
                            <label class="ui-field" style="min-width:260px; flex:1" id="printValueWrap"><span>Valeur</span>
                                <select name="value" class="ui-select" id="printValue"></select>
                            </label>
                            <button class="ui-btn accent" type="submit">Ouvrir pour imprimer</button>
                        </div>
                    </form>
                @endif

                <div class="ui-card">
                    <div class="ui-card-h"><h2>Journal de traçabilité</h2><small>Les 15 dernières opérations (configuration, répartition, validation, changement d'agent, impression)</small></div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead><tr><th>Date</th><th>Utilisateur</th><th>Opération</th><th>Détail</th></tr></thead>
                            <tbody>
                            @forelse($journal as $log)
                                @php $meta = is_array($log->meta) ? $log->meta : []; @endphp
                                <tr>
                                    <td class="num">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $log->user->name ?? '—' }}</td>
                                    <td><span class="ui-badge">{{ str_replace('envelope_', '', $log->action) }}</span></td>
                                    <td class="ui-sm">@foreach($meta as $k => $v)@if(! is_array($v) && $v !== null && $v !== '')<b>{{ $k }}</b> : {{ is_bool($v) ? ($v ? 'oui' : 'non') : $v }} @endif @endforeach</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="ui-empty">Aucune opération enregistrée.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>
<script>
    window.ENV = {
        groups: @json($groupsInit),
        drens: @json($drenRows),
        drenGroup: @json((object) $drenGroup),
        groupIds: @json(collect($groups)->map(fn ($g) => ['id' => $g['id'], 'name' => $g['name']])->values()),
        choices: @json($choices)
    };
</script>
<script>
@verbatim
(function () {
    'use strict';
    var E = window.ENV;
    var groups = E.groups.map(function (g) { return { name: g.name, comptage: g.comptage || '', ge: g.ge || '' }; });
    var drenGroup = {};
    Object.keys(E.drenGroup || {}).forEach(function (k) { drenGroup[k] = E.drenGroup[k]; });

    function $(id) { return document.getElementById(id); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function countLines(t) { return t.split(/\r?\n|;/).map(function (x) { return x.trim(); }).filter(Boolean).length; }

    function readDom() {
        var blocks = document.querySelectorAll('[data-gblock]');
        if (!blocks.length) { return; }
        groups = Array.prototype.map.call(blocks, function (b) {
            return { name: b.querySelector('[data-f="name"]').value, comptage: b.querySelector('[data-f="comptage"]').value, ge: b.querySelector('[data-f="ge"]').value };
        });
        document.querySelectorAll('[data-dren-select]').forEach(function (s) { drenGroup[s.getAttribute('data-dren-select')] = parseInt(s.value, 10) || 1; });
    }

    function renderGroups() {
        var html = '';
        groups.forEach(function (g, i) {
            html += '<div class="ev-group" data-gblock>'
                + '<h3>Groupe ' + (i + 1) + '</h3>'
                + '<label class="ui-field"><span>Nom du groupe</span><input class="ui-input" data-f="name" name="groups[' + i + '][name]" value="' + esc(g.name) + '" maxlength="80"></label>'
                + '<label class="ui-field" style="margin-top:8px"><span>Agents qui comptent les sujets et préparent les PE <b data-count="comptage">(' + countLines(g.comptage) + ')</b></span>'
                + '<textarea class="ev-textarea" data-f="comptage" name="groups[' + i + '][comptage]" placeholder="Un agent par ligne">' + esc(g.comptage) + '</textarea></label>'
                + '<label class="ui-field" style="margin-top:8px"><span>Agents qui rangent les PE en grandes enveloppes <b data-count="ge">(' + countLines(g.ge) + ')</b></span>'
                + '<textarea class="ev-textarea" data-f="ge" name="groups[' + i + '][ge]" placeholder="Un agent par ligne">' + esc(g.ge) + '</textarea></label>'
                + '</div>';
        });
        $('groupBlocks').innerHTML = html;
        document.querySelectorAll('[data-gblock] textarea').forEach(function (t) {
            t.addEventListener('input', function () { t.closest('label').querySelector('[data-count]').textContent = '(' + countLines(t.value) + ')'; });
        });
    }

    function defaultAssignments() {
        // DREN sans groupe : on les répartit par PE décroissant sur le groupe le moins chargé.
        var loads = groups.map(function () { return 0; });
        E.drens.forEach(function (d) { var g = drenGroup[d.dren]; if (g && g >= 1 && g <= groups.length) { loads[g - 1] += d.pe; } });
        E.drens.slice().sort(function (a, b) { return b.pe - a.pe; }).forEach(function (d) {
            var g = drenGroup[d.dren];
            if (g && g >= 1 && g <= groups.length) { return; }
            var idx = loads.indexOf(Math.min.apply(null, loads));
            drenGroup[d.dren] = idx + 1; loads[idx] += d.pe;
        });
    }

    function renderDrens() {
        var totals = groups.map(function () { return { c: 0, pe: 0, ge: 0 }; });
        var html = '';
        E.drens.forEach(function (d, j) {
            var g = Math.min(Math.max(drenGroup[d.dren] || 1, 1), groups.length);
            drenGroup[d.dren] = g;
            totals[g - 1].c += d.centres; totals[g - 1].pe += d.pe; totals[g - 1].ge += d.ge;
            var opts = groups.map(function (gr, i) { return '<option value="' + (i + 1) + '"' + (g === i + 1 ? ' selected' : '') + '>' + (i + 1) + ' · ' + esc(gr.name) + '</option>'; }).join('');
            html += '<tr><td class="strong">' + esc(d.dren) + '<input type="hidden" name="drens[' + j + '][name]" value="' + esc(d.dren) + '"></td><td>' + esc(d.province) + '</td>'
                + '<td class="num">' + d.centres + '</td><td class="num">' + d.pe + '</td><td class="num">' + d.ge + '</td>'
                + '<td><select class="ui-select" style="height:32px" data-dren-select="' + esc(d.dren) + '" name="drens[' + j + '][group]">' + opts + '</select></td></tr>';
        });
        $('drenRows').innerHTML = html || '<tr><td colspan="6" class="ui-empty">Aucun centre saisi pour cette session.</td></tr>';
        $('drenTotals').innerHTML = totals.map(function (t, i) {
            return '<tr><td colspan="2"><b>Total groupe ' + (i + 1) + ' — ' + esc(groups[i].name) + '</b></td><td class="num">' + t.c + '</td><td class="num"><b>' + t.pe + '</b></td><td class="num">' + t.ge + '</td><td></td></tr>';
        }).join('');
        document.querySelectorAll('[data-dren-select]').forEach(function (s) {
            s.addEventListener('change', function () { drenGroup[s.getAttribute('data-dren-select')] = parseInt(s.value, 10) || 1; renderDrens(); });
        });
    }

    function fullRender() { renderGroups(); defaultAssignments(); renderDrens(); }

    $('groupCount').addEventListener('change', function () {
        readDom();
        var n = Math.min(Math.max(parseInt(this.value, 10) || 1, 1), 24);
        this.value = n;
        while (groups.length < n) { groups.push({ name: 'Groupe ' + (groups.length + 1), comptage: '', ge: '' }); }
        groups = groups.slice(0, n);
        renderGroups(); defaultAssignments(); renderDrens();
    });
    $('groupBlocks').addEventListener('input', function (e) {
        if (e.target.getAttribute('data-f') === 'name') { readDom(); renderDrens(); }
    });
    $('balanceDrens').addEventListener('click', function () { readDom(); drenGroup = {}; defaultAssignments(); renderDrens(); });

    // ---- Impression : liste des valeurs selon la portée ----
    function fillPrintValues() {
        var scope = $('printScope').value, sel = $('printValue'), items = [];
        if (scope === 'group') { items = E.groupIds.map(function (g) { return [g.id, g.name]; }); }
        if (scope === 'dren') { items = E.choices.drens.map(function (v) { return [v, v]; }); }
        if (scope === 'cisco') { items = E.choices.ciscos.map(function (v) { return [v, v]; }); }
        if (scope === 'province') { items = E.choices.provinces.map(function (v) { return [v, v]; }); }
        sel.innerHTML = items.map(function (it) { return '<option value="' + esc(it[0]) + '">' + esc(it[1]) + '</option>'; }).join('');
        $('printValueWrap').style.display = scope === 'all' ? 'none' : '';
        sel.disabled = scope === 'all';
    }
    if ($('printScope')) {
        $('printScope').addEventListener('change', fillPrintValues);
        $('printDoc').addEventListener('change', function () { $('printStageWrap').style.display = this.value === 'recap' ? 'none' : ''; });
        fillPrintValues();
    }

    function toggleMode() {
        var manual = $('groupMode').value === 'manual';
        $('manualBox').style.display = manual ? '' : 'none';
        $('groupLevelWrap').style.display = manual ? 'none' : '';
    }
    $('groupMode').addEventListener('change', toggleMode);
    toggleMode();

    fullRender();
})();
@endverbatim
</script>
</body>
</html>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aperçu de l'import - Saisie</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .ip-block > summary { cursor: pointer; list-style: none; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 16px 22px; }
        .ip-block > summary::-webkit-details-marker { display: none; }
        .ip-block[open] > summary { border-bottom: 1px solid var(--ui-line); }
        .ip-caret { display: inline-block; transition: transform .15s ease; color: var(--ui-muted); }
        details[open] > summary .ip-caret { transform: rotate(90deg); }
        .ip-sel { height: 38px; max-width: 460px; width: 100%; border: 1px solid var(--ui-line-2); border-radius: 10px; padding: 0 10px; background: #fff; font-size: .85rem; }
        .ip-msg { padding: 10px 22px; font-size: .83rem; line-height: 1.5; }
        .ip-msg.err { color: #8f2a3f; background: #fff0f2; } .ip-msg.warn { color: #7a4d0a; background: #fff7e6; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $stateBadge = ['ok' => ['green', 'Trouvé'], 'matched' => ['blue', 'Rapproché'], 'add' => ['violet', 'À ajouter'], 'pending' => ['amber', 'À confirmer'], 'blocked' => ['', 'En attente'], 'skip' => ['', 'Ignoré']];
    $statusBadge = ['ready' => ['green', 'Prêt'], 'pending' => ['amber', 'À confirmer'], 'error' => ['red', 'Erreur dans le canevas'], 'skip' => ['', 'Ignoré']];
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <div class="ui-crumb"><a href="{{ route('bepc.repartition.create', ['type_examen' => $type]) }}">Saisie</a> › Import d'un canevas {{ $type }}</div>
                        <h1 class="ui-title">Vérifier avant d'enregistrer</h1>
                        <p class="ui-sub">Les noms ci-dessous viennent de votre canevas. Pour chaque nom absent de la base, choisissez : <b>utiliser le nom existant</b> qui lui ressemble, <b>ajouter</b> le centre, ou <b>ignorer</b> le centre. Rien n'est enregistré tant que vous ne cliquez pas sur « Importer ».</p>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif
                @if(session('import_done'))<div class="ui-note ok">@foreach(session('import_done') as $d)<div>✓ {{ $d }}</div>@endforeach</div>@endif
                @if(session('import_warnings'))<div class="ui-note warn">@foreach(session('import_warnings') as $w)<div>{{ $w }}</div>@endforeach</div>@endif

                <div class="ui-grid c4 keep2">
                    <div class="ui-kpi green"><div class="l">Prêts</div><div class="v">{{ $counts['ready'] }}</div></div>
                    <div class="ui-kpi amber"><div class="l">À confirmer</div><div class="v">{{ $counts['pending'] }}</div></div>
                    <div class="ui-kpi red"><div class="l">Erreurs dans le canevas</div><div class="v">{{ $counts['error'] }}</div></div>
                    <div class="ui-kpi slate"><div class="l">Déjà enregistrés</div><div class="v">{{ $counts['done'] }}</div></div>
                </div>

                <form method="POST" action="{{ route('bepc.repartition.import.confirm', $token) }}" class="ui-page">
                    @csrf
                    <div class="ui-card">
                        <div class="ui-card-h"><div><h2>Réglages communs</h2><small>Utilisés quand le canevas ne précise pas l'axe ou le point de largage d'un centre.</small></div></div>
                        <div class="ui-filter">
                            <label class="ui-field" style="min-width:150px"><span>Année scolaire</span><input class="ui-input" name="annee" value="{{ $annee }}" placeholder="2025-2026" required pattern="\d{4}-\d{4}"></label>
                            <label class="ui-field" style="min-width:240px"><span>Axe de dispatching par défaut</span>
                                <select class="ui-select" name="default_axe"><option value="">— aucun —</option>@foreach($axes as $a)<option value="{{ $a }}" {{ $defaultAxe === $a ? 'selected' : '' }}>{{ $a }}</option>@endforeach</select>
                            </label>
                            @if($type === 'BEPC')
                                <label class="ui-field" style="min-width:240px"><span>Point de largage par défaut</span>
                                    <select class="ui-select" name="default_point"><option value="">— aucun —</option>@foreach($points as $p)<option value="{{ $p }}" {{ $defaultPoint === $p ? 'selected' : '' }}>{{ $p }}</option>@endforeach</select>
                                </label>
                            @else
                                <div class="ui-muted ui-sm" style="align-self:center">Au CEPE, le point de largage est la CISCO du centre.</div>
                            @endif
                        </div>
                    </div>

                    @forelse($rows as $row)
                        @php $r = $row['resolved']; $b = $row['block']; $st = $statusBadge[$r['status']] ?? ['', $r['status']]; @endphp
                        <details class="ui-card ip-block" {{ $r['status'] === 'ready' ? '' : 'open' }}>
                            <summary>
                                <span class="ip-caret">▸</span>
                                <b>{{ $row['label'] }}</b>
                                <span class="ui-badge {{ $st[0] }}">{{ $st[1] }}</span>
                                <span class="ui-badge">{{ $b['nombre_salles'] }} salle(s)</span>
                                @if(count($b['unavailable']) > 0)<span class="ui-badge amber">{{ count($b['unavailable']) }} indisponible(s) : {{ implode(', ', $b['unavailable']) }}</span>@endif
                                <span class="ui-badge blue">{{ number_format($b['candidats'], 0, ',', ' ') }} candidats</span>
                            </summary>

                            @foreach($b['errors'] as $msg)<div class="ip-msg err">{{ $msg }}</div>@endforeach
                            @foreach($b['warnings'] as $msg)<div class="ip-msg warn">{{ $msg }}</div>@endforeach

                            <div class="ui-table-wrap">
                                <table class="ui-table">
                                    <thead><tr><th style="width:170px">Niveau</th><th>Nom dans le canevas</th><th style="width:130px">État</th><th>Que faire ?</th></tr></thead>
                                    <tbody>
                                    @foreach($r['items'] as $item)
                                        @php $sb = $stateBadge[$item['state']] ?? ['', $item['state']]; $isList = in_array($item['level'], ['axe', 'point'], true); $current = $decisions[$item['key']] ?? ''; @endphp
                                        <tr>
                                            <td class="strong">{{ $levels[$item['level']] ?? $item['level'] }}</td>
                                            <td>{{ $item['name'] !== '' ? $item['name'] : '—' }}@if(! empty($item['note']))<span class="sub">{{ $item['note'] }}</span>@endif</td>
                                            <td><span class="ui-badge {{ $sb[0] }}">{{ $sb[1] }}</span></td>
                                            <td>
                                                @if($item['state'] === 'ok')
                                                    <span class="ui-muted ui-sm">Correspond à la base.</span>
                                                @elseif($item['state'] === 'blocked')
                                                    <span class="ui-muted ui-sm">Choisissez d'abord le niveau précédent, puis « Mettre à jour l'aperçu ».</span>
                                                @elseif($item['key'] !== '')
                                                    <select class="ip-sel" name="decisions[{{ $item['key'] }}]">
                                                        <option value="">— choisir —</option>
                                                        @foreach($item['suggestions'] ?? [] as $s)
                                                            @php $value = $isList ? 'use:'.$s['label'] : 'use:'.$s['id']; @endphp
                                                            <option value="{{ $value }}" {{ $current === $value ? 'selected' : '' }}>Utiliser « {{ $s['label'] }} »{{ ($s['score'] ?? 0) > 0 ? ' ('.number_format($s['score'], 0).' % de ressemblance)' : '' }}</option>
                                                        @endforeach
                                                        @if($item['canAdd'])<option value="add" {{ $current === 'add' ? 'selected' : '' }}>Ajouter « {{ $item['name'] }} » {{ $isList ? 'à la liste' : 'comme nouveau' }}</option>@endif
                                                        <option value="skip" {{ $current === 'skip' ? 'selected' : '' }}>Ignorer ce centre</option>
                                                    </select>
                                                    @if($item['level'] === 'dren')
    <select class="ip-sel" name="provinces[{{ $item['key'] }}]" style="margin-top:6px">
        <option value="">Province de la nouvelle DREN (si vous l'ajoutez)</option>
        @foreach($provinces as $prov)<option value="{{ $prov->id }}" {{ (string) (request('provinces', [])[$item['key']] ?? '') === (string) $prov->id ? 'selected' : '' }}>{{ $prov->nom }}</option>@endforeach
    </select>
@endif
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @empty
                        <div class="ui-card ui-empty">Tous les centres de ce fichier ont été traités.</div>
                    @endforelse

                    <div class="ui-card">
                            <div class="ui-note warn" style="margin:20px 24px 0"><b>Rien n'est enregistré tant que vous n'avez pas cliqué sur le bouton vert « Importer ».</b> « Mettre à jour l'aperçu » sert seulement à recalculer l'état après vos choix.</div>
                            <div class="ui-card-b pad ui-row">
                                <button class="ui-btn ghost" type="submit" name="action" value="refresh">Mettre à jour l'aperçu</button>
                                <button class="ui-btn accent" type="submit" name="action" value="import">Importer les {{ $counts['ready'] }} centre(s) prêt(s)</button>
                                <span class="ui-muted ui-sm">Un centre déjà saisi pour cette année est remplacé. Les centres « à confirmer » ou en erreur ne sont pas importés.</span>
                            </div>
                        </div>
                 </form>
            </div>
        </main>
    </div>
</div>
</body>
</html>

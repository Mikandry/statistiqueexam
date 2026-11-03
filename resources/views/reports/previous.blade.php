<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Données de comparaison</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        nav[role="navigation"] svg { width: 16px; height: 16px; }
        nav[role="navigation"] a, nav[role="navigation"] span { font-size: 12px; }
        .pv-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; padding: 14px 18px; }
        .pv-form .ui-field { min-width: 150px; }
        .pv-hand { display: flex; flex-direction: column; gap: 6px; padding: 0 18px 14px; }
        .pv-hand-row { display: flex; gap: 8px; }
        .pv-hand-row .ui-input:first-child { flex: 1; max-width: 360px; }
        .pv-hand-row .ui-input:last-child { width: 120px; }
        .pv-inline { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .pv-inline select { max-width: 340px; }
        .pv-textarea { width: 100%; min-height: 110px; padding: 8px 10px; border: 1px solid var(--ui-line-2); border-radius: 9px; font-size: .85rem; font-family: ui-monospace, monospace; }
        .pv-score { font-variant-numeric: tabular-nums; font-weight: 700; }
        .pv-score.hi { color: var(--ui-green); } .pv-score.mid { color: var(--ui-amber); } .pv-score.lo { color: var(--ui-red); }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $tabUrl = fn (string $t) => route('reports.previous.index', ['tab' => $t, 'annee' => $annee, 'annee_prev' => $anneePrev, 'type_examen' => $type]);
    $scoreClass = fn ($s) => $s >= 85 ? 'hi' : ($s >= 60 ? 'mid' : 'lo');
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <div class="ui-crumb"><a href="{{ route('reports.index', ['annee' => $annee, 'type_examen' => $type]) }}">Centre des rapports</a> › Données de comparaison</div>
                        <h1 class="ui-title">Données de comparaison</h1>
                        <p class="ui-sub">Ce qui permet de comparer avec la session précédente : totaux saisis à la main, fichier Excel/CSV centre par centre, correction des noms qui diffèrent, et statistiques par sexe.</p>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                <div class="ui-tabs">
                    <a class="ui-tab {{ $tab === 'totaux' ? 'is-active' : '' }}" href="{{ $tabUrl('totaux') }}">1 · Totaux saisis</a>
                    <a class="ui-tab {{ $tab === 'import' ? 'is-active' : '' }}" href="{{ $tabUrl('import') }}">2 · Importer un fichier</a>
                    <a class="ui-tab {{ $tab === 'rapprochement' ? 'is-active' : '' }}" href="{{ $tabUrl('rapprochement') }}">3 · Rapprochement des noms</a>
                    <a class="ui-tab {{ $tab === 'sexe' ? 'is-active' : '' }}" href="{{ $tabUrl('sexe') }}">Sexe (garçons / filles)</a>
                </div>

                {{-- ================= TOTAUX SAISIS ================= --}}
                @if($tab === 'totaux')
                    <div class="ui-card">
                        <div class="ui-card-h"><div><h2>Totaux nationaux d'une session</h2><small>Recopiez les chiffres du rapport officiel de l'année précédente. Les cases vides sont simplement ignorées.</small></div></div>
                        <form method="POST" action="{{ route('reports.previous.totals.store') }}" id="totalsForm">
                            @csrf
                            <div class="pv-form">
                                <label class="ui-field"><span>Année scolaire</span><input class="ui-input" name="annee" required maxlength="9" list="yearsList" value="{{ $anneePrev !== '' ? $anneePrev : $defaultPrev }}" placeholder="2024-2025"></label>
                                <datalist id="yearsList">@foreach($years as $y)<option value="{{ $y }}">@endforeach<option value="{{ $defaultPrev }}"></datalist>
                                <label class="ui-field" style="min-width:110px"><span>Examen</span>
                                    <select class="ui-select" name="type_examen"><option value="BEPC" {{ $type === 'BEPC' ? 'selected' : '' }}>BEPC</option><option value="CEPE" {{ $type === 'CEPE' ? 'selected' : '' }}>CEPE</option></select>
                                </label>
                                <label class="ui-field"><span>Total candidats</span><input class="ui-input" type="number" min="0" name="total_candidats"></label>
                                <label class="ui-field"><span>Total salles</span><input class="ui-input" type="number" min="0" name="total_salles"></label>
                                <label class="ui-field"><span>Centres de correction</span><input class="ui-input" type="number" min="0" name="centres_correction"></label>
                                <label class="ui-field"><span>Centres d'écrit</span><input class="ui-input" type="number" min="0" name="centres_ecrit"></label>
                                <label class="ui-field"><span>Total handicap</span><input class="ui-input" type="number" min="0" name="total_handicap"></label>
                                <label class="ui-field"><span>Inaptes EPS (BEPC)</span><input class="ui-input" type="number" min="0" name="eps_inaptes"></label>
                            </div>
                            <div class="pv-form" style="padding-top:0">
                                <span class="ui-label" style="width:100%; margin:0">Langues (BEPC, facultatif)</span>
                                <label class="ui-field"><span>Anglais</span><input class="ui-input" type="number" min="0" name="anglais"></label>
                                <label class="ui-field"><span>Espagnol</span><input class="ui-input" type="number" min="0" name="espagnol"></label>
                                <label class="ui-field"><span>Allemand</span><input class="ui-input" type="number" min="0" name="allemand"></label>
                                <label class="ui-field"><span>Option B</span><input class="ui-input" type="number" min="0" name="option_b"></label>
                            </div>
                            <div class="pv-hand" id="handRows">
                                <span class="ui-label" style="margin:0">Types de handicap (nom + nombre de candidats)</span>
                                <div class="pv-hand-row"><input class="ui-input" name="handicap_label[]" placeholder="Ex. Déficience visuelle"><input class="ui-input" type="number" min="0" name="handicap_count[]" placeholder="Nombre"></div>
                                <div class="pv-hand-row"><input class="ui-input" name="handicap_label[]" placeholder="Ex. Déficience motrice"><input class="ui-input" type="number" min="0" name="handicap_count[]" placeholder="Nombre"></div>
                                <div class="pv-hand-row"><input class="ui-input" name="handicap_label[]" placeholder="Ex. Déficience auditive"><input class="ui-input" type="number" min="0" name="handicap_count[]" placeholder="Nombre"></div>
                                <div><button type="button" class="ui-btn ghost sm" id="addHand">+ Ajouter un type</button></div>
                            </div>
                            <div class="pv-form" style="border-top:1px solid var(--ui-line)">
                                <label class="ui-field" style="flex:1; min-width:280px"><span>Remarque (source du chiffre, etc.)</span><input class="ui-input" name="notes" maxlength="1000"></label>
                                <button class="ui-btn accent" type="submit">Enregistrer ces totaux</button>
                            </div>
                        </form>
                    </div>

                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Totaux enregistrés</h2></div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Année</th><th>Examen</th><th class="num">Candidats</th><th class="num">Salles</th><th class="num">C. correction</th><th class="num">C. écrit</th><th class="num">Handicap</th><th>Types de handicap</th><th></th></tr></thead>
                                <tbody>
                                @forelse($totals as $t)
                                    @php $types = json_decode((string) $t->handicap_types, true) ?: []; @endphp
                                    <tr>
                                        <td class="strong">{{ $t->annee }}</td>
                                        <td><span class="ui-badge {{ $t->type_examen === 'CEPE' ? 'violet' : 'blue' }}">{{ $t->type_examen }}</span></td>
                                        <td class="num">{{ $t->total_candidats !== null ? number_format($t->total_candidats, 0, ',', ' ') : '—' }}</td>
                                        <td class="num">{{ $t->total_salles !== null ? number_format($t->total_salles, 0, ',', ' ') : '—' }}</td>
                                        <td class="num">{{ $t->centres_correction ?? '—' }}</td>
                                        <td class="num">{{ $t->centres_ecrit ?? '—' }}</td>
                                        <td class="num">{{ $t->total_handicap ?? '—' }}</td>
                                        <td class="ui-sm">@foreach($types as $label => $n)<span class="ui-badge">{{ $label }} : {{ $n }}</span> @endforeach</td>
                                        <td>
                                            <form method="POST" action="{{ route('reports.previous.totals.destroy', $t->id) }}" data-confirm="Supprimer les totaux {{ $t->annee }} ({{ $t->type_examen }}) ?" onsubmit="return confirm(this.dataset.confirm);">
                                                @csrf @method('DELETE')
                                                <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="ui-empty">Aucun total saisi. Les comparaisons utiliseront seulement les fichiers importés.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- ================= IMPORT ================= --}}
                @if($tab === 'import')
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div><h2>Importer le fichier de la session précédente</h2><small>Excel (.xlsx, .xls, .ods) ou CSV. Les colonnes sont reconnues automatiquement, vous les vérifiez avant l'import.</small></div>
                            <a class="ui-btn ghost sm" href="{{ route('reports.previous.template') }}">Télécharger le modèle Excel</a>
                        </div>
                        <div class="ui-card-b pad ui-sm ui-muted" style="padding-bottom:0">
                            Colonnes attendues : <b>DREN, CISCO, Centre de correction, Centre d'écrit, Total salles, Total candidats</b>. Pour le BEPC, vous pouvez ajouter
                            <b>Anglais, Espagnol, Allemand, Option B</b> (facultatif, vous choisirez de les importer ou de les ignorer).
                        </div>
                        <form method="POST" action="{{ route('reports.previous.import.upload') }}" enctype="multipart/form-data" class="pv-form">
                            @csrf
                            <label class="ui-field" style="min-width:130px"><span>Année du fichier</span><input class="ui-input" name="annee" required maxlength="9" value="{{ $anneePrev !== '' ? $anneePrev : $defaultPrev }}" placeholder="2024-2025"></label>
                            <label class="ui-field" style="min-width:110px"><span>Examen</span>
                                <select class="ui-select" name="type_examen"><option value="BEPC" {{ $type === 'BEPC' ? 'selected' : '' }}>BEPC</option><option value="CEPE" {{ $type === 'CEPE' ? 'selected' : '' }}>CEPE</option></select>
                            </label>
                            <label class="ui-field" style="min-width:280px; flex:1"><span>Fichier</span><input class="ui-input" type="file" name="file" required accept=".xlsx,.xls,.ods,.csv,.txt"></label>
                            <button class="ui-btn accent" type="submit">Lire le fichier →</button>
                        </form>
                    </div>

                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Sessions déjà importées</h2></div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Année</th><th>Examen</th><th>Niveau</th><th class="num">Lignes</th><th class="num">Salles</th><th class="num">Candidats</th><th></th></tr></thead>
                                <tbody>
                                @foreach($imports as $i)
                                    <tr>
                                        <td class="strong">{{ $i->annee }}</td>
                                        <td><span class="ui-badge {{ $i->type_examen === 'CEPE' ? 'violet' : 'blue' }}">{{ $i->type_examen }}</span></td>
                                        <td>Par centre</td>
                                        <td class="num">{{ number_format($i->centres, 0, ',', ' ') }}</td>
                                        <td class="num">{{ number_format((int) $i->salles, 0, ',', ' ') }}</td>
                                        <td class="num strong">{{ number_format((int) $i->candidats, 0, ',', ' ') }}</td>
                                        <td>
                                            <div class="pv-inline">
                                                <a class="ui-btn ghost sm" href="{{ route('reports.previous.index', ['tab' => 'rapprochement', 'annee_prev' => $i->annee, 'type_examen' => $i->type_examen]) }}">Vérifier les noms</a>
                                                <form method="POST" action="{{ route('reports.previous.import.destroy') }}" data-confirm="Supprimer tout l'import {{ $i->annee }} ({{ $i->type_examen }}) ?" onsubmit="return confirm(this.dataset.confirm);">
                                                    @csrf @method('DELETE')
                                                    <input type="hidden" name="annee" value="{{ $i->annee }}"><input type="hidden" name="type_examen" value="{{ $i->type_examen }}">
                                                    <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                @foreach($ciscoImports as $i)
                                    <tr>
                                        <td class="strong">{{ $i->annee }}</td>
                                        <td><span class="ui-badge">{{ $i->type_examen ?: '—' }}</span></td>
                                        <td>Par CISCO (ancien import)</td>
                                        <td class="num">{{ number_format($i->ciscos, 0, ',', ' ') }}</td>
                                        <td class="num">—</td>
                                        <td class="num strong">{{ number_format((int) $i->candidats, 0, ',', ' ') }}</td>
                                        <td></td>
                                    </tr>
                                @endforeach
                                @if($imports->isEmpty() && $ciscoImports->isEmpty())
                                    <tr><td colspan="7" class="ui-empty">Aucun fichier importé pour l'instant.</td></tr>
                                @endif
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- ================= RAPPROCHEMENT ================= --}}
                @if($tab === 'rapprochement')
                    <form method="GET" class="ui-card">
                        <input type="hidden" name="tab" value="rapprochement">
                        <div class="ui-filter">
                            <label class="ui-field" style="min-width:130px"><span>Année en cours</span>
                                <select name="annee" class="ui-select">@foreach($years as $y)<option value="{{ $y }}" {{ $annee === $y ? 'selected' : '' }}>{{ $y }}</option>@endforeach</select>
                            </label>
                            <label class="ui-field" style="min-width:110px"><span>Examen</span>
                                <select name="type_examen" class="ui-select"><option value="BEPC" {{ $type === 'BEPC' ? 'selected' : '' }}>BEPC</option><option value="CEPE" {{ $type === 'CEPE' ? 'selected' : '' }}>CEPE</option></select>
                            </label>
                            <label class="ui-field" style="min-width:140px"><span>Fichier importé de</span><input class="ui-input" name="annee_prev" value="{{ $anneePrev }}" placeholder="2024-2025"></label>
                            <button class="ui-btn" type="submit">Analyser</button>
                        </div>
                    </form>

                    @if(! isset($structure))
                        <div class="ui-note info">Indiquez l'année en cours et l'année du fichier importé, puis cliquez sur « Analyser ».</div>
                    @else
                        <div class="ui-note info">À <b>DREN et CISCO identiques</b>, un centre dont le nom diffère entre {{ $anneePrev }} et {{ $annee }} n'est pas comparé. Associez-le ici : le nom du fichier importé est alors aligné sur celui de la saisie (les référentiels ne sont pas modifiés).</div>

                        @php $nothing = $structure['drens'] === [] && $structure['ciscos'] === [] && $centreIssuesTotal === 0; @endphp
                        @if($nothing)
                            <div class="ui-note ok">Tous les noms correspondent : la comparaison centre par centre est complète. 🎉</div>
                        @else
                            <form method="POST" action="{{ route('reports.previous.match.apply') }}" class="ui-card">
                                @csrf
                                <input type="hidden" name="action" value="auto">
                                <input type="hidden" name="annee" value="{{ $annee }}"><input type="hidden" name="annee_prev" value="{{ $anneePrev }}"><input type="hidden" name="type_examen" value="{{ $type }}">
                                <div class="ui-card-b pad ui-row">
                                    <span>Corriger d'un coup toutes les suggestions dont la ressemblance est d'au moins</span>
                                    <input class="ui-input" style="width:80px" type="number" name="threshold" min="50" max="100" value="{{ (int) $autoThreshold }}"> %
                                    <button class="ui-btn accent" type="submit">Appliquer les suggestions sûres</button>
                                </div>
                            </form>
                        @endif

                        @if($structure['drens'] !== [])
                            <div class="ui-card">
                                <div class="ui-card-h"><h2>DREN du fichier introuvables ({{ count($structure['drens']) }})</h2></div>
                                <div class="ui-table-wrap"><table class="ui-table">
                                    <thead><tr><th>Nom dans le fichier</th><th class="num">Centres</th><th class="num">Candidats</th><th>Corriger en</th></tr></thead>
                                    <tbody>
                                    @foreach($structure['drens'] as $issue)
                                        <tr>
                                            <td class="strong">{{ $issue['from'] }}</td>
                                            <td class="num">{{ $issue['centres'] }}</td>
                                            <td class="num">{{ number_format($issue['candidats'], 0, ',', ' ') }}</td>
                                            <td>
                                                <form method="POST" action="{{ route('reports.previous.match.apply') }}" class="pv-inline">
                                                    @csrf
                                                    <input type="hidden" name="action" value="dren"><input type="hidden" name="annee" value="{{ $annee }}"><input type="hidden" name="annee_prev" value="{{ $anneePrev }}"><input type="hidden" name="type_examen" value="{{ $type }}"><input type="hidden" name="from" value="{{ $issue['from'] }}">
                                                    <select name="to" class="ui-select" required>
                                                        @foreach($issue['suggestions'] as $s)<option value="{{ $s['label'] }}">{{ $s['label'] }} ({{ number_format($s['score'], 0) }} %)</option>@endforeach
                                                        <optgroup label="Autres DREN">@foreach($drens as $nom)<option value="{{ $nom }}">{{ $nom }}</option>@endforeach</optgroup>
                                                    </select>
                                                    <button class="ui-btn accent sm" type="submit">Corriger</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table></div>
                            </div>
                        @endif

                        @if($structure['ciscos'] !== [])
                            <div class="ui-card">
                                <div class="ui-card-h"><h2>CISCO du fichier introuvables dans leur DREN ({{ count($structure['ciscos']) }})</h2></div>
                                <div class="ui-table-wrap"><table class="ui-table">
                                    <thead><tr><th>DREN</th><th>Nom dans le fichier</th><th class="num">Centres</th><th class="num">Candidats</th><th>Corriger en</th></tr></thead>
                                    <tbody>
                                    @foreach($structure['ciscos'] as $issue)
                                        <tr>
                                            <td>{{ $issue['dren'] }}</td>
                                            <td class="strong">{{ $issue['from'] }}</td>
                                            <td class="num">{{ $issue['centres'] }}</td>
                                            <td class="num">{{ number_format($issue['candidats'], 0, ',', ' ') }}</td>
                                            <td>
                                                @if($issue['suggestions'] === [])
                                                    <span class="ui-muted ui-sm">Aucune CISCO ressemblante dans cette DREN</span>
                                                @else
                                                    <form method="POST" action="{{ route('reports.previous.match.apply') }}" class="pv-inline">
                                                        @csrf
                                                        <input type="hidden" name="action" value="cisco"><input type="hidden" name="annee" value="{{ $annee }}"><input type="hidden" name="annee_prev" value="{{ $anneePrev }}"><input type="hidden" name="type_examen" value="{{ $type }}"><input type="hidden" name="dren" value="{{ $issue['dren'] }}"><input type="hidden" name="from" value="{{ $issue['from'] }}">
                                                        <select name="to" class="ui-select">@foreach($issue['suggestions'] as $s)<option value="{{ $s['label'] }}">{{ $s['label'] }} ({{ number_format($s['score'], 0) }} %)</option>@endforeach</select>
                                                        <button class="ui-btn accent sm" type="submit">Corriger</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table></div>
                            </div>
                        @endif

                        @if($centreIssuesTotal > 0)
                            <div class="ui-card">
                                <div class="ui-card-h">
                                    <div><h2>Centres de {{ $anneePrev }} non retrouvés en {{ $annee }} ({{ number_format($centreIssuesTotal, 0, ',', ' ') }})</h2>
                                    <small>{{ $centreIssuesTotal > count($centreIssues) ? 'Les '.count($centreIssues).' plus faciles à rapprocher sont affichés. Traitez-les puis recommencez.' : 'Liste complète.' }} Un centre sans suggestion a peut-être réellement disparu.</small></div>
                                </div>
                                <div class="ui-table-wrap"><table class="ui-table">
                                    <thead><tr><th>CISCO</th><th>Centre dans le fichier</th><th class="num">Salles</th><th class="num">Cand.</th><th>Associer au centre actuel</th></tr></thead>
                                    <tbody>
                                    @foreach($centreIssues as $issue)
                                        <tr>
                                            <td>{{ $issue['cisco'] }}<span class="sub">{{ $issue['dren'] }}</span></td>
                                            <td class="strong">{{ $issue['ce'] }}<span class="sub">{{ $issue['cc'] !== '' ? 'Correction : '.$issue['cc'] : '' }}</span></td>
                                            <td class="num">{{ $issue['salles'] }}</td>
                                            <td class="num">{{ number_format($issue['candidats'], 0, ',', ' ') }}</td>
                                            <td>
                                                @if($issue['suggestions'] === [])
                                                    <span class="ui-muted ui-sm">{{ $issue['pool'] > 0 ? 'Aucun nom ressemblant ('.$issue['pool'].' centre(s) non rapprochés dans la CISCO)' : 'Aucun centre non rapproché dans cette CISCO' }}</span>
                                                @else
                                                    <form method="POST" action="{{ route('reports.previous.match.apply') }}" class="pv-inline">
                                                        @csrf
                                                        <input type="hidden" name="action" value="centre"><input type="hidden" name="annee" value="{{ $annee }}"><input type="hidden" name="annee_prev" value="{{ $anneePrev }}"><input type="hidden" name="type_examen" value="{{ $type }}"><input type="hidden" name="row_id" value="{{ $issue['row_id'] }}">
                                                        <select name="centre_id" class="ui-select">@foreach($issue['suggestions'] as $s)<option value="{{ $s['id'] }}">{{ $s['label'] }} — {{ number_format($s['score'], 0) }} %</option>@endforeach</select>
                                                        <span class="pv-score {{ $scoreClass($issue['suggestions'][0]['score']) }}">{{ number_format($issue['suggestions'][0]['score'], 0) }} %</span>
                                                        <button class="ui-btn accent sm" type="submit">Associer</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table></div>
                            </div>
                        @endif
                    @endif
                @endif

                {{-- ================= SEXE ================= --}}
                @if($tab === 'sexe')
                    <div class="ui-card">
                        <div class="ui-card-h"><div><h2>Candidats par sexe</h2><small>Le sexe n'est pas saisi dans la répartition : renseignez-le ici, par DREN ou au niveau national, pour alimenter « Statistiques par sexe ».</small></div></div>
                        <form method="POST" action="{{ route('reports.previous.sex.store') }}">
                            @csrf
                            <div class="pv-form">
                                <label class="ui-field" style="min-width:130px"><span>Année scolaire</span><input class="ui-input" name="annee" required maxlength="9" value="{{ $annee }}"></label>
                                <label class="ui-field" style="min-width:110px"><span>Examen</span>
                                    <select class="ui-select" name="type_examen"><option value="BEPC" {{ $type === 'BEPC' ? 'selected' : '' }}>BEPC</option><option value="CEPE" {{ $type === 'CEPE' ? 'selected' : '' }}>CEPE</option></select>
                                </label>
                                <label class="ui-field" style="min-width:220px"><span>DREN (vide = national)</span>
                                    <select class="ui-select" name="dren"><option value="">— National —</option>@foreach($drens as $nom)<option value="{{ $nom }}">{{ $nom }}</option>@endforeach</select>
                                </label>
                                <label class="ui-field"><span>Garçons</span><input class="ui-input" type="number" min="0" name="garcons"></label>
                                <label class="ui-field"><span>Filles</span><input class="ui-input" type="number" min="0" name="filles"></label>
                                <button class="ui-btn accent" type="submit">Enregistrer</button>
                            </div>
                            <div style="padding:0 18px 16px">
                                <label class="ui-field"><span>Ou collez plusieurs lignes depuis Excel : « DREN ; garçons ; filles » (une DREN par ligne, « National » pour le total)</span>
                                    <textarea class="pv-textarea" name="bulk" placeholder="ANALAMANGA;12450;13100&#10;ATSIMO ANDREFANA;5300;5980"></textarea>
                                </label>
                                <p class="ui-muted ui-sm" style="margin:6px 0 0">Si vous collez des lignes, elles remplacent la saisie unitaire ci-dessus (année et examen restent ceux du formulaire).</p>
                            </div>
                        </form>
                    </div>

                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Données enregistrées</h2></div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead><tr><th>Année</th><th>Examen</th><th>DREN</th><th class="num">Garçons</th><th class="num">Filles</th><th class="num">% filles</th><th></th></tr></thead>
                                <tbody>
                                @forelse($sexRows as $row)
                                    @php $tot = $row->garcons + $row->filles; @endphp
                                    <tr>
                                        <td class="strong">{{ $row->annee }}</td>
                                        <td><span class="ui-badge {{ $row->type_examen === 'CEPE' ? 'violet' : 'blue' }}">{{ $row->type_examen }}</span></td>
                                        <td>{{ $row->dren !== '' ? $row->dren : 'National' }}</td>
                                        <td class="num">{{ number_format($row->garcons, 0, ',', ' ') }}</td>
                                        <td class="num">{{ number_format($row->filles, 0, ',', ' ') }}</td>
                                        <td class="num">{{ $tot > 0 ? number_format($row->filles / $tot * 100, 1, ',', ' ').' %' : '—' }}</td>
                                        <td>
                                            <form method="POST" action="{{ route('reports.previous.sex.destroy', $row->id) }}" onsubmit="return confirm('Supprimer cette ligne ?');">
                                                @csrf @method('DELETE')
                                                <button class="ui-btn danger sm" type="submit">Supprimer</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="ui-empty">Aucune donnée par sexe.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
        </main>
    </div>
</div>
<script>
    (function () {
        const add = document.getElementById('addHand');
        if (!add) { return; }
        add.addEventListener('click', function () {
            const row = document.createElement('div');
            row.className = 'pv-hand-row';
            row.innerHTML = '<input class="ui-input" name="handicap_label[]" placeholder="Autre type"><input class="ui-input" type="number" min="0" name="handicap_count[]" placeholder="Nombre">';
            add.parentNode.parentNode.insertBefore(row, add.parentNode);
        });
    })();
</script>
</body>
</html>

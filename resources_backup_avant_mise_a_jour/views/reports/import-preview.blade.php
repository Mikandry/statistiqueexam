<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aperçu de l'import</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .ip-map { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; padding: 14px 18px; }
        .ip-req { color: var(--ui-red); }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $required = ['dren', 'cisco', 'centre_ecrit', 'total_candidats'];
    $langRoles = ['anglais', 'espagnol', 'allemand', 'option_b'];
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <div class="ui-crumb"><a href="{{ route('reports.previous.index', ['tab' => 'import']) }}">Données de comparaison</a> › Import</div>
                        <h1 class="ui-title">Vérifier avant d'importer — {{ $type }} {{ $annee }}</h1>
                        <p class="ui-sub">Feuille lue : « {{ $sheet }} ». Contrôlez l'association des colonnes, corrigez-la si besoin, puis importez.</p>
                    </div>
                </div>

                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                <div class="ui-grid c4 keep2">
                    <div class="ui-kpi accent"><div class="l">Centres valides</div><div class="v">{{ number_format($validCount, 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi blue"><div class="l">Candidats</div><div class="v">{{ number_format($candidats, 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi violet"><div class="l">Salles</div><div class="v">{{ number_format($salles, 0, ',', ' ') }}</div></div>
                    <div class="ui-kpi {{ $errorCount > 0 ? 'amber' : 'slate' }}"><div class="l">Lignes ignorées</div><div class="v">{{ number_format($errorCount, 0, ',', ' ') }}</div></div>
                </div>
                @if($merged > 0)<div class="ui-note info">{{ $merged }} ligne(s) répétée(s) pour un même centre ont été additionnées (ex. une ligne par langue).</div>@endif

                <form method="GET" action="{{ route('reports.previous.import.preview', $token) }}" class="ui-card" id="ipForm">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}" disabled>
                    <input type="hidden" name="annee" value="{{ $annee }}">
                    <input type="hidden" name="type_examen" value="{{ $type }}">
                    <div class="ui-card-h">
                        <div><h2>Colonnes du fichier</h2><small>Les champs marqués <span class="ip-req">*</span> sont obligatoires.</small></div>
                        <label class="ui-field" style="min-width:210px"><span>Ligne d'en-têtes (0 = première ligne)</span>
                            <input class="ui-input" type="number" min="0" name="header_row" value="{{ $headerRow }}">
                        </label>
                    </div>
                    <div class="ip-map">
                        @foreach($roles as $role => $label)
                            <label class="ui-field"><span>{{ $label }} @if(in_array($role, $required, true))<span class="ip-req">*</span>@endif</span>
                                <select class="ui-select" name="mapping[{{ $role }}]">
                                    <option value="">{{ in_array($role, $langRoles, true) ? '— ignorer —' : '— non associée —' }}</option>
                                    @foreach($headers as $index => $header)
                                        <option value="{{ $index }}" {{ ($mapping[$role] ?? null) === $index ? 'selected' : '' }}>{{ chr(65 + ($index % 26)) }} · {{ $header !== '' ? $header : '(vide)' }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <div class="ui-card-b pad ui-row" style="border-top:1px solid var(--ui-line)">
                        <button class="ui-btn ghost" type="submit">Mettre à jour l'aperçu</button>
                        <span class="ui-spacer"></span>
                        @if($type === 'BEPC' && $hasLangs)
                            <label class="ui-check"><input type="checkbox" name="with_langs" value="1" checked> Importer aussi les langues (Anglais, Espagnol, Allemand, Option B)</label>
                        @elseif($type === 'BEPC')
                            <span class="ui-muted ui-sm">Aucune colonne de langue associée : seules les totaux seront importés.</span>
                        @endif
                        <button class="ui-btn accent" type="submit" formmethod="POST" formaction="{{ route('reports.previous.import.confirm', $token) }}"
                                onclick="this.form._token.disabled = false;" {{ $validCount === 0 ? 'disabled' : '' }}>Importer {{ number_format($validCount, 0, ',', ' ') }} centre(s)</button>
                    </div>
                </form>

                <div class="ui-card">
                    <div class="ui-card-h"><h2>Aperçu des premières lignes</h2></div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead><tr><th class="num">Ligne</th><th>DREN</th><th>CISCO</th><th>Centre de correction</th><th>Centre d'écrit</th><th class="num">Salles</th><th class="num">Candidats</th>@if($hasLangs)<th class="num">Ang.</th><th class="num">Esp.</th><th class="num">All.</th><th class="num">Opt. B</th>@endif</tr></thead>
                            <tbody>
                            @forelse($sample as $row)
                                <tr>
                                    <td class="num">{{ $row['line'] }}</td>
                                    <td>{{ $row['dren'] }}</td><td>{{ $row['cisco'] }}</td><td>{{ $row['centre_correction'] !== '' ? $row['centre_correction'] : '—' }}</td><td class="strong">{{ $row['centre_ecrit'] }}</td>
                                    <td class="num">{{ $row['total_salles'] }}</td><td class="num strong">{{ number_format($row['total_candidats'], 0, ',', ' ') }}</td>
                                    @if($hasLangs)<td class="num">{{ $row['anglais'] ?? '—' }}</td><td class="num">{{ $row['espagnol'] ?? '—' }}</td><td class="num">{{ $row['allemand'] ?? '—' }}</td><td class="num">{{ $row['option_b'] ?? '—' }}</td>@endif
                                </tr>
                            @empty
                                <tr><td colspan="11" class="ui-empty">Aucune ligne valide : vérifiez la ligne d'en-têtes et les colonnes ci-dessus.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                @if($errorCount > 0)
                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Lignes ignorées ({{ $errorCount }})</h2><small>Les 40 premières</small></div>
                        <div class="ui-card-b pad ui-sm">
                            @foreach($rowErrors as $message)<div>{{ $message }}</div>@endforeach
                        </div>
                    </div>
                @endif
            </div>
        </main>
    </div>
</div>
</body>
</html>

<!DOCTYPE html>
<html lang="fr" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Service de l'Organisation des Examens - Saisie</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')

    <style>
        body { font-family: var(--app-font-sans); }
        .glass-panel { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(12px); border: 1px solid rgba(226, 232, 240, 0.6); }
        .input-focus-ring:focus { border-color: #6366f1; ring: 4px; ring-color: rgba(99, 102, 241, 0.1); outline: none; }
        .sticky-col { position: sticky; left: 0; z-index: 10; background-color: white; border-right: 2px solid #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar { height: 8px; width: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    </style>
</head>

<body class="h-full antialiased text-slate-900 bg-[radial-gradient(at_top_right,_var(--tw-gradient-stops))] from-indigo-50 via-slate-50 to-slate-100">

<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1 space-y-6">
            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl shadow-slate-200/50">
                <div class="border-b border-slate-100 bg-white px-6 py-8 md:px-10">
                    <div class="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
                        <div class="space-y-2">
                            <div class="inline-flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1 text-xs font-bold uppercase tracking-wider text-indigo-600">
                                <span class="relative flex h-2 w-2">
                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-indigo-400 opacity-75"></span>
                                    <span class="relative inline-flex h-2 w-2 rounded-full bg-indigo-500"></span>
                                </span>
                                Module de Saisie
                            </div>
                            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 md:text-4xl">
                                Répartition <span class="text-indigo-600">{{ old('type_examen', $typeExamen) }}</span>
                            </h1>
                            <p class="text-slate-500 font-medium italic">Configuration hiérarchique et saisie par salle d'examen.</p>
                        </div>
                        
                        <div class="flex flex-wrap gap-3">
                            <a class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 shadow-sm transition-all hover:bg-slate-50 hover:border-slate-300" href="{{ route('repartition.dashboard') }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="mr-2 h-4 w-4 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                                Dashboard
                            </a>
                            <a class="inline-flex items-center justify-center rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white shadow-lg shadow-slate-200 transition-all hover:bg-slate-800" href="{{ route('repartition.livre.preview') }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="mr-2 h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" /></svg>
                                Aperçu Livre
                            </a>
                            <a href="{{ route('home') }}" class="text-gray-700 hover:text-blue-600 font-medium flex items-center gap-1">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            Accueil / Espaces
                        </a>
                        </div>
                    </div>
                </div>

                <div class="p-6 md:p-10">
                    @php
                        $stickyTypeExamen = old('type_examen', $stickyContext['type_examen'] ?? $typeExamen);
                        $stickyDrenId = old('dren_id', $stickyContext['dren_id'] ?? '');
                        $stickyCiscoId = old('cisco_id', $stickyContext['cisco_id'] ?? '');
                        $stickyCentreCorrectionId = old('centre_correction_id', $stickyContext['centre_correction_id'] ?? '');
                        $stickyAnnee = old('annee', $stickyContext['annee'] ?? '');
                        $stickyAxeDispatching = old('axe_dispatching', $stickyContext['axe_dispatching'] ?? '');
                        $stickyPointLargage = old('point_largage', $stickyContext['point_largage'] ?? '');
                        $stickyPointLargageOther = old('point_largage_other', $stickyContext['point_largage_other'] ?? '');
                    @endphp
                    @if(session('status'))
                        <div class="mb-8 flex items-center gap-3 rounded-2xl bg-emerald-50 p-4 text-emerald-800 border border-emerald-100">
                            <i class="fas fa-check-circle text-lg"></i>
                            <span class="font-bold">{{ session('status') }}</span>
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="mb-8 rounded-2xl bg-rose-50 p-5 text-rose-800 border border-rose-100">
                            <div class="flex items-center gap-3 mb-2 font-bold uppercase tracking-widest text-xs">
                                <i class="fas fa-exclamation-triangle"></i> Erreurs détectées
                            </div>
                            <ul class="list-inside list-disc text-sm font-medium space-y-1">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mb-10 rounded-2xl border border-slate-200 bg-slate-50/50 p-6">
                        <div class="mb-4 flex items-center justify-between">
                            <h2 class="text-xs font-black uppercase tracking-widest text-slate-400">Paramètres du canevas</h2>
                        </div>
                        <form method="GET" action="{{ route('bepc.repartition.create') }}" class="grid grid-cols-1 gap-6 md:grid-cols-3">
                            <input type="hidden" name="generated" value="1">
                            <div class="space-y-2">
                                <label class="text-sm font-bold text-slate-700 ml-1">Examen cible</label>
                                <select name="type_examen" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 shadow-sm transition-all focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 outline-none">
                                    <option value="BEPC" {{ $stickyTypeExamen === 'BEPC' ? 'selected' : '' }}>BEPC</option>
                                    <option value="CEPE" {{ $stickyTypeExamen === 'CEPE' ? 'selected' : '' }}>CEPE</option>
                                </select>
                            </div>
                            <div class="space-y-2">
                                <label class="text-sm font-bold text-slate-700 ml-1">Capacité (Salles)</label>
                                <input type="number" name="nombre_salles" min="1" max="50" value="{{ old('nombre_salles', $nombreSalles) }}" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold shadow-sm transition-all focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 outline-none">
                            </div>
                            <div class="flex items-end">
                                <button class="w-full rounded-xl bg-white border border-slate-200 py-3 text-sm font-black uppercase tracking-widest text-slate-600 shadow-sm transition-all hover:bg-slate-100 hover:border-slate-300 active:scale-95" type="submit">
                                    Générer le canevas
                                </button>
                            </div>
                        </form>
                    </div>

                    <form method="POST" action="{{ route('bepc.repartition.store') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="nombre_salles" value="{{ $nombreSalles }}">
                        <input type="hidden" name="type_examen" value="{{ $stickyTypeExamen }}">
                        {{-- Import d'un canevas Excel / CSV --}}
{{-- <div class="ui-card" style="margin-bottom:24px">
    <div class="ui-card-h">
        <div>
            <h2>Importer un canevas (Excel ou CSV)</h2>
            <small>
                {{ $stickyTypeExamen === 'CEPE' ? 'Candidats par salle.' : 'Effectifs par salle'.(($inscriptionEnabled ?? false) ? ' et par programme (PS / PE, options, langues).' : '.') }}
                Une salle indisponible : écrivez « indisponible » dans la remarque. Choisissez d'abord le centre ci-dessous, ou laissez les noms dans le canevas pour importer plusieurs centres.
            </small>
        </div>
        <div class="ui-row">
            <a class="ui-btn ghost sm" href="{{ route('bepc.repartition.import.template', ['type_examen' => $stickyTypeExamen, 'mode' => 'wide', 'salles' => $nombreSalles]) }}">Modèle : un centre</a>
            <a class="ui-btn ghost sm" href="{{ route('bepc.repartition.import.template', ['type_examen' => $stickyTypeExamen, 'mode' => 'multi', 'salles' => $nombreSalles]) }}">Modèle : plusieurs centres</a>
        </div>
    </div>
    <div class="ui-card-b pad ui-row">
        <input class="ui-input" type="file" name="import_file" accept=".xlsx,.xls,.ods,.csv,.txt" style="max-width:420px; padding-top:8px">
        <button class="ui-btn accent" type="submit" formaction="{{ route('bepc.repartition.import', ['type_examen' => $stickyTypeExamen]) }}" formnovalidate>Importer le canevas</button>
    </div>
    @if($errors->has('import_file'))<div class="ui-note err" style="margin:0 24px 20px">{{ $errors->first('import_file') }}</div>@endif
    @if(session('import_warnings'))
        <div class="ui-note warn" style="margin:0 24px 20px">@foreach(session('import_warnings') as $w)<div>{{ $w }}</div>@endforeach</div>
    @endif
</div> --}}
            @php
    $pendingImports = [];
    try {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        foreach ($disk->files('saisie-imports') as $file) {
            if (! str_ends_with($file, '.json')) { continue; }
            $data = json_decode((string) $disk->get($file), true);
            if (! is_array($data)) { continue; }
            $left = collect($data['blocks'] ?? [])->filter(fn ($b) => empty($b['done']))->count();
            if ($left === 0) { continue; }
            $pendingImports[] = [
                'token' => basename($file, '.json'),
                'type' => $data['type'] ?? '',
                'left' => $left,
                'date' => \Illuminate\Support\Carbon::createFromTimestamp($disk->lastModified($file))->format('d/m/Y H:i'),
            ];
        }
    } catch (\Throwable $e) {
        $pendingImports = [];
    }
@endphp

{{-- Import d'un canevas Excel / CSV --}}
<div class="ui-card" style="margin-bottom:24px">
    <div class="ui-card-h">
        <div>
            <h2>Importer un canevas (Excel ou CSV)</h2>
            <small>
                {{ $stickyTypeExamen === 'CEPE' ? 'Candidats par salle.' : 'Effectifs par salle'.(($inscriptionEnabled ?? false) ? ' et par programme (PS / PE, options, langues).' : '.') }}
                Une salle indisponible : écrivez « indisponible » dans la remarque. Choisissez d'abord le centre ci-dessous, ou laissez les noms dans le canevas pour importer plusieurs centres.
            </small>
        </div>
        <div class="ui-row">
            <a class="ui-btn ghost sm" href="{{ route('bepc.repartition.import.template', ['type_examen' => $stickyTypeExamen, 'mode' => 'wide', 'salles' => $nombreSalles]) }}">Modèle : un centre</a>
            <a class="ui-btn ghost sm" href="{{ route('bepc.repartition.import.template', ['type_examen' => $stickyTypeExamen, 'mode' => 'multi', 'salles' => $nombreSalles]) }}">Modèle : plusieurs centres</a>
        </div>
    </div>
    <div class="ui-card-b pad ui-row">
        <input class="ui-input" type="file" name="import_file" accept=".xlsx,.xls,.ods,.csv,.txt" style="max-width:420px; padding-top:8px">
        <button class="ui-btn accent" type="submit" formaction="{{ route('bepc.repartition.import', ['type_examen' => $stickyTypeExamen]) }}" formnovalidate>Importer le canevas</button>
    </div>

    @if(count($pendingImports) > 0)
        <div class="ui-note warn" style="margin:0 24px 20px">
            <b>Imports en attente de confirmation</b> (ressemblances à valider, centres à ajouter) :
            @foreach($pendingImports as $pi)
                <div><a href="{{ route('bepc.repartition.import.preview', $pi['token']) }}"><b>Reprendre l'import {{ $pi['type'] }}</b></a> — {{ $pi['left'] }} centre(s) restant(s), envoyé le {{ $pi['date'] }}</div>
            @endforeach
        </div>
    @endif
    @if($errors->has('import_file'))<div class="ui-note err" style="margin:0 24px 20px">{{ $errors->first('import_file') }}</div>@endif
    @if(session('import_done'))<div class="ui-note ok" style="margin:0 24px 20px">@foreach(session('import_done') as $d)<div>✓ {{ $d }}</div>@endforeach</div>@endif
    @if(session('import_warnings'))
        <div class="ui-note warn" style="margin:0 24px 20px">@foreach(session('import_warnings') as $w)<div>{{ $w }}</div>@endforeach</div>
    @endif
</div>

                        <div class="mb-10 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 class="mb-6 text-sm font-black uppercase tracking-widest text-slate-400 pb-4 border-b border-slate-100">
                                <i class="fas fa-sitemap mr-2"></i> Localisation & Contexte
                            </h2>
                            <div class="grid grid-cols-1 gap-6 md:grid-cols-4">
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700">DREN</label>
                                    <select id="dren_id" name="dren_id" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold focus:bg-white transition-all outline-none focus:ring-4 focus:ring-indigo-500/10">
                                        <option value="">Sélectionner</option>
                                        @foreach($drens as $dren)
                                            <option value="{{ $dren->id }}" {{ (string) $stickyDrenId === (string) $dren->id ? 'selected' : '' }}>{{ $dren->nom }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700">CISCO</label>
                                    <select id="cisco_id" name="cisco_id" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold focus:bg-white transition-all outline-none">
                                        <option value="">Sélectionner</option>
                                    </select>
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700">Centre de Correction</label>
                                    <select id="centre_correction_id" name="centre_correction_id" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold focus:bg-white transition-all outline-none">
                                        <option value="">Sélectionner</option>
                                    </select>
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700">Centre d'écrit</label>
                                    <select id="centre_ecrit_id" name="centre_ecrit_id" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold focus:bg-white transition-all outline-none">
                                        <option value="">Sélectionner</option>
                                    </select>
                                </div>
                                
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between gap-3">
                                        <label class="text-sm font-bold text-slate-700">Axe de Dispatching</label>
                                        @if(auth()->user()?->isAdmin())
                                            <a href="{{ route('admin.references.index') }}#zone-dispatching-referentiels" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50">Ajouter / modifier</a>
                                        @endif
                                    </div>
                                    <select id="axe_dispatching" name="axe_dispatching" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold outline-none focus:ring-4 focus:ring-indigo-500/10">
                                        <option value="">Sélectionner</option>
                                        @foreach($dispatchingAxes as $axe)
                                            <option value="{{ $axe }}" {{ $stickyAxeDispatching === $axe ? 'selected' : '' }}>{{ $axe }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between gap-3">
                                        <label class="text-sm font-bold text-slate-700">Point de largage</label>
                                        @if(auth()->user()?->isAdmin())
                                            <a href="{{ route('admin.references.index') }}#zone-dispatching-referentiels" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50">Ajouter / modifier</a>
                                        @endif
                                    </div>
                                    <select id="point_largage" name="point_largage" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold outline-none focus:ring-4 focus:ring-indigo-500/10">
                                        <option value="">Sélectionner</option>
                                    </select>
                                    <input id="point_largage_other" type="text" name="point_largage_other" value="{{ $stickyPointLargageOther }}" placeholder="Préciser le point de largage" class="hidden w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold outline-none focus:ring-4 focus:ring-indigo-500/10">
                                    <p id="point_largage_help" class="text-xs font-medium text-slate-500">
                                        CEPE: le point de largage reprend automatiquement la CISCO. BEPC: vous pouvez choisir n'importe quelle CISCO, un point défini par l'admin, ou saisir un autre point.
                                    </p>
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700">Année scolaire</label>
                                    <input id="annee" type="text" name="annee" placeholder="2025-2026" value="{{ $stickyAnnee }}" required class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold outline-none">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700 italic text-slate-400">Saisisseur : {{ auth()->user()->name }}</label>
                                    <input id="salles_inutilisables" type="text" name="salles_inutilisables" placeholder="Salles à ignorer (ex: 4, 9)" value="{{ old('salles_inutilisables') }}" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold outline-none">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-bold text-slate-700">Candidats à besoins spécifiques</label>
                                    <textarea name="candidats_specifiques" placeholder="Salle, Type Handicap" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold outline-none"></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="mb-10 rounded-3xl border border-slate-200 bg-white shadow-xl overflow-hidden">
                            <div class="bg-indigo-600 px-8 py-5 flex items-center justify-between">
                                <h3 class="font-black uppercase tracking-widest text-white text-xs">Canevas des Effectifs</h3>
                                <span class="text-[10px] font-bold text-indigo-100 uppercase">Utilisez TAB pour naviguer rapidement</span>
                            </div>
                            <div class="overflow-x-auto custom-scrollbar">
                                <table class="w-full border-collapse">
                                    <thead>
                                        <tr class="bg-slate-50">
                                            <th class="sticky-col px-6 py-5 text-left text-[10px] font-black uppercase tracking-widest text-slate-400">Catégorie / Langue</th>
                                            @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                <th class="px-4 py-5 text-center text-[10px] font-black uppercase tracking-widest text-slate-400 border-l border-slate-100 min-w-[100px]">Salle {{ $salle }}</th>
                                            @endfor
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @if($stickyTypeExamen === 'BEPC')
                                            @if(($inscriptionEnabled ?? false) && count($inscriptionGroups ?? []) > 0)
                                                @foreach($inscriptionGroups as $group)
                                                    <tr class="bg-slate-100">
                                                        <td colspan="{{ $nombreSalles + 1 }}" class="sticky-col px-6 py-2 text-[11px] font-black uppercase tracking-widest text-indigo-700">{{ $group['title'] }}</td>
                                                    </tr>
                                                    @foreach($group['items'] as $item)
                                                        <tr class="hover:bg-indigo-50/30 transition-colors">
                                                            <td class="sticky-col px-6 py-3 font-bold text-slate-700 text-sm whitespace-nowrap">
                                                                @if($item['option'] !== '')<span class="mr-2 rounded-md bg-indigo-100 px-2 py-0.5 text-[10px] font-black uppercase text-indigo-700">Option {{ $item['option'] }}</span>@endif
                                                                {{ $item['label'] }}
                                                            </td>
                                                            @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                                <td class="px-3 py-2 border-l border-slate-50"><input type="number" min="0" name="categories[{{ $salle }}][{{ $item['code'] }}]" value="{{ old('categories.'.$salle.'.'.$item['code'], 0) }}" data-cat-salle="{{ $salle }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-center text-sm font-bold shadow-sm input-focus-ring input-effectif"></td>
                                                            @endfor
                                                        </tr>
                                                    @endforeach
                                                @endforeach
                                                <tr class="bg-indigo-50/60">
                                                    <td class="sticky-col px-6 py-4 font-black text-indigo-800 text-sm whitespace-nowrap">Total candidats <span class="text-[10px] font-bold uppercase text-indigo-400">(calculé)</span></td>
                                                    @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                        <td class="px-3 py-3 border-l border-slate-50"><input type="number" name="effectifs[{{ $salle }}]" value="{{ old("effectifs.$salle", 0) }}" readonly tabindex="-1" data-total-salle="{{ $salle }}" class="w-full rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-center text-sm font-black text-indigo-800 shadow-sm"></td>
                                                    @endfor
                                                </tr>
                                            @else
                                            <tr class="hover:bg-indigo-50/30 transition-colors">
                                                <td class="sticky-col px-6 py-4 font-black text-slate-700 text-sm whitespace-nowrap">Total candidats</td>
                                                @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                    <td class="px-3 py-3 border-l border-slate-50"><input type="number" min="0" name="effectifs[{{ $salle }}]" value="{{ old("effectifs.$salle", 0) }}" required data-salle="{{ $salle }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-center text-sm font-bold shadow-sm input-focus-ring input-effectif"></td>
                                                @endfor
                                            </tr>
                                            @endif
                                            <tr class="hover:bg-indigo-50/30 transition-colors">
                                                <td class="sticky-col px-6 py-4 font-black text-amber-700 text-sm whitespace-nowrap">Candidats étrangers</td>
                                                @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                    <td class="px-3 py-3 border-l border-slate-50">
                                                            <input type="number" min="0" name="foreign_effectifs[{{ $salle }}]" value="{{ old("foreign_effectifs.$salle", 0) }}" data-salle="{{ $salle }}" class="w-full rounded-lg border border-amber-200 bg-white px-3 py-2 text-center text-sm font-bold shadow-sm input-focus-ring input-effectif">
                                                    </td>
                                                @endfor
                                            </tr>
                                        @else
                                            <tr class="hover:bg-indigo-50/30 transition-colors">
                                                <td class="sticky-col px-6 py-8 font-black text-indigo-600 text-sm whitespace-nowrap uppercase tracking-wider">Total CEPE</td>
                                                @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                    <td class="px-3 py-3 border-l border-slate-50">
                                                        <input type="number" min="0" name="effectifs_total[{{ $salle }}]" value="{{ old("effectifs_total.$salle", 0) }}" required data-salle="{{ $salle }}" class="w-full rounded-xl border border-indigo-100 bg-white px-3 py-4 text-center text-lg font-black text-indigo-600 shadow-sm input-focus-ring input-effectif">
                                                    </td>
                                                @endfor
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        @if($stickyTypeExamen === 'BEPC')
                            <section class="mb-10 rounded-2xl border border-purple-200 bg-purple-50/50 p-6">
                                <h3 class="text-sm font-black uppercase tracking-widest text-purple-800">Inaptes à l’EPS — épreuve écrite</h3>
                                <p class="mt-1 text-sm text-purple-700">Renseignez une ou deux salles d’accueil pour l’épreuve écrite. Le total des inaptes peut dépasser l’effectif de chaque salle, mais ne doit pas dépasser le total des candidats du centre.</p>
                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    @for($slot = 0; $slot < 2; $slot++)
                                        <div class="grid grid-cols-2 gap-3 rounded-xl border border-purple-100 bg-white p-4">
                                            <label class="text-xs font-bold text-slate-600">Salle
                                                <select name="eps_inapt_salles[{{ $slot }}][numero_salle]" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2">
                                                    <option value="">Aucune</option>
                                                    @for($salle = 1; $salle <= $nombreSalles; $salle++)
                                                        @if(!in_array($salle, $sallesInutilisables ?? [], true))
                                                            <option value="{{ $salle }}" {{ (string) old("eps_inapt_salles.$slot.numero_salle") === (string) $salle ? 'selected' : '' }}>Salle {{ $salle }}</option>
                                                        @endif
                                                    @endfor
                                                </select>
                                            </label>
                                            <label class="text-xs font-bold text-slate-600">Nombre d’inaptes
                                                <input type="number" min="0" name="eps_inapt_salles[{{ $slot }}][effectif]" value="{{ old("eps_inapt_salles.$slot.effectif", 0) }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-center">
                                            </label>
                                        </div>
                                    @endfor
                                </div>
                            </section>
                        @endif

                        <div class="flex justify-end pt-6 border-t border-slate-200">
                            <button id="save-button" class="group relative inline-flex items-center gap-3 overflow-hidden rounded-2xl bg-slate-300 px-10 py-5 text-sm font-black uppercase tracking-widest text-slate-500 shadow-xl transition-all disabled:cursor-not-allowed" type="submit" disabled>
                                <span class="relative z-10 flex items-center gap-2">
                                    <i class="fas fa-save group-hover:animate-bounce"></i>
                                    Enregistrer la saisie
                                </span>
                                <div class="absolute inset-0 z-0 bg-gradient-to-r from-indigo-600 to-indigo-700 opacity-0 transition-opacity group-enabled:opacity-100"></div>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<div id="selectionToast" class="fixed bottom-6 right-6 z-50 hidden rounded-2xl border border-indigo-200 bg-white/90 p-4 text-xs font-bold text-slate-700 shadow-2xl backdrop-blur-md"></div>

<div id="filterAlert" class="fixed right-4 top-24 z-50 w-80 translate-x-full rounded-2xl border border-amber-200 bg-amber-50 p-5 shadow-2xl transition-transform duration-500">
    <div class="flex gap-4">
        <i class="fas fa-map-marked-alt text-2xl text-amber-500"></i>
        <div>
            <h4 class="text-sm font-black text-amber-900 uppercase">Localisation Requise</h4>
            <p class="text-xs font-bold text-amber-700 mt-1">Veuillez compléter la hiérarchie DREN > CISCO > Correction > Écrit.</p>
        </div>
    </div>
</div>

<style>
    /* Triggered state */
    .show-alert { transform: translateX(0) !important; }
    
    /* Modern details styling */
    details summary::-webkit-details-marker { display:none; }
    
    @keyframes slideDown {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .animate-slideDown { animation: slideDown 0.4s ease-out forwards; }
</style>

<script>
    (function () {
        const ciscos = @json($ciscos);
        const centresCorrection = @json($centresCorrection);
        const centresEcrit = @json($centresEcrit);
        const dispatchingDropPoints = @json($dispatchingDropPoints);
        const typeExamen = @json($stickyTypeExamen);

        const drenSelect = document.getElementById('dren_id');
        const ciscoSelect = document.getElementById('cisco_id');
        const ccSelect = document.getElementById('centre_correction_id');
        const ceSelect = document.getElementById('centre_ecrit_id');
        const axeInput = document.getElementById('axe_dispatching');
        const pointSelect = document.getElementById('point_largage');
        const pointOtherInput = document.getElementById('point_largage_other');
        const saveButton = document.getElementById('save-button');
        const filterAlert = document.getElementById('filterAlert');

        const oldCisco = @json((string) $stickyCiscoId);
        const oldCc = @json((string) $stickyCentreCorrectionId);
        const oldCe = "{{ old('centre_ecrit_id') }}";
        const oldPoint = @json($stickyPointLargage);
        const oldPointOther = @json($stickyPointLargageOther);
        const allCiscoNames = [...new Set(ciscos
            .map((item) => String(item.nom || '').trim())
            .filter((value) => value !== ''))].sort((a, b) => a.localeCompare(b, 'fr', { sensitivity: 'base' }));

        if (!drenSelect || !ciscoSelect || !ccSelect || !ceSelect) {
            return;
        }

        function fillSelect(selectEl, items, placeholder, selectedValue) {
            selectEl.innerHTML = '';
            const first = document.createElement('option');
            first.value = '';
            first.textContent = placeholder;
            selectEl.appendChild(first);

            items.forEach((item) => {
                const option = document.createElement('option');
                option.value = String(item.id);
                option.textContent = item.nom;
                if (String(selectedValue || '') === String(item.id)) {
                    option.selected = true;
                }
                selectEl.appendChild(option);
            });
        }

        function refreshCisco(selectedCisco = '') {
            const drenId = drenSelect.value;
            const filtered = ciscos.filter((item) => String(item.dren_id) === String(drenId));
            fillSelect(ciscoSelect, filtered, 'Sélectionner', selectedCisco);
            if (!filtered.some((item) => String(item.id) === String(ciscoSelect.value))) {
                ciscoSelect.value = '';
            }
            refreshCentreCorrection('');
        }

        function refreshCentreCorrection(selectedCc = '') {
            const ciscoId = ciscoSelect.value;
            const filtered = centresCorrection.filter((item) => String(item.cisco_id) === String(ciscoId));
            fillSelect(ccSelect, filtered, 'Sélectionner', selectedCc);
            if (!filtered.some((item) => String(item.id) === String(ccSelect.value))) {
                ccSelect.value = '';
            }
            refreshCentreEcrit('');
        }

        function refreshCentreEcrit(selectedCe = '') {
            const ciscoId = ciscoSelect.value;
            const ccId = ccSelect.value;
            const filtered = centresEcrit.filter((item) =>
                String(item.cisco_id) === String(ciscoId) &&
                (String(ccId) === '' || String(item.centre_correction_id) === String(ccId))
            );
            fillSelect(ceSelect, filtered, 'Sélectionner', selectedCe);
            if (!filtered.some((item) => String(item.id) === String(ceSelect.value))) {
                ceSelect.value = '';
            }
        }

        function toggleOtherPointInput() {
            if (!pointSelect || !pointOtherInput) return;
            const showOther = typeExamen === 'BEPC' && pointSelect.value === '__other__';
            pointOtherInput.classList.toggle('hidden', !showOther);
            pointOtherInput.required = showOther;
            pointOtherInput.disabled = !showOther;
            if (!showOther && oldPointOther === '') {
                pointOtherInput.value = '';
            }
        }

        function refreshPointOptions(selectedValue = '') {
            if (!pointSelect) return;

            const ciscoLabel = ciscoSelect.options[ciscoSelect.selectedIndex]?.text || '';
            pointSelect.innerHTML = '';

            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Sélectionner';
            pointSelect.appendChild(placeholder);

            if (typeExamen === 'CEPE') {
                const option = document.createElement('option');
                option.value = ciscoLabel;
                option.textContent = ciscoLabel || 'CISCO sélectionnée';
                option.selected = true;
                pointSelect.appendChild(option);
                pointSelect.value = ciscoLabel;
                pointSelect.disabled = true;
                toggleOtherPointInput();
                return;
            }

            pointSelect.disabled = false;

            const bepcPointOptions = [];

            allCiscoNames.forEach((value) => {
                bepcPointOptions.push({
                    value,
                    label: value === ciscoLabel ? `CISCO actuelle: ${value}` : `CISCO: ${value}`,
                });
            });

            dispatchingDropPoints.forEach((value) => {
                const trimmedValue = String(value || '').trim();
                if (trimmedValue === '' || bepcPointOptions.some((option) => option.value === trimmedValue)) {
                    return;
                }

                bepcPointOptions.push({
                    value: trimmedValue,
                    label: `Point configuré: ${trimmedValue}`,
                });
            });

            bepcPointOptions.forEach(({ value, label }) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                pointSelect.appendChild(option);
            });

            const otherOption = document.createElement('option');
            otherOption.value = '__other__';
            otherOption.textContent = 'Autre...';
            pointSelect.appendChild(otherOption);

            if (selectedValue) {
                const exists = Array.from(pointSelect.options).some((option) => option.value === selectedValue);
                pointSelect.value = exists ? selectedValue : '__other__';
                if (!exists && pointOtherInput) {
                    pointOtherInput.value = selectedValue;
                }
            }

            toggleOtherPointInput();
        }

        function updateSaveState() {
            const complete = drenSelect.value && ciscoSelect.value && ccSelect.value && ceSelect.value;
            if (saveButton) {
                saveButton.disabled = !complete;
                if (complete) {
                    saveButton.classList.remove('bg-slate-300', 'text-slate-500');
                    saveButton.classList.add('bg-slate-900', 'text-white', 'hover:bg-slate-800');
                } else {
                    saveButton.classList.add('bg-slate-300', 'text-slate-500');
                    saveButton.classList.remove('bg-slate-900', 'text-white', 'hover:bg-slate-800');
                }
            }
            if (filterAlert) {
                filterAlert.classList.toggle('show-alert', !complete);
            }
        }


        drenSelect.addEventListener('change', () => { refreshCisco(''); updateSaveState(); });
        ciscoSelect.addEventListener('change', () => { refreshCentreCorrection(''); refreshPointOptions(''); updateSaveState(); });
        ccSelect.addEventListener('change', () => { refreshCentreEcrit(''); updateSaveState(); });
        ceSelect.addEventListener('change', updateSaveState);
        if (axeInput) {
            axeInput.addEventListener('change', () => refreshPointOptions(pointSelect ? pointSelect.value : ''));
        }
        if (pointSelect) {
            pointSelect.addEventListener('change', toggleOtherPointInput);
        }

        refreshCisco(oldCisco);
        if (oldCisco) {
            ciscoSelect.value = oldCisco;
            refreshCentreCorrection(oldCc);
        }
        if (oldCc) {
            ccSelect.value = oldCc;
            refreshCentreEcrit(oldCe);
        }
        if (oldCe) {
            ceSelect.value = oldCe;
        }
        refreshPointOptions(oldPoint);
        updateSaveState();

        // Saisie par programme : le total de chaque salle est la somme de ses catégories.
        function recomputeSalle(salle) {
            let sum = 0;
            document.querySelectorAll('input[data-cat-salle="' + salle + '"]').forEach((input) => {
                sum += parseInt(input.value || '0', 10) || 0;
            });
            const total = document.querySelector('input[data-total-salle="' + salle + '"]');
            if (total) { total.value = sum; }
        }
        document.querySelectorAll('input[data-cat-salle]').forEach((input) => {
            input.addEventListener('input', () => recomputeSalle(input.getAttribute('data-cat-salle')));
        });
        document.querySelectorAll('input[data-total-salle]').forEach((total) => recomputeSalle(total.getAttribute('data-total-salle')));
    })();
</script>
</body>
</html>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demande de correction</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .cr-types { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; }
        .cr-type { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border: 1px solid var(--ui-line-2); border-radius: 10px; background: #fff; cursor: pointer; font-size: .875rem; }
        .cr-type:has(input:checked) { border-color: var(--ui-accent); background: var(--ui-accent-soft); }
        .cr-type b { display: block; font-weight: 700; }
        .cr-type small { color: var(--ui-muted); }
        .cr-textarea { width: 100%; min-height: 80px; padding: 8px 10px; border: 1px solid var(--ui-line-2); border-radius: 9px; font-size: .875rem; }
        .cr-rooms { max-height: 300px; overflow: auto; border: 1px solid var(--ui-line); border-radius: 10px; }
        .cr-step { display: inline-flex; width: 24px; height: 24px; align-items: center; justify-content: center; border-radius: 999px; background: var(--ui-ink); color: #fff; font-size: .78rem; font-weight: 700; margin-right: 6px; }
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
                        <h1 class="ui-title">Signaler une erreur de saisie</h1>
                        <p class="ui-sub">Vous vous êtes trompé (effectif, point de largage, axe) ? Retrouvez le centre et envoyez une demande : l'administrateur vérifie puis accepte la correction ou la refuse.</p>
                    </div>
                    <div class="ui-actions">
                        <a class="ui-btn ghost" href="{{ route('bepc.repartition.create') }}">Retour à la saisie</a>
                    </div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                {{-- 1. Trouver le centre --}}
                <div class="ui-card">
                    <div class="ui-card-h"><h2><span class="cr-step">1</span>Retrouver le centre</h2></div>
                    <form method="GET" class="ui-filter">
                        <label class="ui-field" style="min-width:260px; flex:1"><span>Nom du centre d'écrit déjà saisi</span>
                            <input type="search" name="q" value="{{ $search }}" class="ui-input" placeholder="Ex. EPP, CEG, Lycée…" autofocus>
                        </label>
                        <button type="submit" class="ui-btn">Chercher</button>
                    </form>
                    @if($search !== '' && ! $centre)
                        <div class="ui-table-wrap" style="border-top:1px solid var(--ui-line)">
                            <table class="ui-table">
                                <tbody>
                                @forelse($results as $result)
                                    <tr>
                                        <td class="strong">{{ $result->nom }} <span class="ui-badge">{{ $result->type_examen }}</span></td>
                                        <td>{{ $result->centreCorrection?->cisco?->dren?->nom ?? '-' }} / {{ $result->centreCorrection?->cisco?->nom ?? '-' }}</td>
                                        <td style="text-align:right"><a class="ui-btn accent sm" href="{{ route('corrections.index', ['centre_ecrit_id' => $result->id]) }}">Choisir</a></td>
                                    </tr>
                                @empty
                                    <tr><td class="ui-empty">Aucun centre saisi ne porte ce nom.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- 2. Décrire l'erreur --}}
                @if($centre)
                    <div class="ui-card">
                        <div class="ui-card-h">
                            <div>
                                <h2><span class="cr-step">2</span>{{ $centre->nom }}</h2>
                                <small>{{ $centre->centreCorrection?->cisco?->dren?->nom ?? '-' }} / {{ $centre->centreCorrection?->cisco?->nom ?? '-' }}</small>
                            </div>
                            <div class="ui-row">
                                @foreach($annees as $a)
                                    <a class="ui-btn sm {{ $a === $annee ? '' : 'ghost' }}" href="{{ route('corrections.index', ['centre_ecrit_id' => $centre->id, 'annee' => $a]) }}">{{ $a }}</a>
                                @endforeach
                                <a class="ui-btn ghost sm" href="{{ route('corrections.index') }}">Changer de centre</a>
                            </div>
                        </div>

                        <div class="ui-card-b pad">
                            <div class="ui-split">
                                <div>
                                    <p class="ui-label" style="margin:0 0 6px">Ce qui est enregistré ({{ $annee }})</p>
                                    <div class="cr-rooms">
                                        <table class="ui-table">
                                            <thead><tr><th>Langue / option</th><th class="num">Salle</th><th class="num">Effectif</th></tr></thead>
                                            <tbody>
                                            @foreach($stats as $row)
                                                <tr><td>{{ $row->langue }}</td><td class="num">{{ $row->numero_salle }}</td><td class="num strong">{{ $row->effectif }}</td></tr>
                                            @endforeach
                                            </tbody>
                                            <tfoot><tr><td colspan="2">Total</td><td class="num">{{ $stats->sum('effectif') }}</td></tr></tfoot>
                                        </table>
                                    </div>
                                    @php $first = $stats->first(); @endphp
                                    <div style="margin-top:10px">
                                        <div class="ui-kv"><span>Axe de dispatching</span><b>{{ $stats->pluck('axe_dispatching')->filter()->unique()->implode(' | ') ?: '—' }}</b></div>
                                        <div class="ui-kv"><span>Point de largage</span><b>{{ $stats->pluck('point_largage')->filter()->unique()->implode(' | ') ?: '—' }}</b></div>
                                    </div>
                                </div>

                                <form method="POST" action="{{ route('corrections.store') }}" id="correctionForm">
                                    @csrf
                                    <input type="hidden" name="centre_ecrit_id" value="{{ $centre->id }}">
                                    <input type="hidden" name="annee" value="{{ $annee }}">

                                    <p class="ui-label" style="margin:0 0 6px">Qu'est-ce qui est faux ?</p>
                                    <div class="cr-types" style="margin-bottom:14px">
                                        @foreach($types as $value => $label)
                                            <label class="cr-type">
                                                <input type="radio" name="type" value="{{ $value }}" {{ old('type', 'effectif') === $value ? 'checked' : '' }}>
                                                <span><b>{{ $label }}</b>
                                                    <small>
                                                        @switch($value)
                                                            @case('effectif') Ex. : j'ai écrit 2 au lieu de 1 @break
                                                            @case('point_largage') J'ai choisi le mauvais point @break
                                                            @case('axe') J'ai choisi le mauvais axe @break
                                                            @case('suppression') Saisie faite sur le mauvais centre @break
                                                            @default Autre problème à expliquer
                                                        @endswitch
                                                    </small>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>

                                    <div data-for="effectif" class="ui-grid c2" style="margin-bottom:12px">
                                        <label class="ui-field"><span>Salle concernée</span>
                                            <select name="repartition_salle_id" class="ui-select">
                                                <option value="">— choisir —</option>
                                                @foreach($stats as $row)
                                                    <option value="{{ $row->id }}" {{ (int) old('repartition_salle_id') === (int) $row->id ? 'selected' : '' }}>{{ $row->langue }} · salle {{ $row->numero_salle }} (actuel : {{ $row->effectif }})</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="ui-field"><span>Bon effectif</span>
                                            <input type="number" min="0" max="1000" name="new_value" value="{{ old('type', 'effectif') === 'effectif' ? old('new_value') : '' }}" class="ui-input" data-field="effectif">
                                        </label>
                                    </div>

                                    <div data-for="point_largage" style="margin-bottom:12px" hidden>
                                        <label class="ui-field"><span>Bon point de largage</span>
                                            <select name="new_value" class="ui-select" data-field="point_largage" disabled>
                                                <option value="">— choisir —</option>
                                                @foreach(collect($pointOptions)->push($centre->centreCorrection?->cisco?->nom)->filter()->unique() as $option)
                                                    <option value="{{ $option }}" {{ old('new_value') === $option ? 'selected' : '' }}>{{ $option }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>

                                    <div data-for="axe" style="margin-bottom:12px" hidden>
                                        <label class="ui-field"><span>Bon axe</span>
                                            <select name="new_value" class="ui-select" data-field="axe" disabled>
                                                <option value="">— choisir —</option>
                                                @foreach($axeOptions as $option)
                                                    <option value="{{ $option }}" {{ old('new_value') === $option ? 'selected' : '' }}>{{ $option }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>

                                    <div data-for="suppression" class="ui-note warn" style="margin-bottom:12px" hidden>
                                        Toutes les données saisies de ce centre ({{ $annee }}) seront effacées si l'administrateur accepte. Vous pourrez ensuite le ressaisir correctement.
                                    </div>

                                    <label class="ui-field" style="margin-bottom:12px"><span>Explication (obligatoire)</span>
                                        <textarea name="reason" class="cr-textarea" maxlength="1000" required placeholder="Ex. : j'ai tapé 2 au lieu de 1 pour la salle 3.">{{ old('reason') }}</textarea>
                                    </label>

                                    <button type="submit" class="ui-btn accent">Envoyer à l'administrateur</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Mes demandes --}}
                <div class="ui-card">
                    <div class="ui-card-h"><h2>Mes demandes</h2><small>{{ $myRequests->count() }} dernière(s)</small></div>
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead><tr><th>Date</th><th>Centre</th><th>Demande</th><th>Statut</th><th>Réponse</th></tr></thead>
                            <tbody>
                            @forelse($myRequests as $req)
                                <tr>
                                    <td class="num">{{ $req->created_at?->format('d/m/Y H:i') }}</td>
                                    <td class="strong">{{ $req->centre_label ?: '—' }}</td>
                                    <td>
                                        {{ $req->typeLabel() }}
                                        @if($req->old_value !== null || $req->new_value !== null)
                                            <span class="sub">{{ $req->old_value ?: '∅' }} → {{ $req->new_value ?: '∅' }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($req->status === 'pending')<span class="ui-badge amber">En attente</span>
                                        @elseif($req->status === 'approved')<span class="ui-badge green">Acceptée</span>
                                        @else<span class="ui-badge red">Refusée</span>@endif
                                    </td>
                                    <td>{{ $req->admin_note ?: '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="ui-empty">Vous n'avez envoyé aucune demande.</td></tr>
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
    (function () {
        const form = document.getElementById('correctionForm');
        if (!form) { return; }

        // Un seul champ « new_value » doit partir : on active celui du type choisi, on désactive les autres.
        function sync() {
            const checked = form.querySelector('input[name="type"]:checked');
            const type = checked ? checked.value : 'effectif';
            form.querySelectorAll('[data-for]').forEach(function (block) {
                const show = block.getAttribute('data-for') === type;
                block.hidden = !show;
                block.querySelectorAll('input, select').forEach(function (el) { el.disabled = !show; });
            });
        }
        form.querySelectorAll('input[name="type"]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    })();
</script>
</body>
</html>

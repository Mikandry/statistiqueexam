{{-- Import d'un canevas Excel / CSV : le bouton envoie tout le formulaire de saisie (centre déjà choisi, dispatching…) avec le fichier. --}}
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
    @if($errors->has('import_file'))<div class="ui-note err" style="margin:0 24px 20px">{{ $errors->first('import_file') }}</div>@endif
    @if(session('import_warnings'))
        <div class="ui-note warn" style="margin:0 24px 20px">@foreach(session('import_warnings') as $w)<div>{{ $w }}</div>@endforeach</div>
    @endif
</div>

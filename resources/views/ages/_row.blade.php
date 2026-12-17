{{-- Ligne d'un candidat. Variables : $row, $rank (facultatif), $manage (modifier / supprimer), $isAdmin --}}
<tr>
    @isset($rank)<td class="num strong">{{ $rank }}</td>@endisset
    <td class="strong">{{ $row->nom }} {{ $row->prenom }}@if($row->remarque)<span class="sub">{{ $row->remarque }}</span>@endif</td>
    <td>{{ $row->dren }}<span class="sub">{{ $row->cisco ?: '— (niveau DREN)' }}</span></td>
    <td>{{ $row->naissance_fr }}</td>
    <td class="strong">{{ $row->age_text }}</td>
    <td><span class="ui-badge {{ $row->genre === 'F' ? 'violet' : 'blue' }}">{{ $row->genre === 'F' ? 'Fille' : 'Garçon' }}</span></td>
    <td>
        <label class="ui-check" title="{{ $row->source_verifiee ? 'Vérifiée par '.$row->source_verifiee_par.' le '.\Illuminate\Support\Carbon::parse($row->source_verifiee_le)->format('d/m/Y H:i') : 'Source non vérifiée' }}">
            <input type="checkbox" data-toggle="source" data-url="{{ route('ages.toggle', $row->id) }}" {{ $row->source_verifiee ? 'checked' : '' }}> <span class="ui-sm">Source vérifiée</span>
        </label>
        <label class="ui-check" title="{{ $row->appele ? 'Appelé par '.$row->appele_par.' le '.\Illuminate\Support\Carbon::parse($row->appele_le)->format('d/m/Y H:i') : 'Pas encore appelé' }}">
            <input type="checkbox" data-toggle="appele" data-url="{{ route('ages.toggle', $row->id) }}" {{ $row->appele ? 'checked' : '' }}> <span class="ui-sm">Déjà appelé</span>
        </label>
    </td>
    @if(! empty($manage))
        <td style="white-space:nowrap">
            <details class="ag-edit">
                <summary class="ui-btn ghost sm">Modifier</summary>
                <form method="POST" action="{{ route('ages.update', $row->id) }}" class="ag-edit-form">
                    @csrf @method('PUT')
                    <input class="ui-input sm" name="nom" value="{{ $row->nom }}" placeholder="Nom" required>
                    <input class="ui-input sm" name="prenom" value="{{ $row->prenom }}" placeholder="Prénom(s)">
                    <input class="ui-input sm" type="date" name="date_naissance" value="{{ $row->date_naissance }}" required>
                    <select class="ui-select" style="height:34px" name="genre"><option value="M" {{ $row->genre === 'M' ? 'selected' : '' }}>Garçon</option><option value="F" {{ $row->genre === 'F' ? 'selected' : '' }}>Fille</option></select>
                    <input class="ui-input sm" name="remarque" value="{{ $row->remarque }}" placeholder="Remarque">
                    <button class="ui-btn accent sm" type="submit">Enregistrer</button>
                </form>
            </details>
            @if($isAdmin)
                <form method="POST" action="{{ route('ages.destroy', $row->id) }}" style="display:inline" onsubmit="return confirm('Supprimer ce candidat ?');">@csrf @method('DELETE')<button class="ui-btn danger sm" type="submit">Supprimer</button></form>
            @endif
        </td>
    @endif
</tr>

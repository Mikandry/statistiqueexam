{{--
    Formulaire compact « changer l'axe / le point de largage d'un centre » (administrateur).
    Variables : $centreId, $annee, $axe (valeur actuelle ou null), $point (valeur actuelle ou null),
                $axeChoices, $pointChoices (listes configurées dans Référentiels), $extraPoints (ex. CISCO pour le CEPE).
--}}
@php
    $currentAxe = ($axe ?? null) && ! str_contains((string) $axe, ' | ') ? (string) $axe : '';
    $currentPoint = ($point ?? null) && ! str_contains((string) $point, ' | ') ? (string) $point : '';
    $axeList = collect($axeChoices ?? [])->push($currentAxe)->filter()->unique()->values();
    $pointList = collect($pointChoices ?? [])->merge($extraPoints ?? [])->push($currentPoint)->filter()->unique()->values();
@endphp
<form method="POST" action="{{ route('admin.centres-ecrit.dispatching.update', $centreId) }}" class="ui-row" style="gap:6px; align-items:center">
    @csrf
    @method('PUT')
    <input type="hidden" name="annee" value="{{ $annee }}">
    <select name="axe" class="ui-select" style="height:32px; width:auto; min-width:150px; font-size:.8rem" aria-label="Axe de dispatching">
        <option value="">Axe : inchangé</option>
        @foreach($axeList as $option)
            <option value="{{ $option }}" {{ $option === $currentAxe ? 'selected' : '' }}>{{ $option }}</option>
        @endforeach
    </select>
    <select name="point" class="ui-select" style="height:32px; width:auto; min-width:170px; font-size:.8rem" aria-label="Point de largage">
        <option value="">Point : inchangé</option>
        @foreach($pointList as $option)
            <option value="{{ $option }}" {{ $option === $currentPoint ? 'selected' : '' }}>{{ $option }}</option>
        @endforeach
    </select>
    <button type="submit" class="ui-btn accent sm">Appliquer</button>
</form>

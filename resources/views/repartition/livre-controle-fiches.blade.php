<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $doc === 'recap' ? 'Récapitulatif comptage et grandes enveloppes' : 'Fiches '.$stages[$stage] }} — {{ $type }} {{ $annee }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 10mm 14mm 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; background: #e5e7eb; }
        .bar { position: sticky; top: 0; background: #0f172a; color: #fff; padding: 10px 16px; display: flex; gap: 10px; align-items: center; z-index: 5; }
        .bar a, .bar button { background: #334155; color: #fff; border: 0; border-radius: 8px; padding: 7px 14px; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .bar button { background: #0f766e; }
        .bar span { margin-left: auto; font-size: 12px; opacity: .8; }
        .sheet { width: 210mm; min-height: 270mm; margin: 14px auto; padding: 10mm; background: #fff; page-break-after: always; box-shadow: 0 2px 10px rgba(0,0,0,.15); }
        .sheet:last-child { page-break-after: auto; }
        h1 { font-size: 17px; margin: 0 0 6px; text-transform: uppercase; letter-spacing: .02em; }
        h2 { font-size: 14px; margin: 14px 0 6px; padding: 4px 8px; background: #e2e8f0; border: 1px solid #000; }
        table { border-collapse: collapse; width: 100%; }
        table.meta td { border: 1.5px solid #000; padding: 5px 8px; font-size: 13px; }
        table.meta td.k { width: 16%; background: #f1f5f9; font-weight: 700; }
        table.rows { margin-top: 10px; }
        table.rows th { border: 1.5px solid #000; background: #e2e8f0; padding: 5px 4px; font-size: 11px; text-align: center; }
        table.rows td { border: 1px solid #000; padding: 0 5px; height: 27px; vertical-align: middle; font-size: 12px; }
        table.rows thead { display: table-header-group; }
        table.rows tr { page-break-inside: avoid; }
        table.rows tfoot td { border: 1.5px solid #000; background: #f1f5f9; font-weight: 700; height: 28px; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: 700; }
        .small { font-size: 10px; color: #333; } .tick { width: 22px; height: 18px; border: 1.5px solid #000; display: inline-block; vertical-align: middle; }
        .blank { background: #fff; }
        .sign { display: flex; gap: 12px; margin-top: 18px; page-break-inside: avoid; }
        .sign > div { flex: 1; border: 1.5px solid #000; height: 78px; padding: 5px 8px; font-size: 11px; font-weight: 700; }
        .foot { margin-top: 10px; font-size: 10px; color: #444; display: flex; justify-content: space-between; }
        .check { margin-top: 10px; border: 1.5px dashed #000; padding: 6px 10px; font-size: 12px; }
        .list { font-size: 10px; line-height: 1.35; }
        .none { text-align: center; padding: 60px; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; } }
    </style>
</head>
<body>
<div class="bar">
    <a href="{{ $back }}">← Retour</a>
    <button type="button" onclick="window.print()">Imprimer</button>
    <span>{{ count($sheets) }} {{ $doc === 'recap' ? 'ligne(s) de récapitulatif' : 'fiche(s)' }} · {{ $scopeLabel }}</span>
</div>

@if($sheets === [])
    <div class="sheet none">Aucune tâche pour cette sélection. Répartissez d'abord les centres entre les agents.</div>

@elseif($doc === 'fiches')
    @foreach($sheets as $sheet)
        @php
            $isGe = $sheet['stage'] === 'GE';
            $title = $isGe ? 'Fiche de mise en grandes enveloppes (GE)' : 'Fiche de comptage des sujets et petites enveloppes (PE)';
        @endphp
        <section class="sheet">
            <h1>{{ $title }}</h1>
            <table class="meta">
                <tr><td class="k">Examen</td><td>{{ $type }} — session {{ $annee }}</td><td class="k">Groupe</td><td class="b">{{ $sheet['group'] }}</td></tr>
                <tr><td class="k">Agent</td><td class="b" style="font-size:15px">{{ $sheet['agent'] }}</td><td class="k">Zone</td><td>{{ $scopeLabel }}</td></tr>
                <tr><td class="k">Date</td><td>____ / ____ / ________</td><td class="k">Heures</td><td>début ____ h ____ &nbsp; fin ____ h ____</td></tr>
            </table>

            <table class="rows">
                <thead>
                @if($isGe)
                    <tr>
                        <th style="width:5%">N°</th><th style="width:30%">Centre d'écrit<br><span class="small">CISCO</span></th>
                        <th style="width:7%">PE à ranger</th><th style="width:7%">GE à faire</th><th style="width:25%">Qui va dans quelle GE</th>
                        <th style="width:9%">PE rangées</th><th style="width:5%">✓</th><th>Observations</th>
                    </tr>
                @else
                    <tr>
                        <th style="width:4%">N°</th><th style="width:{{ $hasProgrammes ? '24' : '28' }}%">Centre d'écrit<br><span class="small">CISCO</span></th>
                        <th style="width:6%">Salles</th><th style="width:8%">Candi-dats</th>
                        @if($hasProgrammes)<th style="width:6%">Prog. PS</th><th style="width:6%">Prog. PE</th>@endif
                        <th style="width:7%">PE à préparer</th><th style="width:12%">N° des PE</th>
                        <th style="width:8%">PE comptées</th><th style="width:5%">✓</th><th>Observations</th>
                    </tr>
                @endif
                </thead>
                <tbody>
                @foreach($sheet['tasks'] as $i => $t)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td><span class="b">{{ $t->centre_ecrit }}</span><br><span class="small">{{ $t->cisco }}@if($scopeLabel === 'Toutes les zones') · {{ $t->dren }}@endif</span></td>
                        @if($isGe)
                            <td class="c b">{{ $t->pe }}</td><td class="c b">{{ $t->ge }}</td><td class="small">{{ $t->ge_detail }}</td>
                        @else
                            <td class="c">{{ $t->salles }}</td><td class="r">{{ number_format($t->candidats, 0, ',', ' ') }}</td>
                            @if($hasProgrammes)<td class="r">{{ $t->sujets_ps ?: '—' }}</td><td class="r">{{ $t->sujets_pe ?: '—' }}</td>@endif
                            <td class="c b">{{ $t->pe }}</td><td class="c small">{{ $t->pe_range }}</td>
                        @endif
                        <td class="blank"></td><td class="c"><span class="tick"></span></td><td class="blank"></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        @if($isGe)
                            <td colspan="2" class="r">TOTAL — {{ count($sheet['tasks']) }} centre(s)</td><td class="c">{{ $sheet['pe'] }}</td><td class="c">{{ $sheet['ge'] }}</td><td></td><td></td><td></td><td></td>
                        @else
                            <td colspan="2" class="r">TOTAL — {{ count($sheet['tasks']) }} centre(s)</td><td class="c">{{ $sheet['salles'] }}</td><td class="r">{{ number_format($sheet['candidats'], 0, ',', ' ') }}</td>
                            @if($hasProgrammes)<td></td><td></td>@endif
                            <td class="c">{{ $sheet['pe'] }}</td><td></td><td></td><td></td><td></td>
                        @endif
                    </tr>
                </tfoot>
            </table>

            <div class="check">
                <b>Contrôle :</b> total attendu <b>{{ $sheet['pe'] }} PE</b>@if($isGe) à ranger dans <b>{{ $sheet['ge'] }} GE</b>@endif
                &nbsp;—&nbsp; total constaté : ________ PE &nbsp;&nbsp; Écart : ________
            </div>

            <div class="sign">
                <div>Signature de l'agent<br><span class="small" style="font-weight:400">{{ $sheet['agent'] }}</span></div>
                <div>Visa du chef de groupe<br><span class="small" style="font-weight:400">{{ $sheet['group'] }}</span></div>
                <div>Visa du contrôleur / date</div>
            </div>
            <div class="foot"><span>Édité le {{ $printedAt }}@if($printedBy) par {{ $printedBy }}@endif</span><span>{{ $sheet['group'] }} · {{ $sheet['agent'] }}</span></div>
        </section>
    @endforeach

@else
    {{-- RÉCAPITULATIF ADMINISTRATION : centres comptés par agent --}}
    @php $byGroup = collect($sheets)->groupBy('group'); @endphp
    @foreach($byGroup as $groupName => $groupSheets)
        <section class="sheet">
            <h1>Récapitulatif — {{ $groupName }}</h1>
            <table class="meta">
                <tr><td class="k">Examen</td><td>{{ $type }} — session {{ $annee }}</td><td class="k">Zone</td><td>{{ $scopeLabel }}</td></tr>
            </table>
            @foreach(['COMPTAGE', 'GE'] as $stageKey)
                @php $rowsOfStage = $groupSheets->where('stage', $stageKey); @endphp
                @if($rowsOfStage->isNotEmpty())
                    <h2>{{ $stages[$stageKey] }}</h2>
                    <table class="rows">
                        <thead><tr><th style="width:17%">Agent</th><th style="width:7%">Centres</th><th style="width:6%">PE</th>@if($stageKey === 'GE')<th style="width:6%">GE</th>@endif<th style="width:9%">Validés</th><th>Centres confiés (nombre de PE)</th></tr></thead>
                        <tbody>
                        @foreach($rowsOfStage as $sheet)
                            <tr>
                                <td class="b">{{ $sheet['agent'] }}</td>
                                <td class="c">{{ count($sheet['tasks']) }}</td><td class="c b">{{ $sheet['pe'] }}</td>
                                @if($stageKey === 'GE')<td class="c">{{ $sheet['ge'] }}</td>@endif
                                <td class="c">{{ $sheet['done'] }} / {{ count($sheet['tasks']) }}</td>
                                <td class="list" style="padding:4px 6px">{{ collect($sheet['tasks'])->map(fn ($t) => $t->centre_ecrit.' ('.$t->pe.')')->implode(' ; ') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td>TOTAL</td><td class="c">{{ $rowsOfStage->sum(fn ($s) => count($s['tasks'])) }}</td><td class="c">{{ $rowsOfStage->sum('pe') }}</td>@if($stageKey === 'GE')<td class="c">{{ $rowsOfStage->sum('ge') }}</td>@endif<td class="c">{{ $rowsOfStage->sum('done') }}</td><td></td></tr></tfoot>
                    </table>
                @endif
            @endforeach
            <div class="sign">
                <div>Responsable du groupe : signature</div>
                <div>Visa de l'administration / date</div>
            </div>
            <div class="foot"><span>Édité le {{ $printedAt }}@if($printedBy) par {{ $printedBy }}@endif</span><span>{{ $groupName }}</span></div>
        </section>
    @endforeach
@endif
</body>
</html>

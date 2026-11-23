@php
    use App\Services\Reports\ChartSvg;
    use App\Services\Reports\ReportText;

    $pdf = $pdf ?? false;
    $toolbar = $toolbar ?? null;
    $docTitle = $doc['title'];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $docTitle }}</title>
    <style>
        @page { size: A4 landscape; margin: 14mm 12mm 16mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: {!! $pdf ? "'DejaVu Sans', sans-serif" : "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif" !!}; font-size: {{ $pdf ? '9px' : '14px' }}; color: #0f172a; background: {{ $pdf ? '#ffffff' : '#f1f5f9' }}; }
        .sheet { {{ $pdf ? '' : 'max-width: 1180px; margin: 0 auto; padding: 22px 26px 40px; background: #fff;' }} }
        .bar { background: #3b4a66; color: #fff; padding: 12px 20px; }
        .bar a { color: #fff; text-decoration: none; font-weight: 600; font-size: 13px; margin-right: 6px; padding: 7px 14px; border-radius: 10px; background: rgba(255,255,255,.14); display: inline-block; }
        .bar a.main { background: #1a9f93; }
        .bar .sp { display: inline-block; width: 18px; }
        .org { text-align: center; font-weight: 700; text-transform: uppercase; font-size: {{ $pdf ? '9px' : '12px' }}; margin: 0; }
        h1.t { margin: 10px 0 2px; font-size: {{ $pdf ? '22px' : '28px' }}; color: #0f766e; }
        .sub { color: #475569; font-size: {{ $pdf ? '12px' : '16px' }}; margin: 0 0 6px; }
        .meta { color: #334155; margin: 0 0 3px; }
        .cover { text-align: center; padding-top: {{ $pdf ? '90px' : '60px' }}; }
        .cover h1.t { font-size: {{ $pdf ? '34px' : '40px' }}; }
        h2 { margin: 16px 0 6px; font-size: {{ $pdf ? '14px' : '19px' }}; color: #0f766e; border-bottom: 2px solid #0f766e; padding-bottom: 3px; page-break-after: avoid; }
        h3 { margin: 12px 0 4px; font-size: {{ $pdf ? '11px' : '15px' }}; color: #334155; page-break-after: avoid; }
        table { border-collapse: collapse; width: 100%; }
        table.kpi { margin: 6px 0 10px; }
        table.kpi td { width: 25%; border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 9px; vertical-align: top; }
        .kl { font-size: {{ $pdf ? '7px' : '11px' }}; text-transform: uppercase; color: #64748b; font-weight: 700; }
        .kv { font-size: {{ $pdf ? '17px' : '24px' }}; font-weight: 800; color: #0f172a; }
        .ks { font-size: {{ $pdf ? '8px' : '12px' }}; color: #64748b; }
        .ks.up { color: #15803d; } .ks.down { color: #b91c1c; }
        table.rt { margin: 4px 0 10px; font-size: {{ $pdf ? '8px' : '13px' }}; }
        table.rt thead { display: table-header-group; }
        table.rt th { background: #0f766e; color: #fff; padding: 4px 5px; text-align: left; border: 1px solid #0f766e; }
        table.rt td { padding: 3px 5px; border: 1px solid #e2e8f0; }
        table.rt tr { page-break-inside: avoid; }
        table.rt tbody tr:nth-child(even) td { background: #f8fafc; }
        table.rt tr.tot td { background: #e2e8f0; font-weight: 700; }
        .r { text-align: right; } .pos { color: #15803d; } .neg { color: #b91c1c; } .nw { color: #7c3aed; }
        .note { padding: 6px 10px; border-left: 4px solid #94a3b8; background: #f1f5f9; margin: 6px 0 10px; }
        .note.warn { border-color: #f59e0b; background: #fffbeb; }
        .note.ok { border-color: #16a34a; background: #f0fdf4; }
        .more { color: #64748b; font-style: italic; font-size: {{ $pdf ? '8px' : '12px' }}; margin: 0 0 10px; }
        .chart { margin: 6px 0 12px; page-break-inside: avoid; }
        .chart svg { max-width: 100%; height: auto; }
        .brk { {{ $pdf ? 'page-break-after: always;' : 'border-top: 2px dashed #cbd5e1; margin: 26px 0;' }} }
        .pdf-footer { position: fixed; bottom: -9mm; left: 0; right: 0; text-align: center; font-size: 8px; color: #64748b; }
        .pagenum:before { content: counter(page); }
        @media print { .bar { display: none; } body { background: #fff; } .sheet { padding: 0; } }
    </style>
</head>
<body>
@if($toolbar)
    <div class="bar">
        <a href="{{ $toolbar['back'] }}">← Centre des rapports</a>
        <span class="sp"></span>
        @foreach($toolbar['downloads'] as $label => $url)
            <a class="{{ $label === 'PDF' ? 'main' : '' }}" href="{{ $url }}">{{ $label }}</a>
        @endforeach
        <a href="#" onclick="window.print(); return false;">Imprimer</a>
    </div>
@endif
@if($pdf)
    <div class="pdf-footer">{{ $docTitle }} — page <span class="pagenum"></span></div>
@endif
<div class="sheet">
@foreach($doc['blocks'] as $block)
    @switch($block['type'])
        @case('title')
            <div class="{{ $block['cover'] ? 'cover' : '' }}">
                @if($block['org1'] !== '')<p class="org">{{ $block['org1'] }}</p>@endif
                @if($block['org2'] !== '')<p class="org">{{ $block['org2'] }}</p>@endif
                <h1 class="t">{{ $block['title'] }}</h1>
                @if($block['subtitle'] !== '')<p class="sub">{{ $block['subtitle'] }}</p>@endif
                @foreach($block['lines'] as $line)<p class="meta">{{ $line }}</p>@endforeach
                @if($block['author'] !== '')<p class="meta">Préparé par : {{ $block['author'] }}</p>@endif
            </div>
            @if($block['cover'])<div class="brk"></div>@endif
            @break

        @case('heading')
            <h2>{{ $block['text'] }}</h2>
            @break

        @case('kpis')
            <table class="kpi">
                @foreach(array_chunk($block['items'], 4) as $chunk)
                    <tr>
                        @for($i = 0; $i < 4; $i++)
                            @php $item = $chunk[$i] ?? null; @endphp
                            <td>
                                @if($item)
                                    <div class="kl">{{ $item['label'] }}</div>
                                    <div class="kv">{{ $item['value'] }}</div>
                                    @if(! empty($item['sub']))<div class="ks {{ $item['trend'] ?? '' }}">{{ $item['sub'] }}</div>@endif
                                @endif
                            </td>
                        @endfor
                    </tr>
                @endforeach
            </table>
            @break

        @case('table')
            @php
                $cols = $block['columns'];
                $weight = max(1, array_sum(array_column($cols, 'w')));
                $rows = $block['rows'];
                $limit = $block['limit'] ?? null;
                $hidden = ($limit !== null && count($rows) > $limit) ? count($rows) - $limit : 0;
                if ($hidden > 0) { $rows = array_slice($rows, 0, $limit); }
            @endphp
            @if(! empty($block['title']))<h3>{{ $block['title'] }}</h3>@endif
            <table class="rt">
                <thead>
                <tr>
                    @foreach($cols as $col)
                        <th class="{{ $col['align'] === 'right' ? 'r' : '' }}" style="width: {{ round($col['w'] / $weight * 100, 1) }}%">{{ $col['label'] }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach($rows as $row)
                    <tr>
                        @foreach($cols as $col)
                            @php
                                $value = $row[$col['k']] ?? null;
                                $cls = $col['align'] === 'right' ? 'r' : '';
                                if (in_array($col['fmt'], ['delta', 'pctsign'], true) && is_numeric($value)) { $cls .= $value > 0 ? ' pos' : ($value < 0 ? ' neg' : ''); }
                                if ($col['k'] === 'statut') { $cls .= $value === 'Hausse' ? ' pos' : ($value === 'Baisse' ? ' neg' : ($value === 'Nouveau' ? ' nw' : '')); }
                            @endphp
                            <td class="{{ trim($cls) }}">{{ ReportText::cell($value, $col['fmt']) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                @if(! empty($block['totals']))
                    <tr class="tot">
                        @foreach($cols as $col)
                            @php $tv = $block['totals'][$col['k']] ?? null; @endphp
                            <td class="{{ $col['align'] === 'right' ? 'r' : '' }}">{{ $tv === null ? '' : ReportText::cell($tv, $col['fmt']) }}</td>
                        @endforeach
                    </tr>
                @endif
                </tbody>
            </table>
            @if($hidden > 0)<p class="more">… {{ number_format($hidden, 0, ',', ' ') }} ligne(s) supplémentaire(s) non affichée(s) : téléchargez l'export Excel/CSV pour la liste complète.</p>@endif
            @break

        @case('chart')
            @php $svg = ChartSvg::render($block['kind'], $block['labels'], $block['series']); @endphp
            @if($svg !== '')
                <div class="chart">
                    <h3>{{ $block['title'] }}</h3>
                    @if($pdf){!! ChartSvg::asImgTag($svg) !!}@else{!! $svg !!}@endif
                </div>
            @endif
            @break

        @case('note')
            <div class="note {{ $block['tone'] ?? '' }}">{{ $block['text'] }}</div>
            @break

        @case('pagebreak')
            <div class="brk"></div>
            @break
    @endswitch
@endforeach
</div>
</body>
</html>

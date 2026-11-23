<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Base de données</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.head-assets')
    <style>
        .qb-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 10px 14px; border: 1px solid var(--ui-line); border-radius: 14px; background: #fbfcfe; }
        .qb-row + .qb-row { margin-top: 8px; }
        .qb-row select, .qb-row input[type=text], .qb-row input[type=date], .qb-row input[type=number] { height: 38px; padding: 0 10px; border: 1px solid var(--ui-line-2); border-radius: 10px; background: #fff; font-size: .85rem; min-width: 0; }
        .qb-row .grow { flex: 1; min-width: 160px; }
        .qb-x { border: 0; background: transparent; color: #c4455d; font-size: 1.1rem; cursor: pointer; padding: 4px 8px; border-radius: 8px; }
        .qb-x:hover { background: #fff0f2; }
        .qb-mv { border: 1px solid var(--ui-line-2); background: #fff; border-radius: 8px; width: 28px; height: 28px; cursor: pointer; color: var(--ui-ink-2); }
        .qb-mv:hover { background: #f4f8fc; }
        .qb-group { border: 1px solid var(--ui-line-2); border-radius: 18px; padding: 14px; background: #fff; }
        .qb-group + .qb-group { margin-top: 12px; }
        .qb-group-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 10px; font-size: .88rem; }
        .qb-group-h select { height: 36px; border: 1px solid var(--ui-line-2); border-radius: 10px; padding: 0 10px; background: #fff; }
        .qb-sql { margin: 0; padding: 16px 18px; background: #26324b; color: #e6edf7; border-radius: 14px; font-size: .82rem; line-height: 1.6; overflow: auto; white-space: pre-wrap; word-break: break-word; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .qb-result { max-height: 560px; overflow: auto; }
        .qb-add { height: 38px; border: 1px dashed var(--ui-line-2); border-radius: 12px; background: #fff; padding: 0 12px; font-size: .85rem; color: var(--ui-ink-2); }
        .qb-hint { color: var(--ui-muted); font-size: .82rem; margin-top: 8px; }
        .qb-tablelist { max-height: 460px; overflow: auto; }
        .qb-null { color: var(--ui-faint, #98a5b9); font-style: italic; }
        .qb-cols summary { cursor: pointer; font-size: .8rem; color: var(--ui-accent-ink); }
        .qb-cols div { font-size: .78rem; color: var(--ui-muted); margin-top: 4px; line-height: 1.7; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
@php
    $tabUrl = fn (string $t) => route('admin.database.index', ['tab' => $t]);
    $flashError = $error ?? session('db_error');
@endphp
<div class="mx-auto max-w-[1700px] p-4 md:p-6 lg:p-8">
    <div class="flex flex-col gap-5 md:flex-row md:items-start">
        @include('partials.sidebar')

        <main class="min-w-0 flex-1">
            <div class="ui-page">
                <div class="ui-head">
                    <div>
                        <h1 class="ui-title">Base de données</h1>
                        <p class="ui-sub">Sauvegardez toute la base en <b>.sql</b>, ou interrogez n'importe quelle table sans écrire de SQL : on choisit la table, les colonnes, les conditions et le tri. Le résultat s'exporte en <b>Excel</b> ou <b>CSV</b>, avec les colonnes dans l'ordre voulu. Tout est en lecture seule et tracé.</p>
                    </div>
                    <div class="ui-actions"><span class="ui-badge">{{ $driver }} · {{ $database }}</span></div>
                </div>

                @if(session('status'))<div class="ui-note ok">{{ session('status') }}</div>@endif
                @if($flashError)<div class="ui-note err">{{ $flashError }}</div>@endif
                @if($errors->any())<div class="ui-note err">{{ $errors->first() }}</div>@endif

                <div class="ui-tabs">
                    <a class="ui-tab {{ $tab === 'builder' ? 'is-active' : '' }}" href="{{ $tabUrl('builder') }}">Requêtes par choix</a>
                    <a class="ui-tab {{ $tab === 'tables' ? 'is-active' : '' }}" href="{{ $tabUrl('tables') }}">Tables</a>
                    <a class="ui-tab {{ $tab === 'backup' ? 'is-active' : '' }}" href="{{ $tabUrl('backup') }}">Sauvegarde .sql</a>
                </div>

                {{-- ======================= REQUÊTES PAR CHOIX ======================= --}}
                @if($tab === 'builder')
                    <form method="POST" action="{{ route('admin.database.run') }}" id="qbForm" class="ui-page">
                        @csrf
                        <input type="hidden" name="config" id="qbConfig">

                        <div class="ui-card">
                            <div class="ui-card-h"><div><h2>1 · Table à interroger</h2><small>Ajoutez des jointures pour croiser plusieurs tables (centres + DREN + salles…).</small></div></div>
                            <div class="ui-card-b pad">
                                <label class="ui-field" style="max-width:420px"><span>Table principale</span>
                                    <select class="ui-select" id="qbSource" data-f="source"></select>
                                </label>
                                <div id="qbJoins" style="margin-top:14px"></div>
                                <div class="ui-row" style="margin-top:10px">
                                    <select class="qb-add" id="qbFk"></select>
                                    <button type="button" class="ui-btn ghost sm" data-act="join-add">+ Jointure manuelle</button>
                                </div>
                            </div>
                        </div>

                        <div class="ui-card">
                            <div class="ui-card-h">
                                <div><h2>2 · Colonnes</h2><small>L'ordre de cette liste est l'ordre du résultat et de l'export. « Exporter » décoche une colonne seulement pour l'export. Rien de choisi = toutes les colonnes.</small></div>
                                <div class="ui-row">
                                    <button type="button" class="ui-btn ghost sm" data-act="fields-all">Toutes les colonnes</button>
                                    <button type="button" class="ui-btn ghost sm" data-act="fields-clear">Vider</button>
                                </div>
                            </div>
                            <div class="ui-card-b pad">
                                <div id="qbFields"></div>
                                <div class="ui-row" style="margin-top:12px"><select class="qb-add" id="qbFieldAdd"></select></div>
                                <p class="qb-hint">Astuce : « Compter », « Somme », « Moyenne »… regroupent automatiquement le résultat par les autres colonnes (comme GROUP BY).</p>
                            </div>
                        </div>

                        <div class="ui-card">
                            <div class="ui-card-h">
                                <div><h2>3 · Conditions</h2><small>Équivalent du WHERE : « le centre contient anglais », « effectif supérieur à 40 », « DREN dans la liste »…</small></div>
                                <button type="button" class="ui-btn ghost sm" data-act="group-add">+ Groupe de conditions</button>
                            </div>
                            <div class="ui-card-b pad">
                                <div id="qbGroups"></div>
                                <div id="qbGroupMode" class="ui-row" style="margin-top:12px"></div>
                            </div>
                        </div>

                        <div class="ui-card">
                            <div class="ui-card-h"><div><h2>4 · Tri et limites</h2></div><button type="button" class="ui-btn ghost sm" data-act="order-add">+ Trier par…</button></div>
                            <div class="ui-card-b pad">
                                <div id="qbOrder"></div>
                                <div class="ui-filter" style="padding:14px 0 0">
                                    <label class="ui-check"><input type="checkbox" data-f="distinct" id="qbDistinct"> Sans doublons (DISTINCT)</label>
                                    <label class="ui-field" style="width:170px"><span>Lignes affichées (max {{ $maxPreview }})</span><input class="ui-input" type="number" min="1" max="{{ $maxPreview }}" data-f="limit" id="qbLimit"></label>
                                    <label class="ui-field" style="width:210px"><span>Lignes exportées (vide = toutes)</span><input class="ui-input" type="number" min="1" data-f="export_limit" id="qbExportLimit" placeholder="Toutes"></label>
                                </div>
                            </div>
                        </div>

                        <div class="ui-card">
                            <div class="ui-card-b pad ui-row">
                                <button class="ui-btn accent" type="submit">▶ Exécuter</button>
                                <button class="ui-btn" type="submit" formaction="{{ route('admin.database.export', 'csv') }}">Exporter en CSV</button>
                                <button class="ui-btn" type="submit" formaction="{{ route('admin.database.export', 'xlsx') }}">Exporter en Excel</button>
                                <span class="ui-spacer"></span>
                                <input class="ui-input" style="width:230px" type="text" name="name" placeholder="Nom pour enregistrer cette requête" maxlength="160">
                                <button class="ui-btn ghost" type="submit" formaction="{{ route('admin.database.query.save') }}">Enregistrer</button>
                            </div>
                        </div>
                    </form>

                    @if($result)
                        <div class="ui-card">
                            <div class="ui-card-h">
                                <div>
                                    <h2>Résultat</h2>
                                    <small>{{ number_format($result['total'], 0, ',', ' ') }} ligne(s) au total — {{ number_format($result['shown'], 0, ',', ' ') }} affichée(s) — {{ $result['ms'] }} ms</small>
                                </div>
                                <button type="button" class="ui-btn ghost sm" id="copySql">Copier le SQL</button>
                            </div>
                            <div class="ui-card-b pad"><pre class="qb-sql" id="sqlText">{{ $result['sql'] }}</pre></div>
                            <div class="ui-table-wrap qb-result">
                                <table class="ui-table">
                                    <thead><tr>@foreach($result['labels'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                                    <tbody>
                                    @forelse($result['rows'] as $row)
                                        <tr>@foreach($row as $value)<td>@if($value === null)<span class="qb-null">NULL</span>@else{{ \Illuminate\Support\Str::limit((string) $value, 200) }}@endif</td>@endforeach</tr>
                                    @empty
                                        <tr><td colspan="{{ max(1, count($result['labels'])) }}" class="ui-empty">Aucune ligne ne correspond.</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    <div class="ui-card">
                        <div class="ui-card-h"><h2>Requêtes enregistrées</h2></div>
                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <tbody>
                                @forelse($saved as $q)
                                    <tr>
                                        <td class="strong">{{ $q->name }}<span class="sub">{{ \Illuminate\Support\Carbon::parse($q->created_at)->format('d/m/Y H:i') }}</span></td>
                                        <td style="text-align:right; white-space:nowrap">
                                            <a class="ui-btn ghost sm" href="{{ route('admin.database.index', ['tab' => 'builder', 'query' => $q->id]) }}">Ouvrir</a>
                                            <form method="POST" action="{{ route('admin.database.query.delete', $q->id) }}" style="display:inline" onsubmit="return confirm('Supprimer cette requête enregistrée ?');">@csrf @method('DELETE')<button class="ui-btn danger sm" type="submit">Supprimer</button></form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="ui-empty">Aucune requête enregistrée.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- ======================= TABLES ======================= --}}
                @if($tab === 'tables')
                    <div class="ui-card">
                        <div class="ui-card-h"><div><h2>Toutes les tables ({{ count($tableList) }})</h2><small>« Interroger » ouvre la table dans le constructeur de requêtes.</small></div></div>
                        <div class="ui-table-wrap qb-tablelist">
                            <table class="ui-table">
                                <thead><tr><th>Table</th><th class="num">Lignes</th><th class="num">Colonnes</th><th>Colonnes</th><th></th></tr></thead>
                                <tbody>
                                @foreach($tableList as $t)
                                    <tr>
                                        <td class="strong">{{ $t['name'] }} @if($t['hidden'])<span class="ui-badge amber">technique</span>@endif</td>
                                        <td class="num">{{ number_format($t['rows'], 0, ',', ' ') }}</td>
                                        <td class="num">{{ $t['columns'] ?: '—' }}</td>
                                        <td>
                                            @if($t['queryable'])
                                                <details class="qb-cols"><summary>voir</summary><div>{{ collect($schema[$t['name']]['columns'])->map(fn ($c) => $c['name'].' ('.$c['kind'].')')->implode(' · ') }}</div></details>
                                            @else<span class="ui-muted ui-sm">non interrogeable</span>@endif
                                        </td>
                                        <td style="text-align:right">@if($t['queryable'])<a class="ui-btn accent sm" href="{{ route('admin.database.index', ['tab' => 'builder', 'table' => $t['name']]) }}">Interroger</a>@endif</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- ======================= SAUVEGARDE ======================= --}}
                @if($tab === 'backup')
                    <form method="POST" action="{{ route('admin.database.dump') }}" class="ui-card" id="dumpForm">
                        @csrf
                        <div class="ui-card-h"><div><h2>Sauvegarde complète (.sql)</h2><small>Fichier SQL rejouable : il recrée les tables puis réinsère les données. Gardez-le en lieu sûr : il contient aussi les comptes utilisateurs (mots de passe chiffrés).</small></div></div>
                        @unless($dumpSupported)<div class="ui-note warn" style="margin:18px 24px 0">La sauvegarde .sql n'est disponible que pour MySQL, MariaDB et SQLite (connexion actuelle : {{ $driver }}).</div>@endunless
                        <div class="ui-filter">
                            <label class="ui-check"><input type="checkbox" name="structure" value="1" checked> <span><b>Structure</b> (CREATE TABLE)</span></label>
                            <label class="ui-check"><input type="checkbox" name="data" value="1" checked> <span><b>Données</b> (INSERT)</span></label>
                            <span class="ui-spacer"></span>
                            <button type="button" class="ui-btn ghost sm" id="dumpAll">Tout cocher</button>
                            <button type="button" class="ui-btn ghost sm" id="dumpNone">Tout décocher</button>
                            <button type="button" class="ui-btn ghost sm" id="dumpMain">Sans les tables techniques</button>
                        </div>
                        <div class="ui-table-wrap qb-tablelist">
                            <table class="ui-table">
                                <thead><tr><th style="width:48px"></th><th>Table</th><th class="num">Lignes</th></tr></thead>
                                <tbody>
                                @foreach($tableList as $t)
                                    <tr>
                                        <td><input type="checkbox" name="tables[]" value="{{ $t['name'] }}" data-technical="{{ $t['hidden'] ? 1 : 0 }}" {{ $t['hidden'] ? '' : 'checked' }}></td>
                                        <td class="strong">{{ $t['name'] }} @if($t['hidden'])<span class="ui-badge amber">technique (sessions, cache, jetons…)</span>@endif</td>
                                        <td class="num">{{ number_format($t['rows'], 0, ',', ' ') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="ui-card-b pad ui-row" style="border-top:1px solid var(--ui-line)">
                            <button class="ui-btn accent" type="submit" {{ $dumpSupported ? '' : 'disabled' }}>⬇ Télécharger la sauvegarde .sql</button>
                            <span class="ui-muted ui-sm">Pour restaurer : importez le fichier dans MySQL (ligne de commande, phpMyAdmin…).</span>
                        </div>
                    </form>
                @endif
            </div>
        </main>
    </div>
</div>

@php
    $schemaJs = [];
    foreach ($schema as $tableName => $tableInfo) {
        $schemaJs[$tableName] = ['columns' => array_map(fn ($c) => ['name' => $c['name'], 'kind' => $c['kind']], $tableInfo['columns'])];
    }
@endphp
<script>
    window.QB_DATA = {
        schema: @json((object) $schemaJs),
        fks: @json($foreignKeys),
        ops: @json($operators),
        aggs: @json($aggregates),
        config: @json($config ?? null)
    };
</script>
<script>
@verbatim
(function () {
    'use strict';

    // ---- Sauvegarde : cases à cocher ----
    var dumpForm = document.getElementById('dumpForm');
    if (dumpForm) {
        var boxes = function () { return dumpForm.querySelectorAll('input[name="tables[]"]'); };
        document.getElementById('dumpAll').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = true; }); });
        document.getElementById('dumpNone').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); });
        document.getElementById('dumpMain').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = b.getAttribute('data-technical') !== '1'; }); });
    }
    var copy = document.getElementById('copySql');
    if (copy) {
        copy.addEventListener('click', function () {
            var text = document.getElementById('sqlText').textContent;
            if (navigator.clipboard) { navigator.clipboard.writeText(text); copy.textContent = 'Copié ✓'; setTimeout(function () { copy.textContent = 'Copier le SQL'; }, 1800); }
        });
    }

    var form = document.getElementById('qbForm');
    if (!form) { return; }

    var D = window.QB_DATA;
    var KIND_OPS = {
        number: ['eq', 'ne', 'gt', 'ge', 'lt', 'le', 'between', 'in', 'not_in', 'null', 'not_null'],
        text: ['contains', 'eq', 'ne', 'not_contains', 'starts', 'ends', 'in', 'not_in', 'empty', 'not_empty', 'null', 'not_null'],
        date: ['eq', 'ne', 'gt', 'ge', 'lt', 'le', 'between', 'null', 'not_null'],
        datetime: ['eq', 'ne', 'gt', 'ge', 'lt', 'le', 'between', 'null', 'not_null'],
        time: ['eq', 'ne', 'gt', 'ge', 'lt', 'le', 'between', 'null', 'not_null'],
        bool: ['true', 'false', 'null', 'not_null'],
        json: ['contains', 'not_contains', 'null', 'not_null']
    };
    var NO_VALUE = ['empty', 'not_empty', 'null', 'not_null', 'true', 'false'];

    function $(id) { return document.getElementById(id); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function tableNames() { return Object.keys(D.schema).sort(); }

    function init(c) {
        c = c || {};
        return {
            source: c.source || '',
            joins: (c.joins || []).map(function (j) { return { type: j.type || 'left', table: j.table, left: j.left, right: j.right }; }),
            fields: (c.fields || []).map(function (f) { return { col: f.col, agg: f.agg || '', label: f.label || '', export: f.export !== false }; }),
            groups: (c.groups && c.groups.length) ? c.groups.map(function (g) { return { mode: g.mode || 'all', conds: (g.conds || []).map(function (x) { return { col: x.col, op: x.op, v: x.v || '', v2: x.v2 || '' }; }) }; }) : [{ mode: 'all', conds: [] }],
            group_mode: c.group_mode || 'all',
            order: (c.order || []).map(function (o) { return { col: o.col, dir: o.dir || 'asc' }; }),
            distinct: !!c.distinct,
            limit: c.limit || 100,
            export_limit: c.export_limit || ''
        };
    }
    var state = init(D.config);

    function used() { var t = state.source ? [state.source] : []; state.joins.forEach(function (j) { if (j.table) { t.push(j.table); } }); return t; }
    function colsOf(t) { return (D.schema[t] && D.schema[t].columns) || []; }
    function kindOf(q) { var p = String(q).split('.'); var c = colsOf(p[0]).filter(function (x) { return x.name === p[1]; })[0]; return c ? c.kind : 'text'; }

    function colOptions(selected, opts) {
        opts = opts || {};
        var html = opts.placeholder ? '<option value="">' + esc(opts.placeholder) + '</option>' : '';
        if (opts.star) { html += '<option value="*"' + (selected === '*' ? ' selected' : '') + '>★ Toutes les lignes (pour compter)</option>'; }
        (opts.tables || used()).forEach(function (t) {
            html += '<optgroup label="' + esc(t) + '">' + colsOf(t).map(function (c) {
                var v = t + '.' + c.name; return '<option value="' + esc(v) + '"' + (v === selected ? ' selected' : '') + '>' + esc(c.name) + '</option>';
            }).join('') + '</optgroup>';
        });
        return html;
    }
    function opts(list, selected) { return list.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(selected) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join(''); }

    // ------------------------------------------------------------ rendu
    function renderSource() {
        $('qbSource').innerHTML = '<option value="">— choisir une table —</option>' + tableNames().map(function (t) { return '<option value="' + esc(t) + '"' + (t === state.source ? ' selected' : '') + '>' + esc(t) + '</option>'; }).join('');
    }

    function renderJoins() {
        $('qbJoins').innerHTML = state.joins.map(function (j, i) {
            var left = colOptions(j.left, { tables: used().filter(function (t) { return t !== j.table; }), placeholder: 'colonne…' });
            var right = j.table ? colOptions(j.right, { tables: [j.table], placeholder: 'colonne…' }) : '<option value="">—</option>';
            var tables = '<option value="">— table à joindre —</option>' + tableNames().filter(function (t) { return t === j.table || used().indexOf(t) < 0; }).map(function (t) { return '<option value="' + esc(t) + '"' + (t === j.table ? ' selected' : '') + '>' + esc(t) + '</option>'; }).join('');
            return '<div class="qb-row">'
                + '<select data-f="join.type" data-i="' + i + '">' + opts([['left', 'Garder toutes les lignes de gauche (LEFT)'], ['inner', 'Seulement les lignes liées (INNER)'], ['right', 'RIGHT']], j.type) + '</select>'
                + '<select data-f="join.table" data-i="' + i + '" class="grow">' + tables + '</select>'
                + '<span>sur</span><select data-f="join.left" data-i="' + i + '" class="grow">' + left + '</select>'
                + '<span>=</span><select data-f="join.right" data-i="' + i + '" class="grow">' + right + '</select>'
                + '<button type="button" class="qb-x" data-act="join-del" data-i="' + i + '" title="Retirer">✕</button></div>';
        }).join('');

        // relations connues (clés étrangères) proposables
        var u = {}; used().forEach(function (t) { u[t] = true; });
        var sug = [];
        D.fks.forEach(function (k) {
            if (u[k.table] && !u[k.ref_table]) { sug.push({ table: k.ref_table, left: k.table + '.' + k.column, right: k.ref_table + '.' + k.ref_column }); }
            else if (u[k.ref_table] && !u[k.table]) { sug.push({ table: k.table, left: k.ref_table + '.' + k.ref_column, right: k.table + '.' + k.column }); }
        });
        D._sug = sug;
        $('qbFk').innerHTML = '<option value="">+ Ajouter une relation connue…</option>' + sug.map(function (s, i) { return '<option value="' + i + '">' + esc(s.table + '   (' + s.left + ' = ' + s.right + ')') + '</option>'; }).join('');
        $('qbFk').style.display = state.source ? '' : 'none';
    }

    function renderFields() {
        $('qbFields').innerHTML = state.fields.map(function (f, i) {
            return '<div class="qb-row">'
                + '<button type="button" class="qb-mv" data-act="field-up" data-i="' + i + '" title="Monter">↑</button><button type="button" class="qb-mv" data-act="field-down" data-i="' + i + '" title="Descendre">↓</button>'
                + '<select data-f="field.col" data-i="' + i + '" class="grow">' + colOptions(f.col, { star: true }) + '</select>'
                + '<select data-f="field.agg" data-i="' + i + '">' + opts(Object.keys(D.aggs).map(function (k) { return [k, D.aggs[k]]; }), f.agg) + '</select>'
                + '<input type="text" class="grow" data-f="field.label" data-i="' + i + '" value="' + esc(f.label) + '" placeholder="Titre de la colonne (facultatif)">'
                + '<label class="ui-check"><input type="checkbox" data-f="field.export" data-i="' + i + '"' + (f.export ? ' checked' : '') + '> Exporter</label>'
                + '<button type="button" class="qb-x" data-act="field-del" data-i="' + i + '" title="Retirer">✕</button></div>';
        }).join('') || '<p class="qb-hint" style="margin:0">Aucune colonne choisie : toutes les colonnes de la table principale seront utilisées.</p>';
        $('qbFieldAdd').innerHTML = '<option value="">+ Ajouter une colonne…</option>' + colOptions('', { star: true });
        $('qbFieldAdd').style.display = state.source ? '' : 'none';
    }

    function renderGroups() {
        $('qbGroups').innerHTML = state.groups.map(function (g, gi) {
            var rows = g.conds.map(function (c, ci) {
                var kind = c.col ? kindOf(c.col) : 'text';
                var allowed = KIND_OPS[kind] || KIND_OPS.text;
                var opList = allowed.map(function (o) { return [o, D.ops[o]]; });
                var noValue = NO_VALUE.indexOf(c.op) >= 0;
                var inputType = (kind === 'date') ? 'date' : 'text';
                return '<div class="qb-row">'
                    + '<select data-f="cond.col" data-g="' + gi + '" data-i="' + ci + '" class="grow">' + colOptions(c.col, { placeholder: 'colonne…' }) + '</select>'
                    + '<select data-f="cond.op" data-g="' + gi + '" data-i="' + ci + '">' + opts(opList, c.op) + '</select>'
                    + (noValue ? '' : '<input type="' + inputType + '" class="grow" data-f="cond.v" data-g="' + gi + '" data-i="' + ci + '" value="' + esc(c.v) + '" placeholder="' + (c.op === 'in' || c.op === 'not_in' ? 'valeur1, valeur2, valeur3' : 'valeur') + '">')
                    + (c.op === 'between' ? '<span>et</span><input type="' + inputType + '" class="grow" data-f="cond.v2" data-g="' + gi + '" data-i="' + ci + '" value="' + esc(c.v2) + '" placeholder="valeur">' : '')
                    + '<button type="button" class="qb-x" data-act="cond-del" data-g="' + gi + '" data-i="' + ci + '" title="Retirer">✕</button></div>';
            }).join('') || '<p class="qb-hint" style="margin:0">Aucune condition : toutes les lignes sont retenues.</p>';
            return '<div class="qb-group"><div class="qb-group-h"><span>Dans ce groupe, retenir les lignes où</span>'
                + '<select data-f="group.mode" data-g="' + gi + '">' + opts([['all', 'TOUTES les conditions sont vraies (ET)'], ['any', 'AU MOINS UNE condition est vraie (OU)']], g.mode) + '</select>'
                + '<span class="ui-spacer"></span><button type="button" class="ui-btn ghost sm" data-act="cond-add" data-g="' + gi + '">+ Condition</button>'
                + (state.groups.length > 1 ? '<button type="button" class="qb-x" data-act="group-del" data-g="' + gi + '" title="Supprimer le groupe">✕</button>' : '') + '</div>' + rows + '</div>';
        }).join('');
        $('qbGroupMode').innerHTML = state.groups.length > 1
            ? '<span>Entre les groupes :</span><select class="qb-add" data-f="group_mode">' + opts([['all', 'TOUS les groupes doivent être vrais (ET)'], ['any', 'AU MOINS UN groupe doit être vrai (OU)']], state.group_mode) + '</select>' : '';
    }

    function renderOrder() {
        var fieldOpts = state.fields.map(function (f, i) { return [('#' + i), 'Colonne ' + (i + 1) + (f.label ? ' — ' + f.label : '')]; });
        $('qbOrder').innerHTML = state.order.map(function (o, i) {
            return '<div class="qb-row"><select data-f="order.col" data-i="' + i + '" class="grow">'
                + (fieldOpts.length ? '<optgroup label="Colonnes du résultat">' + opts(fieldOpts, o.col) + '</optgroup>' : '')
                + colOptions(o.col, { placeholder: 'colonne…' }) + '</select>'
                + '<select data-f="order.dir" data-i="' + i + '">' + opts([['asc', 'Croissant (A → Z, 0 → 9)'], ['desc', 'Décroissant (Z → A, 9 → 0)']], o.dir) + '</select>'
                + '<button type="button" class="qb-x" data-act="order-del" data-i="' + i + '" title="Retirer">✕</button></div>';
        }).join('');
    }

    function renderMisc() { $('qbDistinct').checked = state.distinct; $('qbLimit').value = state.limit; $('qbExportLimit').value = state.export_limit; }
    function render() { renderSource(); renderJoins(); renderFields(); renderGroups(); renderOrder(); renderMisc(); }

    // ------------------------------------------------------------ actions
    function swap(a, i, j) { if (j < 0 || j >= a.length) { return; } var t = a[i]; a[i] = a[j]; a[j] = t; }
    function purge() {
        // retire ce qui référence une table qui n'est plus dans la requête
        var u = used();
        function ok(q) { return !q || q === '*' || /^#/.test(q) || u.indexOf(String(q).split('.')[0]) >= 0; }
        state.fields = state.fields.filter(function (f) { return ok(f.col); });
        state.groups.forEach(function (g) { g.conds = g.conds.filter(function (c) { return ok(c.col); }); });
        state.order = state.order.filter(function (o) { return ok(o.col); });
    }

    form.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-act]') : null;
        if (!b) { return; }
        var act = b.getAttribute('data-act'), i = parseInt(b.getAttribute('data-i'), 10), g = parseInt(b.getAttribute('data-g'), 10);
        if (act === 'join-add') { if (!state.source) { return; } state.joins.push({ type: 'left', table: '', left: '', right: '' }); }
        else if (act === 'join-del') { state.joins.splice(i, 1); purge(); }
        else if (act === 'fields-all') { state.fields = colsOf(state.source).map(function (c) { return { col: state.source + '.' + c.name, agg: '', label: '', export: true }; }); }
        else if (act === 'fields-clear') { state.fields = []; }
        else if (act === 'field-up') { swap(state.fields, i, i - 1); }
        else if (act === 'field-down') { swap(state.fields, i, i + 1); }
        else if (act === 'field-del') { state.fields.splice(i, 1); }
        else if (act === 'group-add') { state.groups.push({ mode: 'all', conds: [] }); }
        else if (act === 'group-del') { state.groups.splice(g, 1); }
        else if (act === 'cond-add') { var first = colsOf(state.source)[0]; state.groups[g].conds.push({ col: first ? state.source + '.' + first.name : '', op: 'eq', v: '', v2: '' }); fixOp(state.groups[g].conds[state.groups[g].conds.length - 1]); }
        else if (act === 'cond-del') { state.groups[g].conds.splice(i, 1); }
        else if (act === 'order-add') { state.order.push({ col: state.fields.length ? '#0' : (colsOf(state.source)[0] ? state.source + '.' + colsOf(state.source)[0].name : ''), dir: 'asc' }); }
        else if (act === 'order-del') { state.order.splice(i, 1); }
        else { return; }
        render();
    });

    function fixOp(c) {
        var allowed = KIND_OPS[c.col ? kindOf(c.col) : 'text'] || KIND_OPS.text;
        if (allowed.indexOf(c.op) < 0) { c.op = allowed[0]; }
    }

    form.addEventListener('change', function (e) {
        var t = e.target, f = t.getAttribute('data-f');
        if (!f && t.id === 'qbFk') {
            var s = D._sug[parseInt(t.value, 10)];
            if (s) { state.joins.push({ type: 'left', table: s.table, left: s.left, right: s.right }); render(); }
            return;
        }
        if (!f && t.id === 'qbFieldAdd') {
            if (t.value) { state.fields.push({ col: t.value, agg: t.value === '*' ? 'count' : '', label: '', export: true }); render(); }
            return;
        }
        if (!f) { return; }
        var i = parseInt(t.getAttribute('data-i'), 10), g = parseInt(t.getAttribute('data-g'), 10), v = t.type === 'checkbox' ? t.checked : t.value;

        if (f === 'source') { state.source = v; state.joins = []; state.fields = []; state.groups = [{ mode: 'all', conds: [] }]; state.order = []; render(); return; }
        if (f === 'join.type') { state.joins[i].type = v; return; }
        if (f === 'join.table') {
            var j = state.joins[i]; j.table = v; j.left = ''; j.right = '';
            var key = D._sug.filter(function (s) { return s.table === v; })[0];
            if (key) { j.left = key.left; j.right = key.right; }
            else { var idCol = colsOf(v).filter(function (c) { return c.name === 'id'; })[0]; if (idCol) { j.right = v + '.id'; } }
            render(); return;
        }
        if (f === 'join.left') { state.joins[i].left = v; return; }
        if (f === 'join.right') { state.joins[i].right = v; return; }
        if (f === 'field.col') { state.fields[i].col = v; if (v === '*') { state.fields[i].agg = 'count'; } return; }
        if (f === 'field.agg') { state.fields[i].agg = v; return; }
        if (f === 'field.label') { state.fields[i].label = v; return; }
        if (f === 'field.export') { state.fields[i].export = v; return; }
        if (f === 'group.mode') { state.groups[g].mode = v; return; }
        if (f === 'group_mode') { state.group_mode = v; return; }
        if (f === 'cond.col') { var c = state.groups[g].conds[i]; var before = c.col ? kindOf(c.col) : ''; c.col = v; var after = v ? kindOf(v) : 'text'; if (before !== after) { c.op = (KIND_OPS[after] || KIND_OPS.text)[0]; } fixOp(c); renderGroups(); return; }
        if (f === 'cond.op') { state.groups[g].conds[i].op = v; renderGroups(); return; }
        if (f === 'cond.v') { state.groups[g].conds[i].v = v; return; }
        if (f === 'cond.v2') { state.groups[g].conds[i].v2 = v; return; }
        if (f === 'order.col') { state.order[i].col = v; return; }
        if (f === 'order.dir') { state.order[i].dir = v; return; }
        if (f === 'distinct') { state.distinct = v; return; }
        if (f === 'limit') { state.limit = parseInt(v, 10) || 100; return; }
        if (f === 'export_limit') { state.export_limit = v; return; }
    });
    form.addEventListener('input', function (e) {
        var t = e.target, f = t.getAttribute('data-f');
        if (!f) { return; }
        var i = parseInt(t.getAttribute('data-i'), 10), g = parseInt(t.getAttribute('data-g'), 10);
        if (f === 'field.label') { state.fields[i].label = t.value; }
        if (f === 'cond.v') { state.groups[g].conds[i].v = t.value; }
        if (f === 'cond.v2') { state.groups[g].conds[i].v2 = t.value; }
        if (f === 'limit') { state.limit = parseInt(t.value, 10) || 100; }
        if (f === 'export_limit') { state.export_limit = t.value; }
    });

    form.addEventListener('submit', function () { $('qbConfig').value = JSON.stringify(state); });

    window.QB = { state: function () { return state; } };
    render();
})();
@endverbatim
</script>
</body>
</html>

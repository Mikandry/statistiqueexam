@verbatim
(function () {
    'use strict';

    var DATA = JSON.parse(document.getElementById('data').textContent);
    var C = DATA.centres || [];
    var META = DATA.meta;
    var PAL = ['#2aa89c', '#6b8cf0', '#f0b44f', '#9a86f0', '#ee7b8e', '#4fb8d0', '#8cc152', '#e87fb4', '#8a97ab', '#f08d57'];
    var PAGE = 25;
    var state = { dren: '', cisco: '', q: '', tab: 'dren', metric: 'n', sort: { key: 'n', dir: -1 }, page: 0 };

    function $(id) { return document.getElementById(id); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fmt(n) { return n == null ? '—' : Math.round(n).toLocaleString('fr-FR'); }
    function fmt1(n) { return n == null ? '—' : (Math.round(n * 10) / 10).toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }); }
    function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function cut(s, n) { s = String(s); return s.length > n ? s.slice(0, n - 1) + '…' : s; }
    function keys(o) { return Object.keys(o || {}); }

    var METRICS = { n: 'Candidats', s: 'Salles', h: 'Handicap' };

    // ---------------------------------------------------------------- données
    function filtered() {
        var q = norm(state.q);
        return C.filter(function (c) {
            if (state.dren && c.d !== state.dren) { return false; }
            if (state.cisco && (c.d + '|' + c.c) !== state.cisco) { return false; }
            if (q && norm(c.e + ' ' + c.c + ' ' + c.d + ' ' + c.cc).indexOf(q) < 0) { return false; }
            return true;
        });
    }

    function group(rows, keyFn, build) {
        var map = {}; var order = [];
        rows.forEach(function (c) {
            var k = keyFn(c);
            if (!map[k]) { map[k] = build(c); map[k].n = 0; map[k].s = 0; map[k].h = 0; map[k].ce = 0; map[k].ccs = {}; map[k].ciscos = {}; map[k].pg = {}; order.push(k); }
            var g = map[k];
            keys(c.pg).forEach(function (p) { g.pg[p] = (g.pg[p] || 0) + c.pg[p]; });
            g.n += c.n; g.s += c.s; g.h += c.h; g.ce += 1; g.ccs[c.d + '|' + c.c + '|' + c.cc] = 1; g.ciscos[c.d + '|' + c.c] = 1;
        });
        return order.map(function (k) { var g = map[k]; g.key = k; g.cc = keys(g.ccs).length; g.nc = keys(g.ciscos).length; return g; });
    }

    function withPrev(groups, lookup) {
        var usable = !state.q && META.has_prev;
        groups.forEach(function (g) {
            var p = usable ? lookup(g) : null;
            g.pn = p && p.n != null ? p.n : null;
            g.ps = p && p.s != null ? p.s : null;
            g.diff = g.pn != null ? g.n - g.pn : null;
            g.pct = (g.pn != null && g.pn > 0) ? (g.n - g.pn) / g.pn * 100 : null;
        });
        return groups;
    }

    function groupsDren(rows) { return withPrev(group(rows, function (c) { return c.d; }, function (c) { return { name: c.d, d: c.d }; }), function (g) { return DATA.prev_dren[g.d]; }); }
    function groupsCisco(rows) { return withPrev(group(rows, function (c) { return c.d + '|' + c.c; }, function (c) { return { name: c.c, d: c.d, c: c.c }; }), function (g) { return DATA.prev_cisco[g.d + '|' + g.c]; }); }
    function centreRows(rows) {
        return rows.map(function (c) {
            var usable = !state.q && META.has_prev && META.prev_level === 'centre' && c.pn != null;
            var o = { name: c.e, d: c.d, c: c.c, e: c.e, cc: c.cc, n: c.n, s: c.s, h: c.h, ce: 1, pg: c.pg || {} };
            o.pn = usable ? c.pn : null; o.ps = usable ? c.ps : null;
            o.diff = o.pn != null ? o.n - o.pn : null;
            o.pct = (o.pn != null && o.pn > 0) ? (o.n - o.pn) / o.pn * 100 : null;
            return o;
        });
    }

    function totals(rows) {
        var t = { n: 0, s: 0, h: 0, x: 0, ce: rows.length, cc: {}, ci: {}, dr: {}, l: {}, ht: {}, pg: {}, cg: {} };
        rows.forEach(function (c) {
            t.n += c.n; t.s += c.s; t.h += c.h; t.x += (c.x || 0);
            t.cc[c.d + '|' + c.c + '|' + c.cc] = 1; t.ci[c.d + '|' + c.c] = 1; t.dr[c.d] = 1;
            keys(c.l).forEach(function (k) { t.l[k] = (t.l[k] || 0) + c.l[k]; });
            keys(c.ht).forEach(function (k) { t.ht[k] = (t.ht[k] || 0) + c.ht[k]; });
            keys(c.pg).forEach(function (k) { t.pg[k] = (t.pg[k] || 0) + c.pg[k]; });
            keys(c.cg).forEach(function (k) { t.cg[k] = (t.cg[k] || 0) + c.cg[k]; });
        });
        return t;
    }

    function previousTotals() {
        if (state.q || !META.has_prev) { return null; }
        if (state.cisco) { return DATA.prev_cisco[state.cisco] || null; }
        if (state.dren) { return DATA.prev_dren[state.dren] || null; }
        var p = DATA.previous || {};
        return { n: p.candidats, s: p.salles, ce: p.centres_ecrit, cc: p.centres_correction, h: p.handicap, x: p.eps_inaptes };
    }

    function delta(cur, prev) {
        if (prev == null || cur == null) { return { txt: '', cls: '' }; }
        var d = cur - prev; var pct = prev > 0 ? ' (' + (d > 0 ? '+' : '') + fmt1(d / prev * 100) + ' %)' : '';
        return { txt: (d > 0 ? '+' : '') + fmt(d) + pct + ' vs ' + META.annee_prev, cls: d > 0 ? 'up' : (d < 0 ? 'down' : '') };
    }

    // ---------------------------------------------------------------- graphiques SVG
    function svgOpen(w, h) { return '<svg viewBox="0 0 ' + w + ' ' + h + '" width="100%" role="img" xmlns="http://www.w3.org/2000/svg" font-family="system-ui, sans-serif">'; }
    function txt(x, y, t, size, fill, anchor, extra) { return '<text x="' + x + '" y="' + y + '" font-size="' + size + '" fill="' + fill + '" text-anchor="' + (anchor || 'start') + '"' + (extra || '') + '>' + esc(t) + '</text>'; }
    function legend(series, x, y) {
        if (series.length < 2) { return ''; }
        var s = ''; var cx = x;
        series.forEach(function (se, i) { s += '<rect x="' + cx + '" y="' + (y - 9) + '" width="11" height="11" fill="' + PAL[i % PAL.length] + '"/>' + txt(cx + 16, y + 1, se.name, 11, '#334155'); cx += 40 + 7 * String(se.name).length; });
        return s;
    }
    function nums(series) { var a = [0]; series.forEach(function (s) { s.values.forEach(function (v) { if (v != null) { a.push(v); } }); }); return a; }

    function hbar(labels, series) {
        if (!labels.length) { return '<p class="muted">Aucune donnée.</p>'; }
        var W = 760, k = series.length, rowH = 15 * k + 9, top = k > 1 ? 28 : 6, left = 220, right = 70, n = labels.length, H = top + n * rowH + 8;
        var a = nums(series); var mn = Math.min.apply(null, a), mx = Math.max.apply(null, a); var span = (mx - mn) || 1;
        var x = function (v) { return left + (W - left - right) * (v - mn) / span; };
        var z = x(0); var s = svgOpen(W, H) + legend(series, left, 12);
        labels.forEach(function (lb, i) {
            var y = top + i * rowH;
            s += txt(left - 8, y + rowH / 2 + 3, cut(lb, 34), 11, '#334155', 'end');
            series.forEach(function (se, j) {
                var v = se.values[i]; if (v == null) { return; }
                var vx = x(v); var bx = Math.min(vx, z); var bw = Math.max(1, Math.abs(vx - z)); var by = y + 3 + j * 15;
                s += '<rect x="' + bx.toFixed(1) + '" y="' + by + '" width="' + bw.toFixed(1) + '" height="12" rx="2" fill="' + PAL[j % PAL.length] + '"/>';
                s += txt(v >= 0 ? (bx + bw + 4).toFixed(1) : (bx - 4).toFixed(1), by + 10, fmt(v), 10, '#334155', v >= 0 ? 'start' : 'end');
            });
        });
        return s + '<line x1="' + z.toFixed(1) + '" y1="' + top + '" x2="' + z.toFixed(1) + '" y2="' + (H - 6) + '" stroke="#94a3b8"/></svg>';
    }

    function vbar(labels, series) {
        if (!labels.length) { return '<p class="muted">Aucune donnée.</p>'; }
        var W = 760, H = 300, L = 60, R = 14, T = series.length > 1 ? 32 : 14, B = labels.length > 6 ? 84 : 36, n = labels.length, k = series.length;
        var a = nums(series); var mn = Math.min.apply(null, a), mx = Math.max.apply(null, a); var span = (mx - mn) || 1;
        var y = function (v) { return T + (H - T - B) * (mx - v) / span; };
        var gw = (W - L - R) / n, bw = Math.max(3, gw * 0.7 / k); var s = svgOpen(W, H) + legend(series, L, 12);
        for (var t = 0; t <= 4; t++) { var v = mn + span * t / 4; s += '<line x1="' + L + '" y1="' + y(v).toFixed(1) + '" x2="' + (W - R) + '" y2="' + y(v).toFixed(1) + '" stroke="#e2e8f0"/>' + txt(L - 6, y(v) + 3, fmt(v), 10, '#64748b', 'end'); }
        series.forEach(function (se, j) {
            labels.forEach(function (lb, i) {
                var val = se.values[i]; if (val == null) { return; }
                var bx = L + i * gw + (gw - bw * k) / 2 + j * bw; var vy = y(val), z = y(0);
                s += '<rect x="' + bx.toFixed(1) + '" y="' + Math.min(vy, z).toFixed(1) + '" width="' + (bw - 1).toFixed(1) + '" height="' + Math.max(1, Math.abs(z - vy)).toFixed(1) + '" fill="' + PAL[j % PAL.length] + '"/>';
            });
        });
        labels.forEach(function (lb, i) {
            var cx = L + i * gw + gw / 2;
            s += labels.length > 6 ? txt(cx, H - B + 14, cut(lb, 16), 10, '#334155', 'end', ' transform="rotate(-35 ' + cx.toFixed(1) + ' ' + (H - B + 14) + ')"') : txt(cx, H - B + 16, cut(lb, 18), 11, '#334155', 'middle');
        });
        return s + '</svg>';
    }

    function donut(labels, values) {
        var tot = values.reduce(function (a, b) { return a + b; }, 0);
        if (!tot) { return '<p class="muted">Aucune donnée.</p>'; }
        var W = 760, H = Math.max(240, 40 + labels.length * 22), cx = 130, cy = H / 2, R = Math.min(105, H / 2 - 12), r = R * 0.56, a0 = -Math.PI / 2;
        var s = svgOpen(W, H);
        labels.forEach(function (lb, i) {
            var v = values[i]; if (!v) { return; }
            var sw = v / tot * Math.PI * 2; var a1 = a0 + sw; var big = sw > Math.PI ? 1 : 0;
            if (v === tot) { s += '<circle cx="' + cx + '" cy="' + cy + '" r="' + R + '" fill="' + PAL[i % PAL.length] + '"/>'; }
            else {
                var p = function (rr, aa) { return (cx + rr * Math.cos(aa)).toFixed(1) + ' ' + (cy + rr * Math.sin(aa)).toFixed(1); };
                s += '<path d="M ' + p(R, a0) + ' A ' + R + ' ' + R + ' 0 ' + big + ' 1 ' + p(R, a1) + ' L ' + p(r, a1) + ' A ' + r + ' ' + r + ' 0 ' + big + ' 0 ' + p(r, a0) + ' Z" fill="' + PAL[i % PAL.length] + '" stroke="#fff" stroke-width="1.5"/>';
            }
            a0 = a1;
        });
        s += '<circle cx="' + cx + '" cy="' + cy + '" r="' + (r - 1) + '" fill="#fff"/>' + txt(cx, cy, fmt(tot), 16, '#0f172a', 'middle', ' font-weight="700"') + txt(cx, cy + 15, 'total', 10, '#64748b', 'middle');
        var ly = Math.max(20, (H - labels.length * 22) / 2 + 12);
        labels.forEach(function (lb, i) {
            s += '<rect x="290" y="' + (ly - 10 + i * 22) + '" width="12" height="12" fill="' + PAL[i % PAL.length] + '"/>' + txt(310, ly + i * 22, cut(lb, 34) + ' — ' + fmt(values[i]) + ' (' + fmt1(values[i] / tot * 100) + ' %)', 12, '#334155');
        });
        return s + '</svg>';
    }

    function lineChart(labels, values) {
        if (labels.length < 2) { return '<p class="muted">Pas assez d\'années pour une courbe.</p>'; }
        var W = 760, H = 280, L = 70, R = 24, T = 20, B = 40, n = labels.length;
        var mn = Math.min.apply(null, values.concat([0])), mx = Math.max.apply(null, values); var span = (mx - mn) || 1;
        var x = function (i) { return L + (W - L - R) * i / (n - 1); }; var y = function (v) { return T + (H - T - B) * (mx - v) / span; };
        var s = svgOpen(W, H); var pts = [];
        for (var t = 0; t <= 4; t++) { var v = mn + span * t / 4; s += '<line x1="' + L + '" y1="' + y(v).toFixed(1) + '" x2="' + (W - R) + '" y2="' + y(v).toFixed(1) + '" stroke="#e2e8f0"/>' + txt(L - 6, y(v) + 3, fmt(v), 10, '#64748b', 'end'); }
        values.forEach(function (v, i) { pts.push(x(i).toFixed(1) + ',' + y(v).toFixed(1)); });
        s += '<polyline fill="none" stroke="' + PAL[0] + '" stroke-width="3" points="' + pts.join(' ') + '"/>';
        values.forEach(function (v, i) { s += '<circle cx="' + x(i).toFixed(1) + '" cy="' + y(v).toFixed(1) + '" r="4" fill="' + PAL[0] + '"/>' + txt(x(i), y(v) - 10, fmt(v), 10, '#334155', 'middle') + txt(x(i), H - 14, labels[i], 11, '#334155', 'middle'); });
        return s + '</svg>';
    }

    // ---------------------------------------------------------------- rendu
    function renderKpis(rows) {
        var t = totals(rows), p = previousTotals();
        var items = [
            ['Candidats', fmt(t.n), p ? delta(t.n, p.n) : null],
            ['Salles', fmt(t.s), p ? delta(t.s, p.s) : null],
            ["Centres d'écrit", fmt(t.ce), p && p.ce != null ? delta(t.ce, p.ce) : null],
            ['Centres de correction', fmt(keys(t.cc).length), p && p.cc != null ? delta(keys(t.cc).length, p.cc) : null],
            ['CISCO', fmt(keys(t.ci).length), null],
            ['DREN', fmt(keys(t.dr).length), null],
            ['Handicap', fmt(t.h), p && p.h != null ? delta(t.h, p.h) : null]
        ];
        if (META.type === 'BEPC') { items.push(['Inaptes EPS', fmt(t.x), p && p.x != null ? delta(t.x, p.x) : null]); }
        keys(t.pg).sort().forEach(function (k) { items.push(['Programme ' + k, fmt(t.pg[k]), null]); });
        var pcodes = keys(DATA.programmes);
        if (pcodes.length > 1 && keys(t.pg).length) { var gap = (t.pg[pcodes[0]] || 0) - (t.pg[pcodes[1]] || 0); items.push(['Écart ' + pcodes[0] + ' − ' + pcodes[1], (gap > 0 ? '+' : '') + fmt(gap), null]); }
        items.push(['Candidats / salle', t.s ? fmt1(t.n / t.s) : '—', null]);
        $('kpis').innerHTML = items.map(function (it) {
            var d = it[2];
            return '<div class="kpi"><div class="kl">' + esc(it[0]) + '</div><div class="kv">' + it[1] + '</div>' + (d && d.txt ? '<div class="ks ' + d.cls + '">' + esc(d.txt) + '</div>' : '') + '</div>';
        }).join('');
        return t;
    }


    function renderProgrammes(groups, t, scope) {
        var codes = keys(DATA.programmes), section = $('progSection');
        var has = codes.length > 0 && keys(t.pg).length > 0;
        if (section) { section.style.display = has ? '' : 'none'; }
        if (!has) { return; }
        var P1 = codes[0], P2 = codes[1];
        function sum(g) { return ((g.pg || {})[P1] || 0) + ((g.pg || {})[P2] || 0); }
        var top = groups.slice().sort(function (a, b) { return sum(b) - sum(a); }).slice(0, 15);
        var names = top.map(function (g) { return g.name; });
        var series = [{ name: P1, values: top.map(function (g) { return (g.pg || {})[P1] || 0; }) }];
        if (P2) { series.push({ name: P2, values: top.map(function (g) { return (g.pg || {})[P2] || 0; }) }); }
        $('t5').textContent = 'Candidats ' + P1 + (P2 ? ' et ' + P2 : '') + ' ' + scope;
        $('chart5').innerHTML = hbar(names, series);
        if (P2) {
            $('t6').textContent = 'Écart ' + P1 + ' − ' + P2 + ' ' + scope;
            $('chart6').innerHTML = hbar(names, [{ name: 'Écart', values: top.map(function (g) { return ((g.pg || {})[P1] || 0) - ((g.pg || {})[P2] || 0); }) }]);
        } else { $('t6').textContent = 'Écart'; $('chart6').innerHTML = '<p class="muted">Un seul programme configuré.</p>'; }

        function detail(P, tid, cid) {
            if (!P) { $(tid).textContent = ''; $(cid).innerHTML = ''; return; }
            var cats = (DATA.cats || []).filter(function (c) { return c.programme === P && (t.cg[c.code] || 0) > 0; });
            var total = cats.reduce(function (a, c) { return a + t.cg[c.code]; }, 0);
            $(tid).textContent = 'Programme ' + P + ' : options et langues' + (total ? ' — ' + fmt(total) + ' candidat(s)' : '');
            $(cid).innerHTML = cats.length ? donut(cats.map(function (c) { return (c.option ? 'Option ' + c.option + ' · ' : '') + c.label; }), cats.map(function (c) { return t.cg[c.code]; })) : '<p class="muted">Aucune donnée pour ce programme.</p>';
        }
        detail(P1, 't7', 'chart7');
        detail(P2, 't8', 'chart8');
    }
    function renderCharts(rows, t) {
        var m = state.metric, label = METRICS[m];
        var groups, title;
        if (!state.dren) { groups = groupsDren(rows); title = label + ' par DREN'; }
        else if (!state.cisco) { groups = groupsCisco(rows); title = label + ' par CISCO — ' + state.dren; }
        else { groups = centreRows(rows); title = label + ' par centre — ' + state.cisco.split('|')[1]; }
        groups.sort(function (a, b) { return b[m] - a[m]; });
        var top = groups.slice(0, 15);
        var series = [{ name: String(META.annee), values: top.map(function (g) { return g[m]; }) }];
        var hasPrev = m !== 'h' && top.some(function (g) { return g.pn != null; });
        if (hasPrev) { series.push({ name: String(META.annee_prev), values: top.map(function (g) { return m === 'n' ? g.pn : g.ps; }) }); }
        $('t1').textContent = title + (groups.length > 15 ? ' (15 premiers)' : '');
        renderProgrammes(groups, t, !state.dren ? 'par DREN' : (!state.cisco ? 'par CISCO' : 'par centre'));
        $('chart1').innerHTML = hbar(top.map(function (g) { return g.name; }), series);

        // langues (BEPC) ou taille des centres (CEPE)
        var lk = keys(t.l);
        if (META.type === 'BEPC' && lk.length) {
            lk.sort(function (a, b) { return t.l[b] - t.l[a]; });
            $('t2').textContent = 'Candidats par langue / option';
            $('chart2').innerHTML = donut(lk, lk.map(function (k) { return t.l[k]; }));
        } else {
            var bins = [['< 50', 0, 49], ['50–99', 50, 99], ['100–199', 100, 199], ['200–399', 200, 399], ['400 et +', 400, 1e9]];
            $('t2').textContent = 'Centres selon leur nombre de candidats';
            $('chart2').innerHTML = vbar(bins.map(function (b) { return b[0]; }), [{ name: 'Centres', values: bins.map(function (b) { return rows.filter(function (c) { return c.n >= b[1] && c.n <= b[2]; }).length; }) }]);
        }

        var hk = keys(t.ht).sort(function (a, b) { return t.ht[b] - t.ht[a]; });
        $('t3').textContent = 'Handicap par type' + (t.h ? ' — ' + fmt(t.h) + ' candidat(s)' : '');
        $('chart3').innerHTML = hk.length ? hbar(hk, [{ name: 'Candidats', values: hk.map(function (k) { return t.ht[k]; }) }]) : '<p class="muted">Aucun candidat en situation de handicap déclaré pour cette sélection.</p>';

        // évolution
        var withPct = groups.filter(function (g) { return g.pct != null; }).sort(function (a, b) { return b.pct - a.pct; }).slice(0, 15);
        if (withPct.length) {
            $('t4').textContent = 'Évolution des candidats (%) vs ' + META.annee_prev;
            $('chart4').innerHTML = hbar(withPct.map(function (g) { return g.name; }), [{ name: '%', values: withPct.map(function (g) { return Math.round(g.pct * 10) / 10; }) }]);
        } else if (DATA.trend && !state.dren && !state.q) {
            var ty = keys(DATA.trend);
            $('t4').textContent = 'Candidats par année';
            $('chart4').innerHTML = lineChart(ty, ty.map(function (y) { return DATA.trend[y]; }));
        } else {
            $('t4').textContent = 'Évolution';
            $('chart4').innerHTML = '<p class="muted">Aucune donnée de l\'année précédente pour cette sélection.</p>';
        }
    }

    var COLS = {
        dren: [['name', 'DREN', 'text'], ['nc', 'CISCO', 'int'], ['ce', 'Centres', 'int'], ['s', 'Salles', 'int'], ['n', 'Candidats', 'int'], ['h', 'Handicap', 'int']],
        cisco: [['d', 'DREN', 'text'], ['name', 'CISCO', 'text'], ['ce', 'Centres', 'int'], ['s', 'Salles', 'int'], ['n', 'Candidats', 'int'], ['h', 'Handicap', 'int']],
        centre: [['d', 'DREN', 'text'], ['c', 'CISCO', 'text'], ['cc', 'Centre de correction', 'text'], ['e', "Centre d'écrit", 'text'], ['s', 'Salles', 'int'], ['n', 'Candidats', 'int'], ['h', 'Handicap', 'int']]
    };
    var PREV_COLS = [['pn', 'N-1', 'int'], ['diff', 'Écart', 'delta'], ['pct', '%', 'pct']];
    var current = [];

    function tableData(rows) {
        var data = state.tab === 'dren' ? groupsDren(rows) : (state.tab === 'cisco' ? groupsCisco(rows) : centreRows(rows));
        var cols = COLS[state.tab].slice();
        if (META.has_prev && (state.tab !== 'centre' || META.prev_level === 'centre') && !state.q) { cols = cols.concat(PREV_COLS); }
        var k = state.sort.key, dir = state.sort.dir;
        if (!cols.some(function (c) { return c[0] === k; })) { k = 'n'; }
        data.sort(function (a, b) {
            var x = a[k], y = b[k];
            if (x == null && y == null) { return 0; } if (x == null) { return 1; } if (y == null) { return -1; }
            return (typeof x === 'string' ? x.localeCompare(y, 'fr') : x - y) * dir;
        });
        return { data: data, cols: cols };
    }

    function cell(v, f) {
        if (f === 'text') { return esc(v); }
        if (v == null) { return '<span class="muted">—</span>'; }
        if (f === 'int') { return fmt(v); }
        if (f === 'delta') { return '<span class="' + (v > 0 ? 'up' : (v < 0 ? 'down' : '')) + '">' + (v > 0 ? '+' : '') + fmt(v) + '</span>'; }
        if (f === 'pct') { return '<span class="' + (v > 0 ? 'up' : (v < 0 ? 'down' : '')) + '">' + (v > 0 ? '+' : '') + fmt1(v) + ' %</span>'; }
        return esc(v);
    }

    function renderTable(rows) {
        var td = tableData(rows); current = td;
        var pages = Math.max(1, Math.ceil(td.data.length / PAGE)); if (state.page >= pages) { state.page = pages - 1; }
        var slice = td.data.slice(state.page * PAGE, state.page * PAGE + PAGE);
        var head = '<tr>' + td.cols.map(function (c) {
            var on = state.sort.key === c[0];
            return '<th class="' + (c[2] === 'text' ? '' : 'r') + (on ? ' on' : '') + '" data-sort="' + c[0] + '">' + esc(c[1]) + (on ? (state.sort.dir > 0 ? ' ▲' : ' ▼') : '') + '</th>';
        }).join('') + '</tr>';
        var body = slice.map(function (r) {
            return '<tr>' + td.cols.map(function (c) { return '<td class="' + (c[2] === 'text' ? '' : 'r') + '">' + cell(r[c[0]], c[2]) + '</td>'; }).join('') + '</tr>';
        }).join('') || '<tr><td colspan="' + td.cols.length + '" class="muted">Aucun résultat.</td></tr>';
        $('tbl').innerHTML = '<thead>' + head + '</thead><tbody>' + body + '</tbody>';
        $('pager').innerHTML = '<button data-page="-1"' + (state.page === 0 ? ' disabled' : '') + '>‹ Précédent</button><span>Page ' + (state.page + 1) + ' / ' + pages + ' — ' + fmt(td.data.length) + ' ligne(s)</span><button data-page="1"' + (state.page >= pages - 1 ? ' disabled' : '') + '>Suivant ›</button>';
        var tabs = $('tabs'); if (tabs) { tabs.innerHTML = [['dren', 'Par DREN'], ['cisco', 'Par CISCO'], ['centre', 'Par centre']].map(function (t) { return '<button class="' + (state.tab === t[0] ? 'on' : '') + '" data-tab="' + t[0] + '">' + t[1] + '</button>'; }).join(''); }
    }

    function renderFilters() {
        var drens = []; var seen = {};
        C.forEach(function (c) { if (!seen[c.d]) { seen[c.d] = 1; drens.push(c.d); } });
        drens.sort(function (a, b) { return a.localeCompare(b, 'fr'); });
        $('fDren').innerHTML = '<option value="">Toutes les DREN</option>' + drens.map(function (d) { return '<option value="' + esc(d) + '"' + (state.dren === d ? ' selected' : '') + '>' + esc(d) + '</option>'; }).join('');
        var cs = []; var s2 = {};
        C.forEach(function (c) { if ((!state.dren || c.d === state.dren) && !s2[c.d + '|' + c.c]) { s2[c.d + '|' + c.c] = 1; cs.push([c.d + '|' + c.c, c.c]); } });
        cs.sort(function (a, b) { return a[1].localeCompare(b[1], 'fr'); });
        $('fCisco').innerHTML = '<option value="">Toutes les CISCO</option>' + cs.map(function (c) { return '<option value="' + esc(c[0]) + '"' + (state.cisco === c[0] ? ' selected' : '') + '>' + esc(c[1]) + '</option>'; }).join('');
    }

    function render() {
        var rows = filtered();
        var t = renderKpis(rows);
        renderCharts(rows, t);
        renderTable(rows);
        $('scope').textContent = (META.scope || 'National') + (state.dren ? ' › ' + state.dren : '') + (state.cisco ? ' › ' + state.cisco.split('|')[1] : '') + ' — ' + fmt(rows.length) + ' centre(s)';
    }

    function exportCsv() {
        var td = current; if (!td || !td.cols) { return; }
        var lines = [td.cols.map(function (c) { return '"' + c[1].replace(/"/g, '""') + '"'; }).join(';')];
        td.data.forEach(function (r) {
            lines.push(td.cols.map(function (c) { var v = r[c[0]]; return v == null ? '' : (c[2] === 'text' ? '"' + String(v).replace(/"/g, '""') + '"' : String(Math.round(v * 10) / 10).replace('.', ',')); }).join(';'));
        });
        var blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'tableau-' + state.tab + '-' + META.type + '-' + META.annee + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    // ---------------------------------------------------------------- événements
    function on(id, ev, fn) { var el = $(id); if (el) { el.addEventListener(ev, fn); } }
    on('fDren', 'change', function (e) { state.dren = e.target.value; state.cisco = ''; state.page = 0; renderFilters(); render(); });
    on('fCisco', 'change', function (e) { state.cisco = e.target.value; state.page = 0; render(); });
    on('fQ', 'input', function (e) { state.q = e.target.value; state.page = 0; render(); });
    on('fMetric', 'change', function (e) { state.metric = e.target.value; render(); });
    on('fReset', 'click', function () { state.dren = ''; state.cisco = ''; state.q = ''; state.page = 0; $('fQ').value = ''; renderFilters(); render(); });
    on('btnCsv', 'click', exportCsv);
    on('btnPrint', 'click', function () { window.print(); });
    on('tbl', 'click', function (e) {
        var th = e.target.closest ? e.target.closest('th') : null; if (!th || !th.getAttribute('data-sort')) { return; }
        var k = th.getAttribute('data-sort'); state.sort = { key: k, dir: state.sort.key === k ? -state.sort.dir : -1 }; state.page = 0; renderTable(filtered());
    });
    on('pager', 'click', function (e) { var b = e.target.closest ? e.target.closest('button') : null; if (!b || b.disabled) { return; } state.page += parseInt(b.getAttribute('data-page'), 10); renderTable(filtered()); });
    on('tabs', 'click', function (e) { var b = e.target.closest ? e.target.closest('button') : null; if (!b) { return; } state.tab = b.getAttribute('data-tab'); state.page = 0; state.sort = { key: 'n', dir: -1 }; renderTable(filtered()); });

    renderFilters();
    render();
})();
@endverbatim

/*
 * Controle de Horas — Painel de horas extras (painel.php).
 * Tudo filtra tudo: período (linha do tempo: clique num mês ou arraste), departamentos, tipos de hora extra (legenda)
 * e pessoa (busca). Dados em #hx-dados: rows = [competência, funcionário, evento, departamento, horas, valor].
 */
(function () {
  'use strict';
  var el = document.getElementById('hx-dados'); if (!el) return;
  var D; try { D = JSON.parse(el.textContent); } catch (e) { return; }
  if (!D.rows || !D.rows.length) return;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var nf = function (v, d) { return (v || 0).toLocaleString('pt-BR', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }); };
  var brl = function (v) { return 'R$ ' + nf(v, 2); };
  var brlC = function (v) { v = v || 0; return Math.abs(v) >= 1e6 ? 'R$ ' + nf(v / 1e6, 2) + ' mi' : Math.abs(v) >= 1e4 ? 'R$ ' + nf(v / 1e3, 1) + ' mil' : brl(v); };
  var hh = function (h) { return nf(h, 1) + ' h'; };
  var MES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
  var MESL = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  var rot = function (i) { var ym = D.meses[i]; return MES[+ym.slice(5, 7) - 1] + '/' + ym.slice(2, 4); };
  var rotL = function (i) { var ym = D.meses[i]; return MESL[+ym.slice(5, 7) - 1] + '/' + ym.slice(0, 4); };
  var TIPOS = { '50': ['Horas extras 50%', '#ee7d63'], '100': ['Horas extras 100%', '#c2354a'], ant: ['Mês anterior', '#7d8ca8'], dsr: ['Reflexo no DSR', '#c9a86a'], out: ['Outros', '#98a2ad'] };
  var ORDEM = ['50', '100', 'ant', 'dsr', 'out'];
  var tiposPresentes = ORDEM.filter(function (t) { return D.eventos.some(function (e) { return e[2] === t; }); });
  var NM = D.meses.length, NF = D.funs.length, ND = D.deptos.length;
  var css = function (v) { return getComputedStyle(document.documentElement).getPropertyValue(v).trim(); };
  var escuro = function () { return window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches; };

  // ---------------------------------------------------------------- estado
  var S = { a: NM - 1, b: NM - 1, deps: {}, tipos: {}, fun: null, medida: 'v', pesF: 'todos', busca: '', verPes: 30 };
  tiposPresentes.forEach(function (t) { S.tipos[t] = true; });
  var temDep = function () { for (var k in S.deps) return true; return false; };

  // ---------------------------------------------------------------- agregações
  // cubo[m][f] = {v, h(50+100), t: {tipo: v}, th: {tipo: h}} respeitando departamentos e tipos (sem o período)
  var cubo;
  var montarCubo = function () {
    cubo = [];
    for (var m = 0; m < NM; m++) cubo.push({});
    D.rows.forEach(function (r) {
      var tipo = D.eventos[r[2]][2];
      if (!S.tipos[tipo]) return;
      if (temDep() && !S.deps[r[3]]) return;
      var c = cubo[r[0]][r[1]] || (cubo[r[0]][r[1]] = { v: 0, h: 0, t: {}, th: {}, d: r[3] });
      c.v += r[5]; c.t[tipo] = (c.t[tipo] || 0) + r[5]; c.th[tipo] = (c.th[tipo] || 0) + r[4];
      if (tipo === '50' || tipo === '100') c.h += r[4];
      c.d = r[3];
    });
  };
  var mes = function (m) {   // totais de uma competência
    var o = { v: 0, h: 0, p: 0, t: {}, th: {} };
    var c = cubo[m]; if (!c) return o;
    for (var f in c) { var x = c[f]; o.v += x.v; o.h += x.h; if (x.v > 0) o.p++; for (var t in x.t) { o.t[t] = (o.t[t] || 0) + x.t[t]; o.th[t] = (o.th[t] || 0) + x.th[t]; } }
    return o;
  };
  var periodo = function (a, b) {   // por funcionário e por departamento, num intervalo
    var o = { v: 0, h: 0, t: {}, th: {}, porF: {}, porD: {}, meses: 0 };
    if (a < 0) a = 0;
    for (var m = a; m <= b; m++) {
      if (m < 0 || m >= NM) continue; o.meses++;
      var c = cubo[m];
      for (var f in c) {
        var x = c[f];
        var pf = o.porF[f] || (o.porF[f] = { v: 0, h: 0, t: {}, d: x.d });
        pf.v += x.v; pf.h += x.h; pf.d = x.d;
        var pd = o.porD[x.d] || (o.porD[x.d] = { v: 0, h: 0, t: {}, f: {} });
        pd.v += x.v; pd.h += x.h; pd.f[f] = 1;
        o.v += x.v; o.h += x.h;
        for (var t in x.t) { o.t[t] = (o.t[t] || 0) + x.t[t]; o.th[t] = (o.th[t] || 0) + x.th[t]; pf.t[t] = (pf.t[t] || 0) + x.t[t]; pd.t[t] = (pd.t[t] || 0) + x.t[t]; }
      }
    }
    o.p = Object.keys(o.porF).filter(function (f) { return o.porF[f].v > 0; }).length;
    return o;
  };
  var custoHora = function (o) { var hv = (o.t['50'] || 0) + (o.t['100'] || 0), h = (o.th['50'] || 0) + (o.th['100'] || 0); return h > 0 ? hv / h : 0; };
  // habitual: fez hora extra (50%/100%) em todas as 6 competências até b
  var habituais = function (b) {
    var n = 6, ok = {};
    if (b - n + 1 < 0) return ok;
    for (var f = 0; f < NF; f++) {
      var todas = true;
      for (var m = b - n + 1; m <= b; m++) { var x = cubo[m][f]; if (!x || x.h <= 0) { todas = false; break; } }
      if (todas) ok[f] = true;
    }
    return ok;
  };
  // solicitações aprovadas (minutos) por competência e funcionário
  var SOL = [];
  for (var i = 0; i < NM; i++) SOL.push({});
  (D.sol || []).forEach(function (s) { SOL[s[0]][s[1]] = (SOL[s[0]][s[1]] || 0) + s[2]; });
  var temSol = (D.sol || []).length > 0;
  var solPeriodo = function (f, a, b) { var t = 0; for (var m = Math.max(0, a); m <= b; m++) t += SOL[m][f] || 0; return t / 60; };

  // ---------------------------------------------------------------- linha do tempo
  var tempo = $('[data-hx-tempo]');
  var desenharTempo = function () {
    var tot = []; for (var m = 0; m < NM; m++) tot.push(mes(m)[S.medida === 'h' ? 'h' : S.medida === 'p' ? 'p' : 'v']);
    var max = Math.max.apply(null, tot.concat([1]));
    tempo.innerHTML = tot.map(function (v, m) {
      var dentro = m >= S.a && m <= S.b, ano = D.meses[m].slice(5, 7) === '01' || m === 0;
      return '<button type="button" class="hx-t' + (dentro ? ' on' : '') + (ano ? ' ano' : '') + '" data-m="' + m + '" title="' + esc(rotL(m)) + ': ' + esc(S.medida === 'v' ? brl(v) : S.medida === 'h' ? hh(v) : nf(v) + ' pessoas') + '">' +
        (ano ? '<span class="hx-t-ano">' + D.meses[m].slice(0, 4) + '</span>' : '') +
        '<span class="hx-t-col"><i style="height:' + Math.max(3, v / max * 100).toFixed(1) + '%"></i></span><span class="hx-t-m">' + MES[+D.meses[m].slice(5, 7) - 1] + '</span></button>';
    }).join('');
    $('[data-hx-periodo]').textContent = (S.a === S.b ? rotL(S.a) : rotL(S.a) + ' a ' + rotL(S.b) + ' · ' + (S.b - S.a + 1) + ' competências') + ' · clique num mês ou arraste para escolher um período';
  };
  var arrastando = null;
  tempo.addEventListener('pointerdown', function (ev) {
    var b = ev.target.closest('.hx-t'); if (!b) return;
    arrastando = +b.dataset.m; S.a = S.b = arrastando; tempo.setPointerCapture && tempo.setPointerCapture(ev.pointerId); desenharTempo();
  });
  tempo.addEventListener('pointermove', function (ev) {
    if (arrastando === null) return;
    var alvo = document.elementFromPoint(ev.clientX, ev.clientY); var b = alvo && alvo.closest && alvo.closest('.hx-t'); if (!b) return;
    var m = +b.dataset.m; S.a = Math.min(arrastando, m); S.b = Math.max(arrastando, m); desenharTempo();
  });
  var soltar = function () { if (arrastando === null) return; arrastando = null; tudo(false); };
  tempo.addEventListener('pointerup', soltar); tempo.addEventListener('pointercancel', soltar);
  tempo.addEventListener('keydown', function (ev) {
    if (ev.key !== 'ArrowLeft' && ev.key !== 'ArrowRight') return;
    ev.preventDefault(); var d = ev.key === 'ArrowLeft' ? -1 : 1, n = S.b - S.a;
    if (S.a + d < 0 || S.b + d >= NM) return; S.a += d; S.b += d; void n; tudo(false);
    var bt = tempo.querySelector('[data-m="' + S.b + '"]'); if (bt) bt.focus();
  });
  $$('[data-hx-at]').forEach(function (b) {
    b.addEventListener('click', function () {
      var k = b.dataset.hxAt; S.b = NM - 1;
      if (k === 'tudo') S.a = 0;
      else if (k === 'ano') { var ano = D.meses[NM - 1].slice(0, 4); S.a = D.meses.findIndex(function (m) { return m.slice(0, 4) === ano; }); }
      else S.a = Math.max(0, NM - +k);
      tudo(false);
    });
  });

  // ---------------------------------------------------------------- chips de filtro ativos
  var desenharFiltros = function () {
    var h = [];
    Object.keys(S.deps).forEach(function (d) { h.push('<button type="button" class="hx-chip" data-tira-dep="' + d + '">' + esc(D.deptos[d][1]) + ' <b>×</b></button>'); });
    tiposPresentes.forEach(function (t) { if (!S.tipos[t]) h.push('<button type="button" class="hx-chip fora" data-tira-tipo="' + t + '">sem ' + esc(TIPOS[t][0]) + ' <b>×</b></button>'); });
    if (S.busca) h.push('<button type="button" class="hx-chip" data-tira-busca>"' + esc(S.busca) + '" <b>×</b></button>');
    if (h.length) h.push('<button type="button" class="hx-chip limpa" data-limpa>Limpar filtros</button>');
    var box = $('[data-hx-filtros]'); box.innerHTML = h.join(''); box.hidden = !h.length;
  };
  document.addEventListener('click', function (ev) {
    var t;
    if ((t = ev.target.closest('[data-tira-dep]'))) { delete S.deps[t.dataset.tiraDep]; tudo(true); }
    else if ((t = ev.target.closest('[data-tira-tipo]'))) { S.tipos[t.dataset.tiraTipo] = true; tudo(true); }
    else if (ev.target.closest('[data-tira-busca]')) { S.busca = ''; $('[data-hx-busca]').value = ''; tudo(false); }
    else if (ev.target.closest('[data-limpa]')) { S.deps = {}; tiposPresentes.forEach(function (x) { S.tipos[x] = true; }); S.busca = ''; $('[data-hx-busca]').value = ''; tudo(true); }
  });

  // ---------------------------------------------------------------- KPIs
  var delta = function (a, b, inverso) {
    if (!b) return '<span class="hx-d neutro">sem base</span>';
    var p = (a - b) / Math.abs(b) * 100; if (Math.abs(p) < 0.05) return '<span class="hx-d neutro">igual</span>';
    var bom = inverso ? p < 0 : p > 0;   // hora extra subindo = custo subindo (vermelho)
    return '<span class="hx-d ' + (bom ? 'bom' : 'ruim') + '">' + (p > 0 ? '▲ ' : '▼ ') + nf(Math.abs(p), 1) + '%</span>';
  };
  var spark = function (vals, cor, sel) {
    var w = 120, h = 30, max = Math.max.apply(null, vals.concat([1])), n = vals.length;
    if (n < 2) return '';
    var pts = vals.map(function (v, i) { return (i / (n - 1) * w).toFixed(1) + ',' + (h - 2 - v / max * (h - 4)).toFixed(1); });
    var ult = pts[n - 1].split(',');
    return '<svg class="hx-spark" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none" aria-hidden="true"><polyline points="' + pts.join(' ') + '" fill="none" stroke="' + cor + '" stroke-width="1.6" vector-effect="non-scaling-stroke"/>' +
      (sel ? '<circle cx="' + ult[0] + '" cy="' + ult[1] + '" r="2.4" fill="' + cor + '"/>' : '') + '</svg>';
  };
  var serie12 = function (campo, b) { var o = []; for (var m = Math.max(0, b - 11); m <= b; m++) { var x = mes(m); o.push(campo === 'ch' ? custoHora(x) : x[campo]); } return o; };
  var desenharKpis = function (P, Pant, Pano, hab) {
    var n = S.b - S.a + 1;
    var compAnt = S.a - n >= 0 ? (n === 1 ? 'vs ' + rot(S.a - 1) : 'vs ' + n + ' meses antes') : '';
    var compAno = S.a - 12 >= 0 ? 'vs ' + (n === 1 ? rot(S.a - 12) : 'mesmo período do ano anterior') : '';
    var top10 = Object.keys(P.porF).map(function (f) { return P.porF[f].v; }).sort(function (a, b) { return b - a; }).slice(0, 10).reduce(function (s, v) { return s + v; }, 0);
    var k = [
      ['Pago em hora extra', P.v >= 10000 ? 'R$ ' + nf(P.v) : brl(P.v), (compAnt ? delta(P.v, Pant.v, true) + ' <small>' + compAnt + '</small>' : '') + (compAno ? '<br>' + delta(P.v, Pano.v, true) + ' <small>' + compAno + '</small>' : ''), spark(serie12('v', S.b), TIPOS['50'][1], 1), 'destaque'],
      ['Horas extras', hh(P.h), '50% ' + hh(P.th['50'] || 0) + ' · 100% ' + hh(P.th['100'] || 0) + (compAnt ? '<br>' + delta(P.h, Pant.h, true) + ' <small>' + compAnt + '</small>' : ''), spark(serie12('h', S.b), TIPOS['100'][1], 1), ''],
      ['Pessoas que fizeram', nf(P.p), 'de ' + nf(NF) + ' com hora extra no histórico' + (compAnt ? '<br>' + delta(P.p, Pant.p, true) + ' <small>' + compAnt + '</small>' : ''), spark(serie12('p', S.b), css('--accent') || '#1f5fbf', 1), ''],
      ['Custo médio da hora', custoHora(P) ? brl(custoHora(P)) : '—', '50% + 100% ÷ horas' + (compAnt && custoHora(Pant) ? '<br>' + delta(custoHora(P), custoHora(Pant), true) + ' <small>' + compAnt + '</small>' : ''), spark(serie12('ch', S.b), '#7d8ca8', 1), ''],
      ['Habituais', nf(Object.keys(hab).length), 'hora extra nas 6 competências até ' + rot(S.b) + '. Habitual integra o salário: risco trabalhista.', '', Object.keys(hab).length ? 'alerta' : ''],
      ['Concentração', P.v ? nf(top10 / P.v * 100, 1) + '%' : '—', 'do valor está nos 10 que mais fizeram', '', ''],
    ];
    $('[data-hx-kpis]').innerHTML = k.map(function (x, i) {
      return '<div class="hx-kpi ' + x[4] + '"' + (i === 4 && Object.keys(hab).length ? ' role="button" tabindex="0" data-kpi-hab' : '') + '><small>' + x[0] + '</small><b>' + x[1] + '</b><span>' + x[2] + '</span>' + x[3] + '</div>';
    }).join('');
    var kh = $('[data-kpi-hab]'); if (kh) kh.addEventListener('click', function () { S.pesF = 'hab'; marcarSeg('[data-hx-pes-f]', 'hab'); desenharPessoas(P, hab); $('[data-hx-pes]').scrollIntoView({ behavior: 'smooth', block: 'center' }); });
  };

  // ---------------------------------------------------------------- gráfico principal
  var graf = null;
  var desenharLegenda = function () {
    $('[data-hx-leg]').innerHTML = S.medida === 'p' ? '<span class="sub">Pessoas com hora extra em cada competência.</span>' : tiposPresentes.map(function (t) {
      return '<button type="button" class="hx-leg-i' + (S.tipos[t] ? '' : ' off') + '" data-tipo="' + t + '" aria-pressed="' + (S.tipos[t] ? 'true' : 'false') + '"><i style="background:' + TIPOS[t][1] + '"></i>' + esc(TIPOS[t][0]) + '</button>';
    }).join('') + '<span class="sub">Clique num tipo para tirar ou pôr.</span>';
    $$('[data-hx-leg] [data-tipo]').forEach(function (b) {
      b.addEventListener('click', function () {
        var t = b.dataset.tipo, ligados = tiposPresentes.filter(function (x) { return S.tipos[x]; });
        if (S.tipos[t] && ligados.length === 1) return; S.tipos[t] = !S.tipos[t]; tudo(true);
      });
    });
  };
  var desenharGrafico = function () {
    var meses = [], series;
    for (var m = 0; m < NM; m++) meses.push(mes(m));
    if (S.medida === 'p') series = [{ name: 'Pessoas', data: meses.map(function (x) { return x.p; }) }];
    else series = tiposPresentes.filter(function (t) { return S.tipos[t] && !(S.medida === 'h' && (t === 'dsr' || t === 'ant' || t === 'out')); })
      .map(function (t) { return { name: TIPOS[t][0], data: meses.map(function (x) { return +((S.medida === 'h' ? x.th[t] : x.t[t]) || 0).toFixed(2); }), color: TIPOS[t][1] }; });
    var tot = meses.map(function (x) { return S.medida === 'v' ? x.v : S.medida === 'h' ? x.h : x.p; });
    var ini = Math.max(0, S.b - 12), base = tot.slice(ini, S.b), media = base.length ? base.reduce(function (s, v) { return s + v; }, 0) / base.length : 0;
    var fmt = function (v) { return S.medida === 'v' ? brlC(v) : S.medida === 'h' ? nf(v) + ' h' : nf(v); };
    var cor = { txt: css('--muted') || '#5d6b7e', linha: css('--line') || '#d9dfe7', ink: css('--ink') || '#18212f' };
    var opc = {
      chart: { type: 'bar', stacked: true, height: 330, toolbar: { show: false }, fontFamily: 'inherit', foreColor: cor.txt, animations: { speed: 300 }, background: 'transparent',
        events: { dataPointSelection: function (e, c, cfg) { S.a = S.b = cfg.dataPointIndex; tudo(false); }, xAxisLabelClick: function (e, c, cfg) { if (cfg.labelIndex >= 0) { S.a = S.b = cfg.labelIndex; tudo(false); } } } },
      theme: { mode: escuro() ? 'dark' : 'light' },
      series: series, colors: S.medida === 'p' ? [css('--accent') || '#1f5fbf'] : series.map(function (s) { return s.color; }),
      plotOptions: { bar: { columnWidth: '62%', borderRadius: 3, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
      dataLabels: { enabled: false }, legend: { show: false },
      states: { active: { filter: { type: 'none' } }, hover: { filter: { type: 'darken', value: 0.9 } } },
      xaxis: { categories: D.meses.map(function (_, i) { return rot(i); }), axisBorder: { show: false }, axisTicks: { show: false }, labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '11.5px' } } },
      yaxis: { labels: { formatter: fmt, style: { fontSize: '11.5px' } } },
      grid: { borderColor: cor.linha, strokeDashArray: 0, yaxis: { lines: { show: true } } },
      tooltip: { shared: true, intersect: false, y: { formatter: function (v) { return S.medida === 'v' ? brl(v) : S.medida === 'h' ? hh(v) : nf(v) + ' pessoas'; } },
        x: { formatter: function (v, o) { return o && o.dataPointIndex >= 0 ? rotL(o.dataPointIndex) + ' · total ' + fmt(tot[o.dataPointIndex]) : v; } } },
      annotations: {
        xaxis: [{ x: rot(S.a), x2: rot(S.b), fillColor: css('--accent') || '#1f5fbf', opacity: 0.08, borderColor: 'transparent' }],
        yaxis: media ? [{ y: media, borderColor: cor.ink, strokeDashArray: 5, opacity: 0.5, label: { text: 'média 12 meses ' + fmt(media), position: 'left', textAnchor: 'start', offsetX: 6, borderWidth: 0, style: { background: 'transparent', color: cor.txt, fontSize: '11px' } } }] : [],
      },
    };
    if (graf) { graf.updateOptions(opc, true, false); return; }
    graf = new ApexCharts($('[data-hx-graf]'), opc); graf.render();
  };

  // ---------------------------------------------------------------- mapa de calor depto × mês
  var desenharCalor = function (P) {
    var med = S.medida === 'p' ? 'p' : S.medida;
    var deps = Object.keys(P.porD).sort(function (a, b) { return P.porD[b].v - P.porD[a].v; });
    // departamentos sem valor no período mas com histórico entram no fim
    D.deptos.forEach(function (d, i) { if (deps.indexOf(String(i)) < 0) deps.push(String(i)); });
    var cel = {}, max = 0;
    for (var m = 0; m < NM; m++) {
      var c = cubo[m], porD = {};
      for (var f in c) { var x = c[f], k = x.d; var o = porD[k] || (porD[k] = { v: 0, h: 0, p: 0 }); o.v += x.v; o.h += x.h; if (x.v > 0) o.p++; }
      for (var d in porD) { cel[d + ':' + m] = porD[d][med]; if (porD[d][med] > max) max = porD[d][med]; }
    }
    var fmt = function (v) { return med === 'v' ? brlC(v) : med === 'h' ? nf(v) + ' h' : nf(v); };
    var h = '<div class="hx-c-lin hx-c-cab"><span class="hx-c-nome"></span>' + D.meses.map(function (_, m) { return '<span class="hx-c-m' + (m >= S.a && m <= S.b ? ' on' : '') + '">' + MES[+D.meses[m].slice(5, 7) - 1] + (D.meses[m].slice(5, 7) === '01' || m === 0 ? '<small>' + D.meses[m].slice(2, 4) + '</small>' : '') + '</span>'; }).join('') + '<span class="hx-c-tot">período</span></div>';
    h += deps.map(function (d) {
      var nome = D.deptos[d][1], filtrado = S.deps[d];
      var tp = P.porD[d] ? (med === 'v' ? P.porD[d].v : med === 'h' ? P.porD[d].h : Object.keys(P.porD[d].f).length) : 0;
      return '<div class="hx-c-lin' + (filtrado ? ' fil' : '') + '"><button type="button" class="hx-c-nome" data-dep="' + d + '" title="Filtrar ' + esc(nome) + '">' + esc(nome) + '</button>' +
        D.meses.map(function (_, m) {
          var v = cel[d + ':' + m] || 0, a = max ? v / max : 0;
          return '<button type="button" class="hx-c' + (m >= S.a && m <= S.b ? ' on' : '') + '" data-dep="' + d + '" data-m="' + m + '" style="--a:' + (v ? (0.12 + a * 0.88).toFixed(3) : 0) + '" title="' + esc(nome + ' · ' + rotL(m) + ': ' + fmt(v)) + '" aria-label="' + esc(nome + ' ' + rotL(m) + ' ' + fmt(v)) + '"></button>';
        }).join('') + '<span class="hx-c-tot">' + (tp ? fmt(tp) : '—') + '</span></div>';
    }).join('');
    var box = $('[data-hx-calor]'); box.innerHTML = h; box.style.setProperty('--n', NM);
    $$('[data-dep]', box).forEach(function (b) {
      b.addEventListener('click', function () {
        if (b.dataset.m != null) { S.a = S.b = +b.dataset.m; S.deps = {}; S.deps[b.dataset.dep] = true; }
        else { if (S.deps[b.dataset.dep]) delete S.deps[b.dataset.dep]; else S.deps[b.dataset.dep] = true; }
        tudo(true);
      });
    });
  };

  // ---------------------------------------------------------------- departamentos
  var barraTipos = function (t, tot) {
    return '<span class="hx-pilha">' + tiposPresentes.map(function (k) { return t[k] ? '<i style="flex:' + t[k].toFixed(2) + ';background:' + TIPOS[k][1] + '" title="' + esc(TIPOS[k][0] + ': ' + brl(t[k])) + '"></i>' : ''; }).join('') + '<i style="flex:' + Math.max(0, tot).toFixed(2) + ';background:transparent"></i></span>';
  };
  var desenharDeps = function (P, Pant) {
    var deps = Object.keys(P.porD).sort(function (a, b) { return P.porD[b].v - P.porD[a].v; });
    var max = deps.length ? P.porD[deps[0]].v : 1;
    $('[data-hx-dep-sub]').textContent = deps.length + ' departamento(s) com hora extra · clique para filtrar';
    $('[data-hx-deps]').innerHTML = deps.map(function (d) {
      var x = P.porD[d], ant = Pant.porD[d] ? Pant.porD[d].v : 0, pes = Object.keys(x.f).length;
      var hv = (x.t['50'] || 0) + (x.t['100'] || 0);
      return '<button type="button" class="hx-dep' + (S.deps[d] ? ' on' : '') + '" data-dep="' + d + '">' +
        '<span class="hx-dep-l1"><b>' + esc(D.deptos[d][1]) + '</b><b class="hx-num">' + brl(x.v) + '</b></span>' +
        barraTipos(x.t, max - x.v) +
        '<span class="hx-dep-l2"><span>' + pes + ' pessoa(s) · ' + hh(x.h) + (x.h > 0 ? ' · ' + brl(hv / x.h) + '/h' : '') + '</span><span>' + (P.v ? nf(x.v / P.v * 100, 1) + '% · ' : '') + (S.a - (S.b - S.a + 1) >= 0 ? delta(x.v, ant, true) : '') + '</span></span></button>';
    }).join('') || '<p class="sub">Nada no período.</p>';
    $$('[data-hx-deps] [data-dep]').forEach(function (b) { b.addEventListener('click', function () { var d = b.dataset.dep; if (S.deps[d]) delete S.deps[d]; else S.deps[d] = true; tudo(true); }); });
  };

  // ---------------------------------------------------------------- pessoas
  var marcarSeg = function (sel, val) { $$(sel + ' button').forEach(function (b) { b.classList.toggle('on', (b.dataset.f || b.dataset.m) === val); }); };
  var desenharPessoas = function (P, hab) {
    var q = S.busca.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    var lista = Object.keys(P.porF).filter(function (f) { return P.porF[f].v > 0; }).map(function (f) {
      var x = P.porF[f], pago = (x.t['50'] || 0) + (x.t['100'] || 0) > 0 ? x.h : 0, aprov = solPeriodo(+f, S.a, S.b);
      return { f: +f, x: x, hab: !!hab[f], sem: temSol && pago > 0 && aprov === 0, aprov: aprov };
    });
    if (q) lista = lista.filter(function (o) { var n = D.funs[o.f][1].toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); return n.indexOf(q) >= 0 || String(D.funs[o.f][0]) === q; });
    if (S.pesF === 'hab') lista = lista.filter(function (o) { return o.hab; });
    if (S.pesF === 'sem') lista = lista.filter(function (o) { return o.sem; });
    lista.sort(function (a, b) { return b.x.v - a.x.v; });
    var max = lista.length ? lista[0].x.v : 1;
    $('[data-hx-pes-sub]').textContent = lista.length + ' pessoa(s)' + (S.pesF === 'hab' ? ' com hora extra nas últimas 6 competências' : S.pesF === 'sem' ? ' com hora extra paga sem nenhuma solicitação aprovada' : '') + ' · clique para a ficha';
    var h = lista.slice(0, S.verPes).map(function (o, i) {
      var f = D.funs[o.f], s = []; for (var m = Math.max(0, S.b - 11); m <= S.b; m++) s.push(cubo[m][o.f] ? cubo[m][o.f].v : 0);
      return '<button type="button" class="hx-p" data-fun="' + o.f + '"><span class="hx-p-pos">' + (i + 1) + '</span>' +
        '<span class="hx-p-nome"><b>' + esc(f[1]) + '</b><small>' + esc(D.deptos[o.x.d] ? D.deptos[o.x.d][1] : '') + (f[2] ? ' · ' + esc(f[2]) : '') + '</small>' +
        '<span class="hx-p-tags">' + (o.hab ? '<em class="hx-tag hab">habitual</em>' : '') + (o.sem ? '<em class="hx-tag sem">sem solicitação</em>' : '') + '</span></span>' +
        '<span class="hx-p-spark">' + spark(s, TIPOS['50'][1], 1) + '</span>' +
        '<span class="hx-p-val"><b class="hx-num">' + brl(o.x.v) + '</b><small>' + hh(o.x.h) + '</small>' + barraTipos(o.x.t, max - o.x.v) + '</span></button>';
    }).join('');
    if (lista.length > S.verPes) h += '<button type="button" class="btn sm hx-mais" data-mais>Mostrar mais ' + Math.min(30, lista.length - S.verPes) + ' de ' + (lista.length - S.verPes) + '</button>';
    $('[data-hx-pes]').innerHTML = h || '<p class="sub">' + (S.pesF === 'sem' && !temSol ? 'Ainda não há solicitações aprovadas no sistema para comparar.' : 'Ninguém com esse filtro no período.') + '</p>';
    $$('[data-hx-pes] [data-fun]').forEach(function (b) { b.addEventListener('click', function () { abrirFicha(+b.dataset.fun); }); });
    var mais = $('[data-mais]'); if (mais) mais.addEventListener('click', function () { S.verPes += 30; desenharPessoas(P, hab); });
  };
  $$('[data-hx-pes-f] button').forEach(function (b) { b.addEventListener('click', function () { S.pesF = b.dataset.f; S.verPes = 30; marcarSeg('[data-hx-pes-f]', S.pesF); tudo(false); }); });

  // ---------------------------------------------------------------- folha × solicitações
  var gov = null;
  var desenharGov = function () {
    var box = $('[data-hx-gov]');
    if (!temSol) { box.innerHTML = '<p class="sub hx-gov-vazio">Ainda não há solicitações aprovadas no sistema nesse período. Quando os gestores passarem a pedir as horas extras por aqui, este quadro mostra quanto da hora paga na folha foi pedido e aprovado antes, mês a mês e por pessoa.</p>'; return; }
    var pagas = [], aprov = [];
    for (var m = 0; m < NM; m++) {
      var x = mes(m), a = 0; pagas.push(+x.h.toFixed(1));
      for (var f in cubo[m]) a += (SOL[m][f] || 0) / 60;
      if (!temDep()) a = (D.solTot[D.meses[m]] || 0) / 60;
      aprov.push(+a.toFixed(1));
    }
    var P = 0, A = 0; for (m = S.a; m <= S.b; m++) { P += pagas[m]; A += aprov[m]; }
    if (!box.querySelector('.hx-gov-res')) box.innerHTML = '<div class="hx-gov-res"></div><div class="hx-gov-graf"></div>';
    box.querySelector('.hx-gov-res').innerHTML = '<div><small>Pago na folha</small><b>' + hh(P) + '</b></div><div><small>Pedido e aprovado aqui</small><b>' + hh(A) + '</b></div><div><small>Cobertura</small><b>' + (P ? nf(Math.min(999, A / P * 100), 0) + '%' : '—') + '</b></div><div><small>Sem solicitação</small><b>' + hh(Math.max(0, P - A)) + '</b></div>';
    var opc = { chart: { type: 'line', height: 240, toolbar: { show: false }, fontFamily: 'inherit', foreColor: css('--muted') || '#5d6b7e', background: 'transparent' }, theme: { mode: escuro() ? 'dark' : 'light' },
      series: [{ name: 'Pago na folha', type: 'column', data: pagas }, { name: 'Aprovado no sistema', type: 'line', data: aprov }],
      colors: [TIPOS['50'][1], css('--ok') || '#1d7a4a'], stroke: { width: [0, 3], curve: 'smooth' }, plotOptions: { bar: { columnWidth: '55%', borderRadius: 3 } },
      dataLabels: { enabled: false }, legend: { position: 'top', horizontalAlign: 'left' }, grid: { borderColor: css('--line') || '#d9dfe7' },
      xaxis: { categories: D.meses.map(function (_, i) { return rot(i); }), axisBorder: { show: false }, axisTicks: { show: false }, labels: { rotate: 0, hideOverlappingLabels: true } },
      yaxis: { labels: { formatter: function (v) { return nf(v) + ' h'; } } }, tooltip: { shared: true, y: { formatter: function (v) { return hh(v); } } } };
    if (gov) { gov.updateOptions(opc, true, false); return; }
    gov = new ApexCharts(box.querySelector('.hx-gov-graf'), opc); gov.render();
  };

  // ---------------------------------------------------------------- ficha do funcionário (gaveta)
  var gaveta = $('[data-hx-gaveta]'), fichaG = null;
  var abrirFicha = function (f) {
    S.fun = f; var F = D.funs[f];
    var porM = [], tot = { v: 0, h: 0, t: {}, th: {} }, comHE = 0;
    for (var m = 0; m < NM; m++) {
      var o = { t: {}, th: {} };
      D.rows.forEach(function (r) { if (r[1] === f && r[0] === m) { var t = D.eventos[r[2]][2]; o.t[t] = (o.t[t] || 0) + r[5]; o.th[t] = (o.th[t] || 0) + r[4]; } });
      porM.push(o);
      if (m >= S.a && m <= S.b) for (var t in o.t) { tot.v += o.t[t]; tot.t[t] = (tot.t[t] || 0) + o.t[t]; tot.th[t] = (tot.th[t] || 0) + o.th[t]; if (t === '50' || t === '100') tot.h += o.th[t]; }
      if (m > S.b - 12 && m <= S.b && ((o.th['50'] || 0) + (o.th['100'] || 0)) > 0) comHE++;
    }
    var aprov = solPeriodo(f, S.a, S.b), hab = habituais(S.b)[f];
    var dep = D.deptos[D.rows.reduce(function (d, r) { return r[1] === f ? r[3] : d; }, 0)];
    var evs = {}; D.rows.forEach(function (r) { if (r[1] === f && r[0] >= S.a && r[0] <= S.b) { var k = r[2]; evs[k] = evs[k] || { h: 0, v: 0 }; evs[k].h += r[4]; evs[k].v += r[5]; } });
    $('[data-hx-g]').innerHTML =
      '<p class="sub">' + esc((dep ? dep[1] : '') + (F[2] ? ' · ' + F[2] : '')) + ' · cód. ' + F[0] + '</p><h2 id="hx-g-nome">' + esc(F[1]) + '</h2>' +
      '<p class="sub">' + esc(S.a === S.b ? rotL(S.a) : rotL(S.a) + ' a ' + rotL(S.b)) + (hab ? ' · <em class="hx-tag hab">habitual</em>' : '') + '</p>' +
      '<div class="hx-g-kpis"><div><small>Pago</small><b>' + brl(tot.v) + '</b></div><div><small>Horas (50% + 100%)</small><b>' + hh(tot.h) + '</b></div>' +
      '<div><small>Competências com hora extra</small><b>' + comHE + ' de 12</b></div><div><small>Aprovado no sistema</small><b>' + (temSol ? hh(aprov) : '—') + '</b></div></div>' +
      '<h3>24 competências</h3><div class="hx-g-graf"></div>' +
      '<h3>Por evento no período</h3><div class="tablewrap"><table class="tbl"><thead><tr><th>Evento</th><th class="num">Horas</th><th class="num">Valor</th></tr></thead><tbody>' +
      Object.keys(evs).map(function (k) { var e = D.eventos[k]; return '<tr><td><i class="hx-bol" style="background:' + TIPOS[e[2]][1] + '"></i>' + esc(e[1]) + ' <small class="sub">' + e[0] + '</small></td><td class="num">' + (e[2] === '50' || e[2] === '100' ? hh(evs[k].h) : '—') + '</td><td class="num">' + brl(evs[k].v) + '</td></tr>'; }).join('') +
      '</tbody></table></div>';
    gaveta.hidden = false; document.body.classList.add('hx-trava');
    var ini = Math.max(0, S.b - 23), cats = [], ser = {};
    tiposPresentes.forEach(function (t) { ser[t] = []; });
    for (m = ini; m <= S.b; m++) { cats.push(rot(m)); tiposPresentes.forEach(function (t) { ser[t].push(+(porM[m].t[t] || 0).toFixed(2)); }); }
    if (fichaG) { fichaG.destroy(); fichaG = null; }
    fichaG = new ApexCharts($('.hx-g-graf'), { chart: { type: 'bar', stacked: true, height: 220, toolbar: { show: false }, fontFamily: 'inherit', foreColor: css('--muted') || '#5d6b7e', background: 'transparent' }, theme: { mode: escuro() ? 'dark' : 'light' },
      series: tiposPresentes.map(function (t) { return { name: TIPOS[t][0], data: ser[t] }; }), colors: tiposPresentes.map(function (t) { return TIPOS[t][1]; }),
      plotOptions: { bar: { columnWidth: '65%', borderRadius: 2 } }, dataLabels: { enabled: false }, legend: { show: false }, grid: { borderColor: css('--line') || '#d9dfe7' },
      xaxis: { categories: cats, labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '10.5px' } }, axisBorder: { show: false }, axisTicks: { show: false } },
      yaxis: { labels: { formatter: brlC } }, tooltip: { shared: true, intersect: false, y: { formatter: brl } } });
    fichaG.render();
    $('.hx-x').focus();
  };
  var fecharFicha = function () { gaveta.hidden = true; document.body.classList.remove('hx-trava'); S.fun = null; };
  $$('[data-hx-fechar]').forEach(function (b) { b.addEventListener('click', fecharFicha); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !gaveta.hidden) fecharFicha(); });

  // ---------------------------------------------------------------- busca, medida, CSV
  var dl = $('#hx-nomes'); dl.innerHTML = D.funs.map(function (f) { return '<option value="' + esc(f[1]) + '">'; }).join('');
  var tBusca = null;
  $('[data-hx-busca]').addEventListener('input', function (ev) {
    var v = ev.target.value.trim(); clearTimeout(tBusca);
    var exato = D.funs.findIndex(function (f) { return f[1] === v; });
    if (exato >= 0) { S.busca = ''; ev.target.value = ''; tudo(false); abrirFicha(exato); return; }
    tBusca = setTimeout(function () { S.busca = v; S.verPes = 30; tudo(false); }, 200);
  });
  $$('[data-hx-medida] button').forEach(function (b) { b.addEventListener('click', function () { S.medida = b.dataset.m; marcarSeg('[data-hx-medida]', S.medida); tudo(false); }); });
  $('[data-hx-csv]').addEventListener('click', function () {
    var linhas = [['Competência', 'Código', 'Funcionário', 'Cargo', 'Departamento', 'Evento', 'Tipo', 'Horas', 'Valor']];
    D.rows.forEach(function (r) {
      var t = D.eventos[r[2]][2];
      if (r[0] < S.a || r[0] > S.b || !S.tipos[t] || (temDep() && !S.deps[r[3]])) return;
      var f = D.funs[r[1]]; linhas.push([D.meses[r[0]], f[0], f[1], f[2], D.deptos[r[3]][1], D.eventos[r[2]][1], TIPOS[t][0], String(r[4]).replace('.', ','), String(r[5]).replace('.', ',')]);
    });
    var csv = '﻿' + linhas.map(function (l) { return l.map(function (c) { c = String(c); return /[;"\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(';'); }).join('\r\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    a.download = 'horas-extras-' + D.meses[S.a] + (S.a !== S.b ? '-a-' + D.meses[S.b] : '') + '.csv'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  });

  // ---------------------------------------------------------------- tudo
  var tudo = function (recubo) {
    if (recubo) montarCubo();
    var n = S.b - S.a + 1;
    var P = periodo(S.a, S.b), Pant = periodo(S.a - n, S.a - 1), Pano = S.a - 12 >= 0 ? periodo(S.a - 12, S.b - 12) : { v: 0, h: 0, t: {}, th: {}, porF: {}, porD: {}, p: 0 };
    var hab = habituais(S.b);
    $('[data-hx-tit]').textContent = 'Horas extras · ' + (n === 1 ? rotL(S.a) : rot(S.a) + ' a ' + rot(S.b));
    desenharTempo(); desenharFiltros(); desenharKpis(P, Pant, Pano, hab); desenharLegenda(); desenharGrafico(); desenharCalor(P); desenharDeps(P, Pant); desenharPessoas(P, hab); desenharGov();
  };
  montarCubo();
  tempo.setAttribute('tabindex', '0');
  tudo(false);
  var pf = new URLSearchParams(location.search).get('fun');
  if (pf) { var fi = D.funs.findIndex(function (f) { return String(f[0]) === pf; }); if (fi >= 0) { S.a = Math.max(0, NM - 12); tudo(false); abrirFicha(fi); } }
  if (window.matchMedia) matchMedia('(prefers-color-scheme: dark)').addEventListener && matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () { tudo(false); });
})();

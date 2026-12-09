<?php
/**
 * Painel de horas extras pagas na folha (Domínio, empresa folha_empresa = 58).
 * O servidor só agrega (competência × funcionário × evento) e entrega um JSON; todo o filtro cruzado
 * (período, departamento, tipo, pessoa) acontece no navegador, em assets/painel.js.
 * Dados chegam pelo api_folha.php (script enviar-horas-extras.pl no servidor Apoio). Só administrador e aprovadora.
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login(['admin', 'aprovador']);
$emp = folha_emp();

$tipoDe = function (string $nome): string {
    $n = mb_strtoupper($nome);
    if (str_contains($n, 'DSR') || str_contains($n, 'REFLEXO')) return 'dsr';
    if (str_contains($n, 'ANTERIOR')) return 'ant';
    if (preg_match('/100\s*%/', $n)) return '100';
    if (preg_match('/\d+\s*%/', $n)) return '50';
    return 'out';
};

$deptos = []; $funs = []; $eventos = []; $meses = []; $rows = [];
$di = []; $fi = []; $ei = []; $mi = [];
$st = q("SELECT DATE_FORMAT(data, '%Y-%m') ym, cod_fun, MAX(nome) nome, MAX(cargo) cargo, cod_depto, MAX(depto) depto, cod_eve, MAX(evento) evento,
                SUM(horas) h, SUM(valor) v
         FROM folha_he WHERE emp = ? GROUP BY ym, cod_fun, cod_depto, cod_eve ORDER BY ym", [$emp]);
foreach ($st as $r) {
    $ym = $r['ym'];
    if (!isset($mi[$ym])) { $mi[$ym] = count($meses); $meses[] = $ym; }
    $dk = (string)$r['cod_depto'];
    if (!isset($di[$dk])) { $di[$dk] = count($deptos); $deptos[] = [$dk, trim((string)$r['depto']) ?: 'Sem departamento']; }
    $fk = (string)$r['cod_fun'];
    if (!isset($fi[$fk])) { $fi[$fk] = count($funs); $funs[] = [(int)$fk, (string)$r['nome'], (string)$r['cargo'], $di[$dk]]; }
    else $funs[$fi[$fk]][3] = $di[$dk];   // fica o departamento mais recente
    $ek = (string)$r['cod_eve'];
    if (!isset($ei[$ek])) { $ei[$ek] = count($eventos); $eventos[] = [(int)$ek, (string)$r['evento'], $tipoDe((string)$r['evento'])]; }
    $rows[] = [$mi[$ym], $fi[$fk], $ei[$ek], $di[$dk], round((float)$r['h'], 2), round((float)$r['v'], 2)];   // competência, funcionário, evento, depto, horas, valor
}

// solicitações aprovadas aqui no sistema, por competência e funcionário (matrícula = código no Domínio, ou o nome)
$porNome = [];
foreach ($funs as $i => $f) $porNome[mb_strtoupper(trim($f[1]))] = $i;
$sol = []; $solTot = [];
if ($meses) {
    $q2 = q("SELECT DATE_FORMAT(data, '%Y-%m') ym, matricula, colaborador, SUM(minutos) m FROM solicitacoes
             WHERE status = 'aprovada' AND excluido_em IS NULL AND data >= ? GROUP BY ym, matricula, colaborador", [$meses[0] . '-01']);
    foreach ($q2 as $r) {
        $solTot[$r['ym']] = ($solTot[$r['ym']] ?? 0) + (int)$r['m'];
        if (!isset($mi[$r['ym']])) continue;
        $f = $fi[(string)(int)$r['matricula']] ?? ($porNome[mb_strtoupper(trim((string)$r['colaborador']))] ?? null);
        if ($f !== null) $sol[] = [$mi[$r['ym']], $f, (int)$r['m']];
    }
}
$ult = q('SELECT em, linhas FROM folha_envios WHERE emp = ? ORDER BY id DESC LIMIT 1', [$emp])->fetch();

$dados = ['emp' => $emp, 'meses' => $meses, 'deptos' => $deptos, 'funs' => $funs, 'eventos' => $eventos, 'rows' => $rows,
          'sol' => $sol, 'solTot' => $solTot, 'ult' => $ult ? fmt_dh($ult['em']) : null];

cabecalho('Painel de horas', $u, 'painel');
?>
<link rel="stylesheet" href="assets/painel.css?v=<?= @filemtime(__DIR__ . '/assets/painel.css') ?>">
<div class="hx" id="hx">
<?php if (!$rows): ?>
  <section class="card"><h1>Painel de horas extras</h1><p class="sub">Ainda não chegaram dados da folha. No servidor Apoio: <code>perl /opt/crm/enviar-horas-extras.pl</code>.</p></section>
<?php else: ?>
  <header class="hx-topo">
    <div>
      <h1 class="hx-tit" data-hx-tit>Horas extras</h1>
      <p class="sub" data-hx-sub>Domínio · empresa <?= $emp ?><?= $ult ? ' · folha lida em ' . e(fmt_dh($ult['em'])) : '' ?></p>
    </div>
    <div class="hx-acoes">
      <label class="hx-busca"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" placeholder="Buscar funcionário" data-hx-busca aria-label="Buscar funcionário" list="hx-nomes"><datalist id="hx-nomes"></datalist></label>
      <button type="button" class="btn sm" data-hx-csv>Baixar CSV</button>
    </div>
  </header>

  <section class="hx-tempo" aria-label="Linha do tempo: escolha um mês ou arraste para um período">
    <div class="hx-tempo-barras" data-hx-tempo></div>
    <div class="hx-tempo-rod"><span class="sub" data-hx-periodo></span>
      <span class="hx-atalhos"><button type="button" data-hx-at="1">Último mês</button><button type="button" data-hx-at="3">3 meses</button><button type="button" data-hx-at="12">12 meses</button><button type="button" data-hx-at="ano">Ano</button><button type="button" data-hx-at="tudo">Tudo</button></span></div>
  </section>

  <div class="hx-filtros" data-hx-filtros></div>

  <section class="hx-kpis" data-hx-kpis></section>

  <section class="card hx-card">
    <div class="hx-card-cab">
      <div><h2>Quanto se paga de hora extra</h2><p class="sub">Por competência e tipo. Tracejada: média dos 12 meses anteriores ao fim do período. Clique numa barra para abrir o mês.</p></div>
      <div class="hx-seg" data-hx-medida role="tablist"><button type="button" class="on" data-m="v">R$</button><button type="button" data-m="h">Horas</button><button type="button" data-m="p">Pessoas</button></div>
    </div>
    <div class="hx-leg" data-hx-leg></div>
    <div class="hx-graf" data-hx-graf></div>
  </section>

  <section class="card hx-card">
    <div class="hx-card-cab"><div><h2>Onde a hora extra se concentra</h2><p class="sub">Departamento × competência, na mesma medida do gráfico acima. Clique numa célula ou num departamento para filtrar.</p></div></div>
    <div class="hx-calor-wrap"><div class="hx-calor" data-hx-calor></div></div>
  </section>

  <div class="hx-duas">
    <section class="card hx-card">
      <div class="hx-card-cab"><div><h2>Por departamento</h2><p class="sub" data-hx-dep-sub></p></div></div>
      <div class="hx-deps" data-hx-deps></div>
    </section>
    <section class="card hx-card">
      <div class="hx-card-cab"><div><h2>Quem mais fez</h2><p class="sub" data-hx-pes-sub></p></div>
        <div class="hx-seg" data-hx-pes-f><button type="button" class="on" data-f="todos">Todos</button><button type="button" data-f="hab">Habituais</button><button type="button" data-f="sem">Sem solicitação</button></div></div>
      <div class="hx-pes" data-hx-pes></div>
    </section>
  </div>

  <section class="card hx-card">
    <div class="hx-card-cab"><div><h2>Folha × solicitações aprovadas</h2><p class="sub">Horas extras pagas (50% e 100%) comparadas com as horas pedidas e aprovadas aqui no sistema, por competência.</p></div></div>
    <div class="hx-gov" data-hx-gov></div>
  </section>
<?php endif; ?>
</div>

<div class="hx-gaveta" data-hx-gaveta hidden>
  <div class="hx-gaveta-fundo" data-hx-fechar></div>
  <aside class="hx-gaveta-painel" role="dialog" aria-modal="true" aria-labelledby="hx-g-nome">
    <button type="button" class="hx-x" data-hx-fechar aria-label="Fechar">×</button>
    <div data-hx-g></div>
  </aside>
</div>

<script type="application/json" id="hx-dados"><?= json_encode($dados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="assets/vendor/apexcharts.min.js"></script>
<script src="assets/painel.js?v=<?= @filemtime(__DIR__ . '/assets/painel.js') ?>"></script>
<?php rodape(); ?>

<?php
/**
 * Painel de horas extras pagas na folha (Domínio, empresa folha_empresa = 58): total geral, por departamento,
 * mês a mês e por funcionário, com o valor pago. Os dados chegam pelo api_folha.php (script Perl do servidor Apoio).
 * Só administrador e aprovadora (são valores de salário).
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login(['admin', 'aprovador']);
$emp = folha_emp();
$MES = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

$anos = array_map('intval', q('SELECT DISTINCT YEAR(data) a FROM folha_he WHERE emp = ? ORDER BY a DESC', [$emp])->fetchAll(PDO::FETCH_COLUMN));
$ano = (int)($_GET['ano'] ?? ($anos[0] ?? date('Y')));
if ($anos && !in_array($ano, $anos, true)) $ano = $anos[0];
$mes = (int)($_GET['mes'] ?? 0); if ($mes < 0 || $mes > 12) $mes = 0;
$depto = (string)($_GET['depto'] ?? '');
$fun = (int)($_GET['fun'] ?? 0);

$ini = $mes ? sprintf('%04d-%02d-01', $ano, $mes) : "$ano-01-01";
$fim = $mes ? date('Y-m-t', strtotime($ini)) : "$ano-12-31";
$w = 'emp = ? AND data BETWEEN ? AND ?'; $p = [$emp, $ini, $fim];
if ($depto !== '') { $w .= ' AND cod_depto = ?'; $p[] = (int)$depto; }
$wf = $w; $pf = $p;
if ($fun) { $wf .= ' AND cod_fun = ?'; $pf[] = $fun; }

$tot = q("SELECT COALESCE(SUM(horas),0) h, COALESCE(SUM(valor),0) v, COUNT(DISTINCT cod_fun) f FROM folha_he WHERE $wf", $pf)->fetch();
$porDepto = q("SELECT cod_depto, MAX(depto) depto, SUM(horas) h, SUM(valor) v, COUNT(DISTINCT cod_fun) f FROM folha_he WHERE emp = ? AND data BETWEEN ? AND ?" . ($fun ? ' AND cod_fun = ?' : '') . " GROUP BY cod_depto ORDER BY v DESC", $fun ? [$emp, $ini, $fim, $fun] : [$emp, $ini, $fim])->fetchAll();
$porMes = []; foreach (q("SELECT MONTH(data) m, SUM(horas) h, SUM(valor) v FROM folha_he WHERE emp = ? AND YEAR(data) = ?" . ($depto !== '' ? ' AND cod_depto = ?' : '') . ($fun ? ' AND cod_fun = ?' : '') . " GROUP BY m", array_merge([$emp, $ano], $depto !== '' ? [(int)$depto] : [], $fun ? [$fun] : []))->fetchAll() as $r) $porMes[(int)$r['m']] = $r;
$porEvento = q("SELECT cod_eve, MAX(evento) evento, SUM(horas) h, SUM(valor) v FROM folha_he WHERE $wf GROUP BY cod_eve ORDER BY v DESC", $pf)->fetchAll();
$porFun = q("SELECT cod_fun, MAX(nome) nome, MAX(depto) depto, MAX(cargo) cargo, SUM(horas) h, SUM(valor) v FROM folha_he WHERE $w GROUP BY cod_fun ORDER BY v DESC", $p)->fetchAll();
$deptos = q('SELECT cod_depto, MAX(depto) depto FROM folha_he WHERE emp = ? GROUP BY cod_depto ORDER BY depto', [$emp])->fetchAll();
$ult = q('SELECT em, linhas FROM folha_envios WHERE emp = ? ORDER BY id DESC LIMIT 1', [$emp])->fetch();

$funInfo = null; $solic = null;
if ($fun) {
    $funInfo = q('SELECT MAX(nome) nome, MAX(cargo) cargo, MAX(depto) depto, MAX(cpf) cpf FROM folha_he WHERE emp = ? AND cod_fun = ?', [$emp, $fun])->fetch();
    // o que foi pedido e aprovado aqui no sistema para a mesma pessoa no período (matrícula = código do funcionário no Domínio, ou o nome)
    $solic = q("SELECT COALESCE(SUM(minutos),0) m, COUNT(*) n FROM solicitacoes WHERE status = 'aprovada' AND data BETWEEN ? AND ? AND (matricula = ? OR colaborador = ?)",
        [$ini, $fim, (string)$fun, (string)($funInfo['nome'] ?? '')])->fetch();
}

$qs = function (array $mud) use ($ano, $mes, $depto, $fun): string {
    $a = array_merge(['ano' => $ano, 'mes' => $mes ?: null, 'depto' => $depto !== '' ? $depto : null, 'fun' => $fun ?: null], $mud);
    return 'painel.php?' . http_build_query(array_filter($a, fn($v) => $v !== null && $v !== ''));
};
$maxDepto = max([1, ...array_map(fn($r) => (float)$r['v'], $porDepto)]);
$maxMes = max([1, ...array_map(fn($r) => (float)$r['v'], $porMes)]);
$periodo = $mes ? $MES[$mes] . '/' . $ano : (string)$ano;
$vh = (float)$tot['h'] > 0 ? (float)$tot['v'] / (float)$tot['h'] : 0;

cabecalho('Painel de horas', $u, 'painel');
?>
<section class="card">
  <div class="ph-cab">
    <div>
      <h1><?= $fun && $funInfo ? e($funInfo['nome']) : 'Horas extras pagas na folha' ?></h1>
      <p class="sub"><?= $fun && $funInfo ? e(trim(($funInfo['cargo'] ?? '') . ' · ' . ($funInfo['depto'] ?? ''), ' ·')) . ' · ' : '' ?>Domínio · empresa <?= $emp ?> · <?= e($periodo) ?><?= $ult ? ' · atualizado em ' . e(fmt_dh($ult['em'])) : '' ?></p>
    </div>
    <form method="get" class="ph-filtros">
      <label>Ano<select name="ano" onchange="this.form.submit()"><?php foreach ($anos ?: [$ano] as $a): ?><option<?= $a === $ano ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></label>
      <label>Mês<select name="mes" onchange="this.form.submit()"><option value="0">Ano todo</option><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>"<?= $m === $mes ? ' selected' : '' ?>><?= $MES[$m] ?></option><?php endfor; ?></select></label>
      <label>Departamento<select name="depto" onchange="this.form.submit()"><option value="">Todos</option><?php foreach ($deptos as $d): ?><option value="<?= (int)$d['cod_depto'] ?>"<?= (string)$d['cod_depto'] === $depto ? ' selected' : '' ?>><?= e($d['depto']) ?></option><?php endforeach; ?></select></label>
      <label>Funcionário<select name="fun" onchange="this.form.submit()"><option value="">Todos</option><?php foreach ($porFun as $f): ?><option value="<?= (int)$f['cod_fun'] ?>"<?= (int)$f['cod_fun'] === $fun ? ' selected' : '' ?>><?= e($f['nome']) ?></option><?php endforeach; ?></select></label>
      <noscript><button class="btn sm">Ver</button></noscript>
    </form>
  </div>
  <?php if (!$anos): ?>
    <p class="vazio">Ainda não chegaram dados da folha. No servidor Apoio: <code>perl /var/www/cgi-bin/enviar-horas-extras.pl</code> (veja o README).</p>
  <?php else: ?>
  <div class="grid ph-kpis">
    <div class="ph-kpi"><small>Horas extras</small><b><?= fmt_hdec((float)$tot['h']) ?></b><span><?= e($periodo) ?></span></div>
    <div class="ph-kpi destaque"><small>Valor pago</small><b><?= fmt_rs((float)$tot['v']) ?></b><span>eventos de hora extra</span></div>
    <div class="ph-kpi"><small><?= $fun ? 'Pedido e aprovado aqui' : 'Funcionários com hora extra' ?></small><b><?= $fun ? fmt_horas((int)($solic['m'] ?? 0)) : (int)$tot['f'] ?></b><span><?= $fun ? (int)($solic['n'] ?? 0) . ' solicitação(ões) aprovada(s)' : ($depto !== '' ? 'no departamento' : 'na empresa ' . $emp) ?></span></div>
    <div class="ph-kpi"><small>Valor médio da hora</small><b><?= $vh ? fmt_rs($vh) : '—' ?></b><span>valor ÷ horas</span></div>
  </div>
  <?php endif; ?>
</section>

<?php if ($anos): ?>
<div class="ph-duas">
  <?php if (!$fun): ?>
  <section class="card">
    <h2>Por departamento</h2>
    <div class="ph-barras">
      <?php foreach ($porDepto as $r): $pct = (float)$tot['v'] > 0 && $depto === '' ? (float)$r['v'] / (float)$tot['v'] * 100 : 0; ?>
        <a class="ph-barra<?= (string)$r['cod_depto'] === $depto ? ' on' : '' ?>" href="<?= e($qs(['depto' => (string)$r['cod_depto'] === $depto ? null : (string)$r['cod_depto'], 'fun' => null])) ?>">
          <span class="ph-b-nome"><?= e($r['depto'] ?: 'Sem departamento') ?><small><?= (int)$r['f'] ?> func. · <?= fmt_hdec((float)$r['h']) ?></small></span>
          <span class="ph-b-trilho"><i style="width:<?= round((float)$r['v'] / $maxDepto * 100, 1) ?>%"></i></span>
          <span class="ph-b-valor"><?= fmt_rs((float)$r['v']) ?><?= $pct ? '<small>' . number_format($pct, 1, ',', '') . '%</small>' : '' ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php else: ?>
  <section class="card">
    <h2>Folha × solicitações</h2>
    <p>Pago na folha: <b><?= fmt_hdec((float)$tot['h']) ?></b><br>Pedido e aprovado aqui: <b><?= fmt_horas((int)($solic['m'] ?? 0)) ?></b> (<?= number_format((int)($solic['m'] ?? 0) / 60, 2, ',', '.') ?> h)</p>
    <p class="sub">A ligação é pela matrícula (= código do funcionário no Domínio) ou pelo nome. Diferença grande pode ser hora feita sem solicitação, ou solicitação de outro mês de folha.</p>
    <a class="btn sm" href="<?= e($qs(['fun' => null])) ?>">← Voltar para todos</a>
  </section>
  <?php endif; ?>
  <section class="card">
    <h2>Mês a mês · <?= $ano ?></h2>
    <div class="ph-meses">
      <?php for ($m = 1; $m <= 12; $m++): $r = $porMes[$m] ?? null; $v = $r ? (float)$r['v'] : 0; ?>
        <a class="ph-mes<?= $m === $mes ? ' on' : '' ?>" href="<?= e($qs(['mes' => $m === $mes ? null : $m])) ?>" title="<?= $MES[$m] ?>: <?= fmt_hdec($r ? (float)$r['h'] : 0) ?> · <?= fmt_rs($v) ?>">
          <span class="ph-m-v"><?= $v ? number_format($v / 1000, 1, ',', '') . 'k' : '' ?></span>
          <span class="ph-m-col"><i style="height:<?= round($v / $maxMes * 100, 1) ?>%"></i></span>
          <span class="ph-m-n"><?= $MES[$m] ?></span>
        </a>
      <?php endfor; ?>
    </div>
    <p class="sub">Valor pago em milhares de reais. Toque num mês para filtrar.</p>
  </section>
</div>

<div class="ph-duas">
  <section class="card">
    <h2>Por tipo de hora extra</h2>
    <div class="tablewrap"><table class="tbl">
      <thead><tr><th>Evento</th><th class="num">Horas</th><th class="num">Valor</th></tr></thead>
      <tbody><?php foreach ($porEvento as $r): ?><tr><td><?= e($r['evento']) ?> <small class="sub"><?= (int)$r['cod_eve'] ?></small></td><td class="num"><?= fmt_hdec((float)$r['h']) ?></td><td class="num"><?= fmt_rs((float)$r['v']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </section>
  <?php if (!$fun): ?>
  <section class="card">
    <h2>Quem mais fez hora extra</h2>
    <div class="tablewrap"><table class="tbl">
      <thead><tr><th>Funcionário</th><th class="num">Horas</th><th class="num">Valor</th></tr></thead>
      <tbody><?php foreach (array_slice($porFun, 0, 25) as $r): ?><tr><td><a href="<?= e($qs(['fun' => (int)$r['cod_fun']])) ?>"><?= e($r['nome']) ?></a><small class="sub ph-quem"><?= e($r['depto']) ?></small></td><td class="num"><?= fmt_hdec((float)$r['h']) ?></td><td class="num"><?= fmt_rs((float)$r['v']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if (count($porFun) > 25): ?><p class="sub">Mais <?= count($porFun) - 25 ?> funcionário(s): escolha no filtro Funcionário.</p><?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php rodape(); ?>

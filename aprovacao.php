<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login(['aprovador', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $acao = (string)($_POST['acao'] ?? '');
    $obs = mb_substr(trim((string)($_POST['observacao'] ?? '')), 0, 300);
    if (!in_array($acao, ['aprovar', 'recusar'], true)) {
        redirect('aprovacao.php');
    }
    if ($acao === 'recusar' && $obs === '') {
        flash('Para recusar, escreva o motivo na observação.', 'erro');
        redirect('aprovacao.php#s' . $id);
    }
    $novo = $acao === 'aprovar' ? 'aprovada' : 'recusada';
    $n = q("UPDATE solicitacoes SET status = ?, aprovador_id = ?, decidido_em = NOW(), observacao = ?
            WHERE id = ? AND status = 'pendente' AND excluido_em IS NULL", [$novo, $u['id'], $obs, $id])->rowCount();
    flash($n ? 'Solicitação ' . ($novo === 'aprovada' ? 'aprovada.' : 'recusada.') : 'Essa solicitação já tinha sido decidida ou cancelada.', $n ? 'ok' : 'erro');
    redirect('aprovacao.php');
}

$rows = q("SELECT s.*, g.nome AS gestor_nome FROM solicitacoes s JOIN usuarios g ON g.id = s.gestor_id
           WHERE s.status = 'pendente' AND s.excluido_em IS NULL ORDER BY s.data, s.criado_em")->fetchAll();

/**
 * Raio-X para decidir: o que a folha do Domínio já pagou de hora extra a essa pessoa e quanto esta solicitação deve custar.
 * Liga a solicitação ao funcionário pela matrícula (= código no Domínio) ou, sem ela, pelo nome.
 */
$emp = folha_emp();
$ultFolha = q('SELECT MAX(data) FROM folha_he WHERE emp = ?', [$emp])->fetchColumn();
$raio = function (array $r) use ($emp, $ultFolha): ?array {
    if (!$ultFolha) return null;
    $cod = null;
    if (ctype_digit(trim((string)$r['matricula']))) {
        $c = (int)$r['matricula'];
        if (q('SELECT 1 FROM folha_he WHERE emp = ? AND cod_fun = ? LIMIT 1', [$emp, $c])->fetchColumn()) $cod = $c;
    }
    if ($cod === null) {
        $c = q('SELECT cod_fun FROM folha_he WHERE emp = ? AND UPPER(TRIM(nome)) = UPPER(TRIM(?)) ORDER BY data DESC LIMIT 1', [$emp, $r['colaborador']])->fetchColumn();
        if ($c !== false) $cod = (int)$c;
    }
    $fim = substr($ultFolha, 0, 7);
    $ini12 = date('Y-m', strtotime($fim . '-01 -11 months'));
    $ehHE = "(evento REGEXP '[0-9] *%' AND evento NOT LIKE '%DSR%' AND evento NOT LIKE '%REFLEXO%' AND evento NOT LIKE '%ANTERIOR%')";
    $o = ['cod' => $cod, 'fim' => $fim, 'meses' => [], 'depto' => '', 'cargo' => '', 'nomeFolha' => ''];
    // 12 competências da pessoa
    $porMes = [];
    if ($cod !== null) {
        $st = q("SELECT DATE_FORMAT(data, '%Y-%m') ym, MAX(depto) depto, MAX(cargo) cargo,
                        SUM(IF($ehHE, horas, 0)) h, SUM(IF($ehHE, valor, 0)) vhe,
                        SUM(IF(evento LIKE '%100%%' AND $ehHE, horas, 0)) h100, SUM(IF(evento LIKE '%100%%' AND $ehHE, valor, 0)) v100,
                        SUM(valor) v
                 FROM folha_he WHERE emp = ? AND cod_fun = ? AND data >= ? GROUP BY ym", [$emp, $cod, $ini12 . '-01']);
        foreach ($st as $x) { $porMes[$x['ym']] = $x; $o['depto'] = $x['depto']; $o['cargo'] = $x['cargo']; }
        $o['nomeFolha'] = (string)q('SELECT nome FROM folha_he WHERE emp = ? AND cod_fun = ? ORDER BY data DESC LIMIT 1', [$emp, $cod])->fetchColumn();
    }
    for ($i = 11; $i >= 0; $i--) {
        $ym = date('Y-m', strtotime($fim . "-01 -$i months"));
        $x = $porMes[$ym] ?? null;
        $o['meses'][] = ['ym' => $ym, 'h' => $x ? (float)$x['h'] : 0.0, 'v' => $x ? (float)$x['v'] : 0.0];
    }
    $ult6 = array_slice($o['meses'], -6);
    $o['media6'] = array_sum(array_column($ult6, 'v')) / 6;
    $o['mediaH6'] = array_sum(array_column($ult6, 'h')) / 6;
    $o['total12'] = array_sum(array_column($o['meses'], 'v'));
    $o['mesesCom'] = count(array_filter($o['meses'], fn($m) => $m['h'] > 0));
    $o['habitual'] = count(array_filter($ult6, fn($m) => $m['h'] > 0)) === 6;
    $o['ultimo'] = end($o['meses']);
    // valor da hora: hora extra 50% dos últimos 6 meses da pessoa; sem histórico, a média do departamento ou da empresa
    $h50 = 0; $v50 = 0; $vhe = 0; $vtot = 0;
    foreach ($porMes as $ym => $x) if ($ym > date('Y-m', strtotime($fim . '-01 -6 months'))) {
        $h50 += $x['h'] - $x['h100']; $v50 += $x['vhe'] - $x['v100']; $vhe += $x['vhe']; $vtot += $x['v'];
    }
    $ini6 = date('Y-m-01', strtotime($fim . '-01 -5 months'));
    $o['fonteHora'] = 'dela';
    if ($h50 < 2) {
        $ref = $o['depto'] !== '' ? q("SELECT SUM(IF($ehHE AND evento NOT LIKE '%100%%', horas, 0)) h, SUM(IF($ehHE AND evento NOT LIKE '%100%%', valor, 0)) v, SUM(IF($ehHE, valor, 0)) vhe, SUM(valor) vt
                                       FROM folha_he WHERE emp = ? AND depto = ? AND data >= ?", [$emp, $o['depto'], $ini6])->fetch() : null;
        if (!$ref || (float)$ref['h'] < 2) { $ref = q("SELECT SUM(IF($ehHE AND evento NOT LIKE '%100%%', horas, 0)) h, SUM(IF($ehHE AND evento NOT LIKE '%100%%', valor, 0)) v, SUM(IF($ehHE, valor, 0)) vhe, SUM(valor) vt
                                                         FROM folha_he WHERE emp = ? AND data >= ?", [$emp, $ini6])->fetch(); $o['fonteHora'] = 'empresa'; }
        else $o['fonteHora'] = 'depto';
        $h50 = (float)$ref['h']; $v50 = (float)$ref['v']; $vhe = (float)$ref['vhe']; $vtot = (float)$ref['vt'];
    }
    $o['hora50'] = $h50 > 0 ? $v50 / $h50 : 0.0;
    $o['dsr'] = $vhe > 0 ? max(0, ($vtot - $vhe) / $vhe) : 0.0;   // reflexo no DSR (e outros) proporcional ao que já é pago
    // esta solicitação: domingo vale 100%
    $dom = (int)date('w', strtotime($r['data'])) === 0;
    $hora = $dom ? $o['hora50'] / 1.5 * 2 : $o['hora50'];
    $o['domingo'] = $dom;
    $o['custo'] = $r['minutos'] / 60 * $hora;
    $o['custoDsr'] = $o['custo'] * $o['dsr'];
    // no mês da solicitação, aqui no sistema
    $m1 = date('Y-m-01', strtotime($r['data'])); $m2 = date('Y-m-t', strtotime($r['data']));
    $sis = q("SELECT COALESCE(SUM(CASE WHEN status = 'aprovada' THEN minutos END), 0) ap,
                     COALESCE(SUM(CASE WHEN status = 'pendente' AND id <> ? THEN minutos END), 0) pe,
                     SUM(status = 'aprovada') nap
              FROM solicitacoes WHERE excluido_em IS NULL AND data BETWEEN ? AND ? AND (matricula = ? AND matricula <> '' OR UPPER(TRIM(colaborador)) = UPPER(TRIM(?)))",
             [$r['id'], $m1, $m2, (string)$r['matricula'], $r['colaborador']])->fetch();
    $o['mesAprov'] = (int)$sis['ap']; $o['mesPend'] = (int)$sis['pe']; $o['mesNAprov'] = (int)$sis['nap'];
    $o['mesRef'] = $m1;
    $o['mesComEsta'] = $o['mesAprov'] / 60 * $o['hora50'] * (1 + $o['dsr']) + $o['custo'] + $o['custoDsr'];
    // comparação: média mensal por pessoa do departamento, nos últimos 6 meses
    $o['mediaDepto'] = 0.0;
    if ($o['depto'] !== '') {
        $d = q("SELECT SUM(valor) v, COUNT(DISTINCT cod_fun) p FROM folha_he WHERE emp = ? AND depto = ? AND data >= ?", [$emp, $o['depto'], $ini6])->fetch();
        if ((int)$d['p'] > 0) $o['mediaDepto'] = (float)$d['v'] / (int)$d['p'] / 6;
    }
    return $o;
};
$mesesAbr = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$rotMes = fn(string $ym) => $mesesAbr[(int)substr($ym, 5, 2)] . '/' . substr($ym, 2, 2);

cabecalho('Aprovação', $u, 'aprovacao');
bloco_stats(stats_mes(), 'Números de todos os gestores.');
?>
<p class="hint">Recusas precisam de uma observação, que o gestor vê na lista dele.</p>
<?php if (!$rows): ?>
  <div class="empty">Nenhuma solicitação aguardando aprovação.</div>
<?php else: ?>
<div class="queue">
<?php foreach ($rows as $r): ?>
  <div class="qitem" id="s<?= (int)$r['id'] ?>">
    <div style="min-width:0">
      <h3><?= e($r['colaborador']) ?></h3>
      <div class="qmeta">
        <span>Data <b><?= fmt_data($r['data']) ?></b></span>
        <span>Horário <b><?= hm($r['inicio']) ?>–<?= hm($r['fim']) ?></b></span>
        <span>Total <b><?= fmt_horas((int)$r['minutos']) ?></b></span>
        <?php if ($r['setor']): ?><span>Setor <?= e($r['setor']) ?></span><?php endif; ?>
        <?php if ($r['matricula']): ?><span>Matrícula <?= e($r['matricula']) ?></span><?php endif; ?>
      </div>
      <p class="motivo"><?= e($r['motivo']) ?></p>
      <div class="sub">Solicitado por <?= e($r['gestor_nome']) ?> em <?= fmt_dh($r['criado_em']) ?></div>
      <?php $x = $raio($r); if ($x): $maxV = max(1, max(array_column($x['meses'], 'v'))); ?>
      <div class="rx">
        <div class="rx-cab">
          <b>Raio-X da hora extra</b>
          <span class="sub"><?php if ($x['cod'] !== null): ?>Folha do Domínio até <?= $rotMes($x['fim']) ?><?= $x['depto'] ? ' · ' . e($x['depto']) : '' ?><?php if ($x['nomeFolha'] !== '' && mb_strtoupper(trim($x['nomeFolha'])) !== mb_strtoupper(trim($r['colaborador']))): ?> · <b class="rx-aviso">na folha a matrícula <?= e($r['matricula']) ?> é <?= e($x['nomeFolha']) ?></b><?php endif; ?><?php else: ?>Sem histórico na folha do Domínio com essa matrícula ou nome<?php endif; ?></span>
          <?php if ($x['habitual']): ?><em class="rx-tag hab" title="Hora extra em todas as 6 últimas competências: passa a integrar o salário (risco trabalhista)">Habitual · 6 de 6 meses</em><?php endif; ?>
          <?php if ($x['cod'] !== null && $x['mediaDepto'] > 0 && $x['media6'] > $x['mediaDepto'] * 1.5): ?><em class="rx-tag alto">Acima da média do setor</em><?php endif; ?>
        </div>
        <div class="rx-nums">
          <div class="rx-n destaque"><small>Esta solicitação custa</small><b>≈ <?= fmt_rs($x['custo'] + $x['custoDsr']) ?></b>
            <span><?= fmt_horas((int)$r['minutos']) ?> × <?= fmt_rs($x['domingo'] ? $x['hora50'] / 1.5 * 2 : $x['hora50']) ?>/h<?= $x['domingo'] ? ' (domingo, 100%)' : '' ?><?= $x['custoDsr'] > 0 ? ' + DSR ' . fmt_rs($x['custoDsr']) : '' ?><?= $x['fonteHora'] !== 'dela' ? ' · hora pela média ' . ($x['fonteHora'] === 'depto' ? 'do setor' : 'da empresa') : '' ?></span></div>
          <div class="rx-n"><small>No mês (<?= $rotMes(substr($x['mesRef'], 0, 7)) ?>) aqui no sistema</small><b><?= fmt_horas($x['mesAprov']) ?> aprovadas</b>
            <span>Com esta: <?= fmt_horas($x['mesAprov'] + (int)$r['minutos']) ?> ≈ <?= fmt_rs($x['mesComEsta']) ?><?= $x['mesPend'] ? ' · mais ' . fmt_horas($x['mesPend']) . ' pendentes' : '' ?></span></div>
          <?php if ($x['cod'] !== null): ?>
          <div class="rx-n"><small>Média por mês na folha</small><b><?= fmt_rs($x['media6']) ?></b>
            <span><?= number_format($x['mediaH6'], 1, ',', '.') ?> h por mês nos últimos 6<?= $x['mediaDepto'] > 0 ? ' · setor ' . fmt_rs($x['mediaDepto']) . ' por pessoa' : '' ?></span></div>
          <div class="rx-n"><small>Últimos 12 meses</small><b><?= fmt_rs($x['total12']) ?></b>
            <span>Hora extra em <?= $x['mesesCom'] ?> de 12 competências · <?= $rotMes($x['ultimo']['ym']) ?>: <?= fmt_rs($x['ultimo']['v']) ?></span></div>
          <?php endif; ?>
        </div>
        <?php if ($x['cod'] !== null): ?>
        <div class="rx-barras" aria-label="Hora extra paga nos últimos 12 meses">
          <?php foreach ($x['meses'] as $m): ?>
            <span title="<?= e($rotMes($m['ym']) . ': ' . fmt_rs($m['v']) . ' · ' . number_format($m['h'], 1, ',', '.') . ' h') ?>"><i style="height:<?= max($m['v'] > 0 ? 6 : 0, round($m['v'] / $maxV * 100)) ?>%"></i><small><?= $mesesAbr[(int)substr($m['ym'], 5, 2)] ?></small></span>
          <?php endforeach; ?>
          <a class="rx-ficha" href="painel.php?fun=<?= (int)$x['cod'] ?>">Ver ficha completa →</a>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <form class="qside" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <textarea name="observacao" maxlength="300" placeholder="Observação (obrigatória para recusar)" aria-label="Observação"></textarea>
      <div class="row">
        <button class="btn bad" type="submit" name="acao" value="recusar">Recusar</button>
        <button class="btn ok" type="submit" name="acao" value="aprovar">Aprovar</button>
      </div>
    </form>
  </div>
<?php endforeach; ?>
</div>
<?php endif;
rodape();

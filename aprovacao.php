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
            WHERE id = ? AND status = 'pendente'", [$novo, $u['id'], $obs, $id])->rowCount();
    flash($n ? 'Solicitação ' . ($novo === 'aprovada' ? 'aprovada.' : 'recusada.') : 'Essa solicitação já tinha sido decidida ou cancelada.', $n ? 'ok' : 'erro');
    redirect('aprovacao.php');
}

$rows = q("SELECT s.*, g.nome AS gestor_nome FROM solicitacoes s JOIN usuarios g ON g.id = s.gestor_id
           WHERE s.status = 'pendente' ORDER BY s.data, s.criado_em")->fetchAll();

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

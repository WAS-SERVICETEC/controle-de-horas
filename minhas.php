<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'cancelar') {
    csrf_check();
    $n = q("UPDATE solicitacoes SET status = 'cancelada', decidido_em = NOW(), observacao = 'Cancelada pelo gestor'
            WHERE id = ? AND gestor_id = ? AND status = 'pendente' AND excluido_em IS NULL", [(int)$_POST['id'], $u['id']])->rowCount();
    flash($n ? 'Solicitação cancelada.' : 'Essa solicitação já foi decidida e não pode mais ser cancelada.', $n ? 'ok' : 'erro');
    redirect('minhas.php');
}

$rows = q('SELECT s.*, a.nome AS aprovador_nome FROM solicitacoes s LEFT JOIN usuarios a ON a.id = s.aprovador_id
           WHERE s.gestor_id = ? AND s.excluido_em IS NULL ORDER BY s.criado_em DESC LIMIT 300', [$u['id']])->fetchAll();

cabecalho('Minhas solicitações', $u, 'minhas');
bloco_stats(stats_mes((int)$u['id']), 'Números das suas solicitações.');
if (!$rows): ?>
  <div class="empty">Você ainda não enviou solicitações. <a href="nova.php">Fazer a primeira</a>.</div>
<?php else: ?>
<div class="tablewrap"><table>
  <thead><tr><th>Data</th><th>Colaborador</th><th>Horário</th><th>Horas</th><th>Motivo</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="num"><?= fmt_data($r['data']) ?></td>
      <td><?= e($r['colaborador']) ?><div class="sub"><?= e(implode(' · ', array_filter([$r['matricula'], $r['setor']]))) ?></div></td>
      <td class="num"><?= hm($r['inicio']) ?>–<?= hm($r['fim']) ?></td>
      <td class="num"><?= fmt_horas((int)$r['minutos']) ?></td>
      <td><?= nl2br(e($r['motivo'])) ?>
        <?php if ($r['aprovador_nome']): ?><div class="sub"><?= e($r['aprovador_nome']) ?> em <?= fmt_dh($r['decidido_em']) ?></div><?php endif; ?>
        <?php if ($r['observacao']): ?><div class="sub">Obs.: <?= e($r['observacao']) ?></div><?php endif; ?></td>
      <td><?= pill($r['status']) ?></td>
      <td><?php if ($r['status'] === 'pendente'): ?>
        <form method="post" data-confirm="Cancelar esta solicitação?"><?= csrf_field() ?><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm" type="submit">Cancelar</button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif;
rodape();

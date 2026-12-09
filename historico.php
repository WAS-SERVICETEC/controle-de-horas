<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login();
$todos = pode_aprovar($u);
$admin = $u['perfil'] === 'admin';

// Lixeira (só administrador): excluir esconde a solicitação; na lixeira dá para restaurar ou apagar de vez.
$lixeira = $admin && isset($_GET['lixeira']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['acao'] ?? '', ['excluir', 'restaurar', 'apagar'], true)) {
    csrf_check();
    if (!$admin) { flash('Só o administrador pode excluir solicitações.', 'erro'); redirect('historico.php'); }
    $acao = $_POST['acao'];
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
    $n = 0;
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        if ($acao === 'excluir') $n = q("UPDATE solicitacoes SET excluido_em = NOW(), excluido_por = ? WHERE excluido_em IS NULL AND id IN ($in)", array_merge([$u['id']], $ids))->rowCount();
        elseif ($acao === 'restaurar') $n = q("UPDATE solicitacoes SET excluido_em = NULL, excluido_por = NULL WHERE excluido_em IS NOT NULL AND id IN ($in)", $ids)->rowCount();
        else $n = q("DELETE FROM solicitacoes WHERE excluido_em IS NOT NULL AND id IN ($in)", $ids)->rowCount();
    }
    $msg = ['excluir' => ' movida(s) para a lixeira.', 'restaurar' => ' restaurada(s).', 'apagar' => ' apagada(s) de vez.'][$acao];
    flash($n ? $n . ' solicitação(ões)' . $msg : 'Nenhuma solicitação marcada.', $n ? 'ok' : 'erro');
    $volta = (string)($_POST['volta'] ?? '');
    redirect('historico.php' . (str_starts_with($volta, '?') ? $volta : ''));
}

$mes = (string)($_GET['mes'] ?? date('Y-m'));
$status = (string)($_GET['status'] ?? '');
$busca = trim((string)($_GET['busca'] ?? ''));
$gestor = $todos ? (int)($_GET['gestor'] ?? 0) : (int)$u['id'];

$where = [$lixeira ? 's.excluido_em IS NOT NULL' : 's.excluido_em IS NULL'];
$params = [];
if (preg_match('/^\d{4}-\d{2}$/', $mes)) {
    $where[] = 's.data BETWEEN ? AND ?';
    $params[] = $mes . '-01';
    $params[] = date('Y-m-t', strtotime($mes . '-01'));
} else {
    $mes = '';
}
if (isset(STATUS[$status])) { $where[] = 's.status = ?'; $params[] = $status; } else { $status = ''; }
if ($busca !== '') { $where[] = 's.colaborador LIKE ?'; $params[] = '%' . $busca . '%'; }
if ($gestor) { $where[] = 's.gestor_id = ?'; $params[] = $gestor; }

$sql = 'SELECT s.*, g.nome AS gestor_nome, a.nome AS aprovador_nome, x.nome AS excluido_nome FROM solicitacoes s
        JOIN usuarios g ON g.id = s.gestor_id LEFT JOIN usuarios a ON a.id = s.aprovador_id LEFT JOIN usuarios x ON x.id = s.excluido_por'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.data DESC, s.id DESC LIMIT 2000';
$rows = q($sql, $params)->fetchAll();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="horas-extras-' . ($mes ?: 'todas') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Data', 'Colaborador', 'Matrícula', 'Setor', 'Início', 'Fim', 'Horas', 'Horas (decimal)', 'Motivo', 'Gestor', 'Status', 'Decidido por', 'Decidido em', 'Observação'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [fmt_data($r['data']), $r['colaborador'], $r['matricula'], $r['setor'], hm($r['inicio']), hm($r['fim']),
            fmt_horas((int)$r['minutos']), number_format($r['minutos'] / 60, 2, ',', ''), $r['motivo'], $r['gestor_nome'],
            STATUS[$r['status']], $r['aprovador_nome'] ?? '', fmt_dh($r['decidido_em']), $r['observacao']], ';');
    }
    exit;
}

$gestores = $todos ? q("SELECT DISTINCT g.id, g.nome FROM usuarios g JOIN solicitacoes s ON s.gestor_id = g.id WHERE s.excluido_em IS NULL ORDER BY g.nome")->fetchAll() : [];
$totAprov = array_sum(array_map(fn($r) => $r['status'] === 'aprovada' ? (int)$r['minutos'] : 0, $rows));

$nLixo = $admin ? (int)q('SELECT COUNT(*) FROM solicitacoes WHERE excluido_em IS NOT NULL')->fetchColumn() : 0;
cabecalho($lixeira ? 'Lixeira' : 'Histórico', $u, 'historico');
?>
<?php if ($admin): ?>
<div class="lixo-topo">
  <?php if ($lixeira): ?><h2>Lixeira</h2><span class="sub">Solicitações excluídas. Elas não contam em nenhuma tela.</span><a class="btn sm" href="historico.php">← Voltar ao histórico</a>
  <?php else: ?><a class="btn sm" href="historico.php?lixeira=1&amp;mes=">Lixeira<?= $nLixo ? ' (' . $nLixo . ')' : '' ?></a><?php endif; ?>
</div>
<?php endif; ?>
<form class="filters" method="get">
  <div class="f"><label for="mes">Mês</label><input id="mes" name="mes" type="month" value="<?= e($mes) ?>"></div>
  <div class="f"><label for="status">Status</label><select id="status" name="status"><option value="">Todos</option>
    <?php foreach (STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <?php if ($todos): ?>
  <div class="f"><label for="gestor">Gestor</label><select id="gestor" name="gestor"><option value="0">Todos</option>
    <?php foreach ($gestores as $g): ?><option value="<?= (int)$g['id'] ?>" <?= $gestor === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['nome']) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <?php if ($lixeira): ?><input type="hidden" name="lixeira" value="1"><?php endif; ?>
  <div class="f"><label for="busca">Colaborador</label><input id="busca" name="busca" value="<?= e($busca) ?>" placeholder="Buscar nome"></div>
  <button class="btn" type="submit">Filtrar</button>
  <button class="btn" type="submit" name="csv" value="1">Baixar planilha (CSV)</button>
</form>
<?php if (!$rows): ?>
  <div class="empty">Nenhuma solicitação neste filtro.</div>
<?php else: ?>
<?php if ($admin): ?>
<form method="post" id="f-excluir">
  <?= csrf_field() ?><input type="hidden" name="volta" value="<?= e($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '') ?>">
</form>
<div class="excl-barra"><label><input type="checkbox" data-marcar-todas> Marcar todas</label>
  <?php if ($lixeira): ?>
  <button class="btn sm" type="submit" form="f-excluir" name="acao" value="restaurar" data-excl-btn disabled>Restaurar</button>
  <button class="btn sm bad" type="submit" form="f-excluir" name="acao" value="apagar" data-excl-btn data-pergunta="Apagar de vez as solicitações marcadas? Não dá para desfazer." disabled>Apagar de vez</button>
  <span class="sub">Na lixeira: restaure o que foi excluído por engano ou apague de vez.</span>
  <?php else: ?>
  <button class="btn sm bad" type="submit" form="f-excluir" name="acao" value="excluir" data-excl-btn data-pergunta="Mover as solicitações marcadas para a lixeira?" disabled>Excluir</button>
  <span class="sub">Vai para a lixeira, de onde dá para restaurar. Só o administrador vê esta opção.</span>
  <?php endif; ?>
</div>
<?php endif; ?>
<div class="tablewrap"><table>
  <thead><tr><?php if ($admin): ?><th style="width:32px"></th><?php endif; ?><th>Data</th><th>Colaborador</th><th>Horário</th><th>Horas</th><th>Gestor</th><th>Status</th><th><?= $lixeira ? 'Exclusão' : 'Decisão' ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <?php if ($admin): ?><td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" form="f-excluir" data-excl aria-label="Marcar <?= e($r['colaborador']) ?>"></td><?php endif; ?>
      <td class="num"><?= fmt_data($r['data']) ?></td>
      <td><?= e($r['colaborador']) ?><div class="sub"><?= e(mb_strimwidth($r['motivo'], 0, 120, '…')) ?></div></td>
      <td class="num"><?= hm($r['inicio']) ?>–<?= hm($r['fim']) ?></td>
      <td class="num"><?= fmt_horas((int)$r['minutos']) ?></td>
      <td><?= e($r['gestor_nome']) ?></td>
      <td><?= pill($r['status']) ?></td>
      <?php if ($lixeira): ?><td>Excluída por <?= e($r['excluido_nome'] ?? '—') ?><div class="sub"><?= fmt_dh($r['excluido_em']) ?></div></td><?php else: ?>
      <td><?php if ($r['decidido_em']): ?><?= e($r['aprovador_nome'] ?? $r['gestor_nome']) ?><div class="sub"><?= fmt_dh($r['decidido_em']) ?></div><?php if ($r['observacao']): ?><div class="sub"><?= e($r['observacao']) ?></div><?php endif; ?><?php else: ?><span class="sub">—</span><?php endif; ?></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if ($admin): ?>
<script>
(function () {
  var marcas = [].slice.call(document.querySelectorAll('[data-excl]')), todas = document.querySelector('[data-marcar-todas]'), btns = [].slice.call(document.querySelectorAll('[data-excl-btn]'));
  btns.forEach(function (b) { b.dataset.rot = b.textContent; b.addEventListener('click', function (ev) { if (b.dataset.pergunta && !window.confirm(b.dataset.pergunta)) ev.preventDefault(); }); });
  var atu = function () { var n = marcas.filter(function (c) { return c.checked; }).length; btns.forEach(function (b) { b.disabled = !n; b.textContent = b.dataset.rot + (n ? ' (' + n + ')' : ''); }); todas.checked = n && n === marcas.length; };
  marcas.forEach(function (c) { c.addEventListener('change', atu); });
  todas.addEventListener('change', function () { marcas.forEach(function (c) { c.checked = todas.checked; }); atu(); });
})();
</script>
<?php endif; ?>
<p class="hint mono"><?= count($rows) ?> solicitação(ões) · <?= fmt_horas($totAprov) ?> aprovadas neste filtro</p>
<?php endif;
rodape();

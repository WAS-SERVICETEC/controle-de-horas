<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login();
$todos = pode_aprovar($u);

$mes = (string)($_GET['mes'] ?? date('Y-m'));
$status = (string)($_GET['status'] ?? '');
$busca = trim((string)($_GET['busca'] ?? ''));
$gestor = $todos ? (int)($_GET['gestor'] ?? 0) : (int)$u['id'];

$where = [];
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

$sql = 'SELECT s.*, g.nome AS gestor_nome, a.nome AS aprovador_nome FROM solicitacoes s
        JOIN usuarios g ON g.id = s.gestor_id LEFT JOIN usuarios a ON a.id = s.aprovador_id'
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

$gestores = $todos ? q("SELECT DISTINCT g.id, g.nome FROM usuarios g JOIN solicitacoes s ON s.gestor_id = g.id ORDER BY g.nome")->fetchAll() : [];
$totAprov = array_sum(array_map(fn($r) => $r['status'] === 'aprovada' ? (int)$r['minutos'] : 0, $rows));

cabecalho('Histórico', $u, 'historico');
?>
<form class="filters" method="get">
  <div class="f"><label for="mes">Mês</label><input id="mes" name="mes" type="month" value="<?= e($mes) ?>"></div>
  <div class="f"><label for="status">Status</label><select id="status" name="status"><option value="">Todos</option>
    <?php foreach (STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <?php if ($todos): ?>
  <div class="f"><label for="gestor">Gestor</label><select id="gestor" name="gestor"><option value="0">Todos</option>
    <?php foreach ($gestores as $g): ?><option value="<?= (int)$g['id'] ?>" <?= $gestor === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['nome']) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <div class="f"><label for="busca">Colaborador</label><input id="busca" name="busca" value="<?= e($busca) ?>" placeholder="Buscar nome"></div>
  <button class="btn" type="submit">Filtrar</button>
  <button class="btn" type="submit" name="csv" value="1">Baixar planilha (CSV)</button>
</form>
<?php if (!$rows): ?>
  <div class="empty">Nenhuma solicitação neste filtro.</div>
<?php else: ?>
<div class="tablewrap"><table>
  <thead><tr><th>Data</th><th>Colaborador</th><th>Horário</th><th>Horas</th><th>Gestor</th><th>Status</th><th>Decisão</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="num"><?= fmt_data($r['data']) ?></td>
      <td><?= e($r['colaborador']) ?><div class="sub"><?= e(mb_strimwidth($r['motivo'], 0, 120, '…')) ?></div></td>
      <td class="num"><?= hm($r['inicio']) ?>–<?= hm($r['fim']) ?></td>
      <td class="num"><?= fmt_horas((int)$r['minutos']) ?></td>
      <td><?= e($r['gestor_nome']) ?></td>
      <td><?= pill($r['status']) ?></td>
      <td><?php if ($r['decidido_em']): ?><?= e($r['aprovador_nome'] ?? $r['gestor_nome']) ?><div class="sub"><?= fmt_dh($r['decidido_em']) ?></div><?php if ($r['observacao']): ?><div class="sub"><?= e($r['observacao']) ?></div><?php endif; ?><?php else: ?><span class="sub">—</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="hint mono"><?= count($rows) ?> solicitação(ões) · <?= fmt_horas($totAprov) ?> aprovadas neste filtro</p>
<?php endif;
rodape();

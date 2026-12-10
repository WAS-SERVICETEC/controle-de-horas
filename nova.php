<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login();

$v = ['colaborador_id' => '', 'colaborador' => '', 'matricula' => '', 'setor' => $u['setor'], 'data' => date('Y-m-d'), 'inicio' => '18:00', 'fim' => '20:00', 'motivo' => ''];
$erros = [];
$temLista = (int)q('SELECT COUNT(*) FROM colaboradores WHERE ativo = 1')->fetchColumn() > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) {
        $v[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $colab = null;
    if ($v['colaborador_id'] !== '') {
        $colab = q('SELECT * FROM colaboradores WHERE id = ? AND ativo = 1', [(int)$v['colaborador_id']])->fetch() ?: null;
        if ($colab) {
            $v['colaborador'] = $colab['nome'];
            $v['matricula'] = $colab['matricula'];
            if ($v['setor'] === '') $v['setor'] = depto_dominio((string)$colab['matricula'], (string)$colab['nome']) ?: $colab['setor'];
        }
    }
    if (!$colab && $temLista) {
        $erros[] = 'Escolha o colaborador na lista: digite parte do nome e clique no nome certo.';
    }
    if ($v['colaborador'] === '' || mb_strlen($v['colaborador']) > 100) $erros[] = 'Informe o nome do colaborador.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['data']) || !strtotime($v['data'])) $erros[] = 'Informe uma data válida.';
    if (!preg_match('/^\d{2}:\d{2}$/', $v['inicio']) || !preg_match('/^\d{2}:\d{2}$/', $v['fim'])) $erros[] = 'Informe o horário de início e fim.';
    if ($v['motivo'] === '') $erros[] = 'Explique o motivo das horas extras.';
    if (mb_strlen($v['motivo']) > 1000) $erros[] = 'O motivo pode ter no máximo 1000 caracteres.';

    if (!$erros) {
        $min = minutos_entre($v['inicio'], $v['fim']);
        if ($min > 12 * 60) {
            $erros[] = 'O período passa de 12 horas. Confira o horário.';
        }
    }
    if (!$erros) {
        q('INSERT INTO solicitacoes (gestor_id, colaborador_id, colaborador, matricula, setor, data, inicio, fim, minutos, motivo) VALUES (?,?,?,?,?,?,?,?,?,?)', [
            $u['id'], $colab ? (int)$colab['id'] : null, $v['colaborador'], mb_substr($v['matricula'], 0, 20), mb_substr($v['setor'], 0, 60),
            $v['data'], $v['inicio'], $v['fim'], $min, $v['motivo'],
        ]);
        flash('Solicitação de ' . fmt_horas($min) . ' para ' . $v['colaborador'] . ' enviada para aprovação.');
        redirect('minhas.php');
    }
}

cabecalho('Nova solicitação', $u, 'nova');
bloco_stats(stats_mes((int)$u['id']), 'Números das suas solicitações.');
foreach ($erros as $er): ?><div class="flash erro"><?= e($er) ?></div><?php endforeach; ?>
<form class="card" method="post" novalidate>
  <?= csrf_field() ?>
  <div class="grid">
    <div class="f w2"><label for="colaborador">Colaborador</label>
      <div class="ac">
        <input id="colaborador" name="colaborador" required maxlength="100" autocomplete="off" role="combobox" aria-controls="colabLista" aria-autocomplete="list"
          placeholder="<?= $temLista ? 'Digite parte do nome ou a matrícula' : 'Nome completo' ?>" value="<?= e($v['colaborador']) ?>" <?= $temLista ? 'data-colab' : '' ?>>
        <ul id="colabLista" role="listbox" hidden></ul>
      </div>
      <input type="hidden" name="colaborador_id" value="<?= e($v['colaborador_id']) ?>">
      <span id="colabInfo" class="sub"><?= $v['colaborador_id'] !== '' ? 'Matrícula ' . e($v['matricula']) : '' ?></span></div>
    <div class="f"><label for="matricula">Matrícula</label><input id="matricula" name="matricula" maxlength="20" placeholder="Opcional" value="<?= e($v['matricula']) ?>"></div>
    <div class="f"><label for="setor">Setor</label><input id="setor" name="setor" maxlength="60" value="<?= e($v['setor']) ?>"></div>
    <div class="f"><label for="data">Data das horas extras</label><input id="data" name="data" type="date" required value="<?= e($v['data']) ?>"></div>
    <div class="f"><label for="inicio">Início</label><input id="inicio" name="inicio" type="time" required value="<?= e($v['inicio']) ?>"></div>
    <div class="f"><label for="fim">Fim</label><input id="fim" name="fim" type="time" required value="<?= e($v['fim']) ?>"></div>
    <div class="f"><label>Total</label><div class="calc" data-calc>—</div></div>
    <div class="f w4"><label for="motivo">Motivo / justificativa</label><textarea id="motivo" name="motivo" required maxlength="1000" placeholder="Explique por que as horas extras são necessárias"><?= e($v['motivo']) ?></textarea></div>
    <div class="actions"><button class="btn primary" type="submit">Enviar para aprovação</button></div>
  </div>
</form>
<?php rodape();

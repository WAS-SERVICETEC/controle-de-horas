<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login(['admin']);

/** Lê linhas "matrícula, nome[, setor]" de texto colado do Excel (tab) ou de CSV (; ou ,). */
function ler_linhas(string $texto): array
{
    $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
    if (!mb_check_encoding($texto, 'UTF-8')) {
        $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }
    $linhas = preg_split('/\r\n|\r|\n/', $texto);
    $sep = "\t";
    foreach ($linhas as $l) {
        if (trim($l) === '') continue;
        if (!str_contains($l, "\t")) $sep = str_contains($l, ';') ? ';' : ',';
        break;
    }
    $out = [];
    foreach ($linhas as $l) {
        if (trim($l) === '') continue;
        $c = array_map(fn($v) => trim($v, " \t\"'"), str_getcsv($l, $sep));
        if (count($c) < 2) continue;
        $mat = preg_replace('/\.0+$/', '', $c[0]);
        $nome = preg_replace('/\s+/', ' ', $c[1]);
        if ($mat === '' || $nome === '' || !preg_match('/\d/', $mat)) continue; // pula o cabeçalho
        $out[] = [mb_substr($mat, 0, 20), mb_substr($nome, 0, 100), mb_substr($c[2] ?? '', 0, 60)];
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'importar') {
        $texto = (string)($_POST['colar'] ?? '');
        if (!empty($_FILES['arquivo']['tmp_name']) && is_uploaded_file($_FILES['arquivo']['tmp_name'])) {
            $nomeArq = strtolower((string)$_FILES['arquivo']['name']);
            if (preg_match('/\.(xls|xlsx)$/', $nomeArq)) {
                flash('Arquivos do Excel (.xls/.xlsx) não são lidos direto. No Excel use "Salvar como → CSV" ou copie as colunas e cole no quadro abaixo.', 'erro');
                redirect('colaboradores.php');
            }
            $texto .= "\n" . file_get_contents($_FILES['arquivo']['tmp_name']);
        }
        $linhas = ler_linhas($texto);
        if (!$linhas) {
            flash('Nenhuma linha válida encontrada. Cada linha precisa ter matrícula e nome.', 'erro');
            redirect('colaboradores.php');
        }
        $novos = $atualizados = 0;
        $pdo = db();
        $pdo->beginTransaction();
        $sel = $pdo->prepare('SELECT id FROM colaboradores WHERE matricula = ?');
        $ins = $pdo->prepare('INSERT INTO colaboradores (matricula, nome, setor) VALUES (?,?,?)');
        $upd = $pdo->prepare("UPDATE colaboradores SET nome = ?, setor = IF(? = '', setor, ?), ativo = 1 WHERE id = ?");
        $vistos = [];
        foreach ($linhas as [$mat, $nome, $setor]) {
            $vistos[] = $mat;
            $sel->execute([$mat]);
            if ($id = $sel->fetchColumn()) {
                $upd->execute([$nome, $setor, $setor, $id]);
                $atualizados++;
            } else {
                $ins->execute([$mat, $nome, $setor]);
                $novos++;
            }
        }
        $inativados = 0;
        if (!empty($_POST['inativar_ausentes'])) {
            $ph = implode(',', array_fill(0, count($vistos), '?'));
            $st = $pdo->prepare("UPDATE colaboradores SET ativo = 0 WHERE ativo = 1 AND matricula NOT IN ($ph)");
            $st->execute($vistos);
            $inativados = $st->rowCount();
        }
        $pdo->commit();
        flash("Importação concluída: $novos novo(s), $atualizados atualizado(s)" . ($inativados ? ", $inativados inativado(s)" : '') . '.');
        redirect('colaboradores.php');
    }

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        $mat = trim((string)($_POST['matricula'] ?? ''));
        $nome = trim((string)($_POST['nome'] ?? ''));
        $setor = trim((string)($_POST['setor'] ?? ''));
        if ($mat === '' || $nome === '') {
            flash('Informe matrícula e nome.', 'erro');
            redirect('colaboradores.php');
        }
        if (q('SELECT id FROM colaboradores WHERE matricula = ? AND id <> ?', [$mat, $id])->fetchColumn()) {
            flash('Já existe um colaborador com essa matrícula.', 'erro');
            redirect('colaboradores.php' . ($id ? '?editar=' . $id : ''));
        }
        if ($id) {
            q('UPDATE colaboradores SET matricula = ?, nome = ?, setor = ? WHERE id = ?', [mb_substr($mat, 0, 20), mb_substr($nome, 0, 100), mb_substr($setor, 0, 60), $id]);
            flash('Colaborador atualizado.');
        } else {
            q('INSERT INTO colaboradores (matricula, nome, setor) VALUES (?,?,?)', [mb_substr($mat, 0, 20), mb_substr($nome, 0, 100), mb_substr($setor, 0, 60)]);
            flash('Colaborador cadastrado.');
        }
        redirect('colaboradores.php');
    }

    if ($acao === 'ativo') {
        q('UPDATE colaboradores SET ativo = 1 - ativo WHERE id = ?', [(int)$_POST['id']]);
        redirect('colaboradores.php?' . http_build_query(['busca' => $_POST['busca'] ?? '']));
    }
}

$busca = trim((string)($_GET['busca'] ?? ''));
$edit = isset($_GET['editar']) ? (q('SELECT * FROM colaboradores WHERE id = ?', [(int)$_GET['editar']])->fetch() ?: null) : null;
$params = [];
$where = '';
if ($busca !== '') {
    $where = 'WHERE nome LIKE ? OR matricula LIKE ? OR setor LIKE ?';
    $params = ['%' . $busca . '%', $busca . '%', '%' . $busca . '%'];
}
$lista = q("SELECT * FROM colaboradores $where ORDER BY ativo DESC, nome LIMIT 1000", $params)->fetchAll();
$tot = q('SELECT COUNT(*) AS t, SUM(ativo) AS a FROM colaboradores')->fetch();
$f = $edit ?? ['id' => 0, 'matricula' => '', 'nome' => '', 'setor' => ''];

cabecalho('Colaboradores', $u, 'colaboradores');
?>
<div class="card">
  <h2>Importar da planilha</h2>
  <p class="hint">No Excel, selecione as colunas <b>matrícula (ID)</b> e <b>nome</b> (e, se quiser, uma terceira com o <b>setor</b>), copie e cole aqui. Também dá para enviar um arquivo CSV. Quem já existe (mesma matrícula) é atualizado; ninguém é apagado.</p>
  <form method="post" enctype="multipart/form-data" class="grid">
    <?= csrf_field() ?><input type="hidden" name="acao" value="importar">
    <div class="f w4"><label for="colar">Colar do Excel</label><textarea id="colar" name="colar" rows="6" placeholder="431&#9;Nome do colaborador&#10;38&#9;Outro colaborador"></textarea></div>
    <div class="f w2"><label for="arquivo">Ou arquivo CSV</label><input id="arquivo" name="arquivo" type="file" accept=".csv,.txt"></div>
    <div class="f w2"><label><input type="checkbox" name="inativar_ausentes" value="1" style="width:auto"> Inativar quem não estiver na lista (desligados)</label></div>
    <div class="actions"><button class="btn primary" type="submit">Importar</button></div>
  </form>
</div>

<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
  <h2><?= $edit ? 'Editar colaborador' : 'Cadastrar um colaborador' ?></h2>
  <div class="grid">
    <div class="f"><label for="cm">Matrícula</label><input id="cm" name="matricula" required maxlength="20" value="<?= e($f['matricula']) ?>"></div>
    <div class="f w2"><label for="cn">Nome</label><input id="cn" name="nome" required maxlength="100" value="<?= e($f['nome']) ?>"></div>
    <div class="f"><label for="cs">Setor</label><input id="cs" name="setor" maxlength="60" value="<?= e($f['setor']) ?>"></div>
    <div class="actions"><?php if ($edit): ?><a class="btn" href="colaboradores.php">Cancelar</a><?php endif; ?><button class="btn primary" type="submit"><?= $edit ? 'Salvar' : 'Cadastrar' ?></button></div>
  </div>
</form>

<form class="filters" method="get">
  <div class="f"><label for="busca">Buscar</label><input id="busca" name="busca" value="<?= e($busca) ?>" placeholder="Nome, matrícula ou setor"></div>
  <button class="btn" type="submit">Buscar</button>
  <span class="hint"><?= (int)$tot['a'] ?> ativo(s) de <?= (int)$tot['t'] ?> cadastrado(s)</span>
</form>
<?php if (!$lista): ?>
  <div class="empty"><?= $busca ? 'Ninguém encontrado.' : 'Nenhum colaborador cadastrado ainda. Importe a planilha acima.' ?></div>
<?php else: ?>
<div class="tablewrap"><table>
  <thead><tr><th>Matrícula</th><th>Nome</th><th>Setor</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($lista as $c): ?>
    <tr>
      <td class="num"><?= e($c['matricula']) ?></td>
      <td><?= e($c['nome']) ?> <?php if (!$c['ativo']): ?><span class="pill inativo">Inativo</span><?php endif; ?></td>
      <td><?= e($c['setor']) ?></td>
      <td style="white-space:nowrap">
        <a class="btn sm" href="colaboradores.php?editar=<?= (int)$c['id'] ?>">Editar</a>
        <form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="acao" value="ativo"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="busca" value="<?= e($busca) ?>"><button class="btn sm <?= $c['ativo'] ? 'bad' : '' ?>" type="submit"><?= $c['ativo'] ? 'Inativar' : 'Reativar' ?></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif;
rodape();

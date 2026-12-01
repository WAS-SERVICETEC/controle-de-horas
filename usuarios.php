<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login(['admin']);

function senha_temporaria(): string
{
    $c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) $s .= $c[random_int(0, strlen($c) - 1)];
    return $s;
}

$edit = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = (string)($_POST['acao'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($acao === 'salvar') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $perfil = (string)($_POST['perfil'] ?? 'gestor');
        $setor = mb_substr(trim((string)($_POST['setor'] ?? '')), 0, 60);
        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(PERFIS[$perfil])) {
            flash('Preencha nome, um e-mail válido e o perfil.', 'erro');
            redirect('usuarios.php' . ($id ? '?editar=' . $id : ''));
        }
        $dup = q('SELECT id FROM usuarios WHERE email = ? AND id <> ?', [$email, $id])->fetchColumn();
        if ($dup) {
            flash('Já existe um usuário com esse e-mail.', 'erro');
            redirect('usuarios.php' . ($id ? '?editar=' . $id : ''));
        }
        if ($id) {
            if ($id === (int)$u['id'] && $perfil !== 'admin') {
                flash('Você não pode tirar o seu próprio perfil de administrador.', 'erro');
                redirect('usuarios.php?editar=' . $id);
            }
            q('UPDATE usuarios SET nome = ?, email = ?, perfil = ?, setor = ? WHERE id = ?', [$nome, $email, $perfil, $setor, $id]);
            flash('Usuário atualizado.');
        } else {
            $tmp = senha_temporaria();
            q('INSERT INTO usuarios (nome, email, senha_hash, perfil, setor, trocar_senha) VALUES (?,?,?,?,?,1)',
                [$nome, $email, password_hash($tmp, PASSWORD_DEFAULT), $perfil, $setor]);
            flash("Usuário criado. Senha temporária de $nome: $tmp (passe para a pessoa; ela vai trocar no primeiro acesso).");
        }
        redirect('usuarios.php');
    }
    if ($acao === 'senha' && $id) {
        $tmp = senha_temporaria();
        q('UPDATE usuarios SET senha_hash = ?, trocar_senha = 1 WHERE id = ?', [password_hash($tmp, PASSWORD_DEFAULT), $id]);
        $nome = q('SELECT nome FROM usuarios WHERE id = ?', [$id])->fetchColumn();
        flash("Nova senha temporária de $nome: $tmp");
        redirect('usuarios.php');
    }
    if ($acao === 'ativo' && $id) {
        if ($id === (int)$u['id']) {
            flash('Você não pode desativar o seu próprio usuário.', 'erro');
        } else {
            q('UPDATE usuarios SET ativo = 1 - ativo WHERE id = ?', [$id]);
            flash('Situação do usuário alterada.');
        }
        redirect('usuarios.php');
    }
}

if (isset($_GET['editar'])) {
    $edit = q('SELECT * FROM usuarios WHERE id = ?', [(int)$_GET['editar']])->fetch() ?: null;
}
$lista = q('SELECT * FROM usuarios ORDER BY ativo DESC, nome')->fetchAll();
$f = $edit ?? ['id' => 0, 'nome' => '', 'email' => '', 'perfil' => 'gestor', 'setor' => ''];

cabecalho('Usuários', $u, 'usuarios');
?>
<form class="card" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
  <h2><?= $edit ? 'Editar usuário' : 'Novo usuário' ?></h2>
  <div class="grid">
    <div class="f"><label for="nome">Nome</label><input id="nome" name="nome" required maxlength="100" value="<?= e($f['nome']) ?>"></div>
    <div class="f"><label for="email">E-mail</label><input id="email" name="email" type="email" required maxlength="150" value="<?= e($f['email']) ?>"></div>
    <div class="f"><label for="perfil">Perfil</label><select id="perfil" name="perfil">
      <?php foreach (PERFIS as $k => $l): ?><option value="<?= $k ?>" <?= $f['perfil'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="f"><label for="setor">Setor</label><input id="setor" name="setor" maxlength="60" value="<?= e($f['setor']) ?>"></div>
    <div class="actions">
      <?php if ($edit): ?><a class="btn" href="usuarios.php">Cancelar</a><?php endif; ?>
      <button class="btn primary" type="submit"><?= $edit ? 'Salvar alterações' : 'Criar usuário' ?></button>
    </div>
  </div>
  <p class="hint">Gestor: solicita horas extras. Aprovadora: aprova ou recusa. Administrador: faz tudo e cadastra usuários. Ao criar, o sistema mostra uma senha temporária.</p>
</form>

<div class="tablewrap"><table>
  <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Setor</th><th>Último acesso</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($lista as $p): ?>
    <tr>
      <td><?= e($p['nome']) ?> <?php if (!$p['ativo']): ?><span class="pill inativo">Inativo</span><?php endif; ?></td>
      <td><?= e($p['email']) ?></td>
      <td><?= e(PERFIS[$p['perfil']]) ?></td>
      <td><?= e($p['setor']) ?></td>
      <td class="num"><?= $p['ultimo_login'] ? fmt_dh($p['ultimo_login']) : '<span class="sub">nunca</span>' ?></td>
      <td style="white-space:nowrap">
        <a class="btn sm" href="usuarios.php?editar=<?= (int)$p['id'] ?>">Editar</a>
        <form class="inline" method="post" data-confirm="Gerar uma nova senha temporária para <?= e($p['nome']) ?>?"><?= csrf_field() ?><input type="hidden" name="acao" value="senha"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn sm" type="submit">Nova senha</button></form>
        <?php if ((int)$p['id'] !== (int)$u['id']): ?>
        <form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="acao" value="ativo"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn sm <?= $p['ativo'] ? 'bad' : '' ?>" type="submit"><?= $p['ativo'] ? 'Desativar' : 'Reativar' ?></button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php rodape();

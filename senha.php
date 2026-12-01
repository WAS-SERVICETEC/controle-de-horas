<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
$u = exigir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $atual = (string)($_POST['atual'] ?? '');
    $nova = (string)($_POST['nova'] ?? '');
    $conf = (string)($_POST['confirmacao'] ?? '');
    if (!password_verify($atual, $u['senha_hash'])) {
        flash('A senha atual está incorreta.', 'erro');
    } elseif (mb_strlen($nova) < 8) {
        flash('A nova senha precisa ter pelo menos 8 caracteres.', 'erro');
    } elseif ($nova !== $conf) {
        flash('A confirmação não bate com a nova senha.', 'erro');
    } else {
        q('UPDATE usuarios SET senha_hash = ?, trocar_senha = 0 WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        flash('Senha alterada.');
        redirect('index.php');
    }
    redirect('senha.php');
}

cabecalho('Minha senha', $u);
?>
<div class="login" style="margin-top:0">
  <form class="card" method="post">
    <?= csrf_field() ?>
    <h2>Trocar senha</h2>
    <div class="f"><label for="atual"><?= $u['trocar_senha'] ? 'Senha temporária' : 'Senha atual' ?></label><input id="atual" name="atual" type="password" required autocomplete="current-password"></div>
    <div class="f"><label for="nova">Nova senha</label><input id="nova" name="nova" type="password" required minlength="8" autocomplete="new-password"></div>
    <div class="f"><label for="confirmacao">Repita a nova senha</label><input id="confirmacao" name="confirmacao" type="password" required minlength="8" autocomplete="new-password"></div>
    <button class="btn primary" type="submit">Salvar nova senha</button>
  </form>
</div>
<?php rodape();

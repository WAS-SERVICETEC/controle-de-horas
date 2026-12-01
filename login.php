<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if (usuario()) {
    redirect('index.php');
}

$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $senha = (string)($_POST['senha'] ?? '');

    $_SESSION['tentativas'] = ($_SESSION['tentativas'] ?? 0);
    if ($_SESSION['tentativas'] >= 5 && time() - ($_SESSION['ultima_tentativa'] ?? 0) < 300) {
        flash('Muitas tentativas. Aguarde 5 minutos e tente de novo.', 'erro');
    } else {
        $u = q('SELECT * FROM usuarios WHERE email = ? AND ativo = 1', [$email])->fetch();
        if ($u && password_verify($senha, $u['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            unset($_SESSION['tentativas'], $_SESSION['ultima_tentativa']);
            q('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?', [$u['id']]);
            if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
            }
            redirect('index.php');
        }
        $_SESSION['tentativas']++;
        $_SESSION['ultima_tentativa'] = time();
        usleep(400000);
        flash('E-mail ou senha incorretos.', 'erro');
    }
}

cabecalho('Entrar');
?>
<div class="login">
  <form class="card" method="post" autocomplete="on">
    <?= csrf_field() ?>
    <div class="brand"><span class="mark">HE</span><span><strong><?= e(app_nome()) ?></strong><small>Entre com seu e-mail e senha</small></span></div>
    <div class="f"><label for="email">E-mail</label><input id="email" name="email" type="email" required autofocus value="<?= e($email) ?>"></div>
    <div class="f"><label for="senha">Senha</label><input id="senha" name="senha" type="password" required></div>
    <button class="btn primary" type="submit">Entrar</button>
    <p class="hint">Esqueceu a senha? Peça ao administrador do sistema para criar uma nova.</p>
  </form>
</div>
<?php rodape();

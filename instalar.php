<?php
// Cria o primeiro administrador. Só funciona enquanto não existe nenhum usuário no banco.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

try {
    $total = (int)q('SELECT COUNT(*) FROM usuarios')->fetchColumn();
} catch (PDOException $ex) {
    http_response_code(500);
    exit('Não foi possível ler a tabela de usuários. Confira o config.php e se o database/schema.sql foi rodado no banco.');
}
if ($total > 0) {
    flash('O sistema já está instalado. Entre com seu usuário.', 'aviso');
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nome = trim((string)($_POST['nome'] ?? ''));
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $senha = (string)($_POST['senha'] ?? '');
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($senha) < 8) {
        flash('Preencha nome, e-mail válido e uma senha de pelo menos 8 caracteres.', 'erro');
        redirect('instalar.php');
    }
    q("INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (?,?,?,'admin')", [$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
    flash('Administrador criado. Entre com o e-mail e a senha que você definiu.');
    redirect('login.php');
}

cabecalho('Instalação');
?>
<div class="login">
  <form class="card" method="post">
    <?= csrf_field() ?>
    <h2>Criar o administrador</h2>
    <p class="hint">Esta tela só aparece uma vez, enquanto o sistema não tem nenhum usuário.</p>
    <div class="f"><label for="nome">Nome</label><input id="nome" name="nome" required></div>
    <div class="f"><label for="email">E-mail</label><input id="email" name="email" type="email" required></div>
    <div class="f"><label for="senha">Senha (mínimo 8 caracteres)</label><input id="senha" name="senha" type="password" required minlength="8"></div>
    <button class="btn primary" type="submit">Criar administrador</button>
  </form>
</div>
<?php rodape();

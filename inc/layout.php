<?php
function cabecalho(string $titulo, ?array $u = null, string $ativo = ''): void
{
    $pend = 0;
    if ($u && pode_aprovar($u)) {
        $pend = (int)q("SELECT COUNT(*) FROM solicitacoes WHERE status = 'pendente' AND excluido_em IS NULL")->fetchColumn();
    }
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($titulo) ?> · <?= e(app_nome()) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap">
<link rel="stylesheet" href="assets/style.css?v=3">
</head>
<body>
<div class="wrap">
<?php if ($u): ?>
  <header class="top">
    <a class="brand" href="index.php">
      <span class="mark">HE</span>
      <span><strong><?= e(app_nome()) ?></strong><small>Solicitação e aprovação de horas extras</small></span>
    </a>
    <div class="who">
      <span><strong><?= e($u['nome']) ?></strong><small><?= e(PERFIS[$u['perfil']]) ?></small></span>
      <a class="btn sm" href="senha.php">Minha senha</a>
      <a class="btn sm" href="logout.php">Sair</a>
    </div>
  </header>
  <nav class="tabs">
    <a href="nova.php" class="<?= $ativo === 'nova' ? 'on' : '' ?>">Nova solicitação</a>
    <a href="minhas.php" class="<?= $ativo === 'minhas' ? 'on' : '' ?>">Minhas solicitações</a>
    <?php if (pode_aprovar($u)): ?>
      <a href="aprovacao.php" class="<?= $ativo === 'aprovacao' ? 'on' : '' ?>">Aprovação<?php if ($pend): ?> <span class="badge"><?= $pend ?></span><?php endif; ?></a>
    <?php endif; ?>
    <a href="historico.php" class="<?= $ativo === 'historico' ? 'on' : '' ?>">Histórico</a>
    <?php if (pode_aprovar($u)): ?>
      <a href="painel.php" class="<?= $ativo === 'painel' ? 'on' : '' ?>">Painel de horas</a>
    <?php endif; ?>
    <?php if ($u['perfil'] === 'admin'): ?>
      <a href="colaboradores.php" class="<?= $ativo === 'colaboradores' ? 'on' : '' ?>">Colaboradores</a>
      <a href="usuarios.php" class="<?= $ativo === 'usuarios' ? 'on' : '' ?>">Usuários</a>
    <?php endif; ?>
  </nav>
<?php endif; ?>
<?php foreach (flashes() as [$tipo, $msg]): ?>
  <div class="flash <?= e($tipo) ?>"><?= e($msg) ?></div>
<?php endforeach; ?>
<?php
}

function rodape(): void
{
    ?>
</div>
<script>
// Calcula o total de horas no formulário
document.querySelectorAll('[data-calc]').forEach(function (out) {
  var f = out.closest('form'), i = f.querySelector('[name=inicio]'), t = f.querySelector('[name=fim]');
  function upd() {
    if (!i.value || !t.value) { out.textContent = '—'; return; }
    var a = i.value.split(':'), b = t.value.split(':');
    var d = (+b[0] * 60 + +b[1]) - (+a[0] * 60 + +a[1]); if (d <= 0) d += 1440;
    out.textContent = Math.floor(d / 60) + 'h' + String(d % 60).padStart(2, '0');
  }
  i.addEventListener('input', upd); t.addEventListener('input', upd); upd();
});
// Busca de colaborador por parte do nome
document.querySelectorAll('[data-colab]').forEach(function (inp) {
  var f = inp.closest('form'), hid = f.querySelector('[name=colaborador_id]'), mat = f.querySelector('[name=matricula]'),
      set = f.querySelector('[name=setor]'), box = document.getElementById('colabLista'), info = document.getElementById('colabInfo'),
      itens = [], sel = -1, timer = null, seq = 0;
  function fechar() { box.hidden = true; sel = -1; }
  function marcar(i) { sel = i; Array.prototype.forEach.call(box.children, function (li, k) { li.setAttribute('aria-selected', k === i ? 'true' : 'false'); if (k === i) li.scrollIntoView({ block: 'nearest' }); }); }
  function escolher(c) {
    inp.value = c.nome; hid.value = c.id; mat.value = c.matricula; if (c.setor) set.value = c.setor;
    info.textContent = 'Matrícula ' + c.matricula + (c.setor ? ' · ' + c.setor + (c.dominio ? ' (departamento do Domínio)' : '') : ''); info.className = 'sub ok'; fechar();
  }
  function mostrar(lista) {
    itens = lista; box.replaceChildren();
    if (!lista.length) { var li = document.createElement('li'); li.className = 'vazio'; li.textContent = 'Ninguém encontrado com esse nome'; box.appendChild(li); box.hidden = false; return; }
    lista.forEach(function (c, i) {
      var li = document.createElement('li'); li.setAttribute('role', 'option');
      var n = document.createElement('span'); n.textContent = c.nome;
      var m = document.createElement('small'); m.textContent = c.matricula + (c.setor ? ' · ' + c.setor : '');
      li.append(n, m);
      li.addEventListener('mousedown', function (ev) { ev.preventDefault(); escolher(c); });
      box.appendChild(li);
    });
    box.hidden = false; marcar(0);
  }
  inp.addEventListener('input', function () {
    hid.value = ''; info.textContent = inp.value.trim().length >= 2 ? 'Escolha um nome da lista' : ''; info.className = 'sub';
    clearTimeout(timer);
    var q = inp.value.trim(); if (q.length < 2) { fechar(); return; }
    timer = setTimeout(function () {
      var my = ++seq;
      fetch('colaboradores_busca.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : []; })
        .then(function (l) { if (my === seq) mostrar(l); }).catch(function () {});
    }, 180);
  });
  inp.addEventListener('keydown', function (ev) {
    if (box.hidden || !itens.length) return;
    if (ev.key === 'ArrowDown') { ev.preventDefault(); marcar(Math.min(sel + 1, itens.length - 1)); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); marcar(Math.max(sel - 1, 0)); }
    else if (ev.key === 'Enter') { if (sel >= 0) { ev.preventDefault(); escolher(itens[sel]); } }
    else if (ev.key === 'Escape') { fechar(); }
  });
  inp.addEventListener('blur', function () { setTimeout(fechar, 120); });
});
// Confirmação embutida para botões perigosos
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
  f.addEventListener('submit', function (ev) { if (!window.confirm(f.dataset.confirm)) ev.preventDefault(); });
});
</script>
</body>
</html>
<?php
}

function stats_mes(?int $gestorId = null): array
{
    $ini = date('Y-m-01');
    $fim = date('Y-m-t');
    $where = $gestorId ? ' AND gestor_id = ' . (int)$gestorId : '';
    $r = q("SELECT
              SUM(status = 'pendente') AS pend,
              COALESCE(SUM(CASE WHEN status = 'aprovada' AND data BETWEEN ? AND ? THEN minutos END), 0) AS aprov,
              SUM(status <> 'cancelada' AND data BETWEEN ? AND ?) AS qtd
            FROM solicitacoes WHERE excluido_em IS NULL $where", [$ini, $fim, $ini, $fim])->fetch();
    return ['pend' => (int)$r['pend'], 'aprov' => (int)$r['aprov'], 'qtd' => (int)$r['qtd']];
}

function bloco_stats(array $s, string $escopo): void
{
    ?>
  <div class="stats">
    <div class="stat pend"><div class="l">Aguardando aprovação</div><div class="v"><?= $s['pend'] ?></div></div>
    <div class="stat ok"><div class="l">Aprovadas no mês</div><div class="v"><?= fmt_horas($s['aprov']) ?></div></div>
    <div class="stat"><div class="l">Solicitações no mês</div><div class="v"><?= $s['qtd'] ?></div></div>
  </div>
  <p class="hint"><?= e($escopo) ?></p>
<?php
}

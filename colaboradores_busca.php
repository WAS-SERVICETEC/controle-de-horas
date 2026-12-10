<?php
// Busca de colaboradores para o campo da solicitação. Devolve JSON.
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
if (!usuario()) {
    http_response_code(401);
    exit('[]');
}
migrar();

$termo = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($termo) < 2) {
    exit('[]');
}
// Cada pedaço digitado precisa aparecer no nome (em qualquer ordem) ou ser o começo da matrícula.
// "jo sil" encontra "João da Silva". A comparação ignora maiúsculas e acentos.
$where = [];
$params = [];
foreach (array_slice(preg_split('/\s+/', $termo), 0, 5) as $p) {
    $where[] = '(nome LIKE ? OR matricula LIKE ?)';
    $params[] = '%' . addcslashes($p, '%_\\') . '%';
    $params[] = addcslashes($p, '%_\\') . '%';
}
$rows = q('SELECT id, matricula, nome, setor FROM colaboradores WHERE ativo = 1 AND ' . implode(' AND ', $where) . ' ORDER BY nome LIMIT 15', $params)->fetchAll();
// o departamento vem da folha do Domínio quando a pessoa está lá; senão fica o do cadastro
foreach ($rows as &$r) {
    $d = depto_dominio((string)$r['matricula'], (string)$r['nome']);
    $r['dominio'] = $d !== '';
    if ($d !== '') $r['setor'] = $d;
}
unset($r);
echo json_encode($rows, JSON_UNESCAPED_UNICODE);

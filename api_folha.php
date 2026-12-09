<?php
/**
 * Recebe as horas extras pagas na folha (Domínio, empresa folha_empresa = 58) enviadas pelo script Perl do servidor Apoio
 * (apoio/form_otcbr_rh_horas_extras_dominio.pl). O Domínio fica na rede interna; o Apoio lê e manda para cá.
 *
 * POST JSON com cabeçalho X-Chave (= config folha_chave):
 *   {"empresa": 58, "desde": "2025-01-01", "linhas": [{"cod_fun":..,"cpf":..,"nome":..,"cod_cargo":..,"cargo":..,
 *    "cod_depto":..,"depto":..,"data":"AAAA-MM-DD","tipo":..,"cod_eve":..,"evento":..,"horas":..,"valor":..,"pd":..,"origem":..}]}
 * Troca tudo da empresa a partir de "desde" pelo que veio (o envio é sempre o retrato atual da folha).
 */
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$resp = function (int $st, array $d): never { http_response_code($st); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $resp(405, ['ok' => false, 'erro' => 'Use POST.']);
$chave = (string)($CONFIG['folha_chave'] ?? '');
if (strlen($chave) < 20) $resp(503, ['ok' => false, 'erro' => 'folha_chave não configurada no config.php (mínimo 20 caracteres).']);
if (!hash_equals($chave, (string)($_SERVER['HTTP_X_CHAVE'] ?? ''))) $resp(403, ['ok' => false, 'erro' => 'Chave inválida.']);

$d = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($d) || !isset($d['linhas']) || !is_array($d['linhas'])) $resp(400, ['ok' => false, 'erro' => 'JSON inválido.']);
$emp = (int)($d['empresa'] ?? 0);
if ($emp !== folha_emp()) $resp(400, ['ok' => false, 'erro' => 'Empresa ' . $emp . ' não é a configurada (' . folha_emp() . ').']);
$desde = (string)($d['desde'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $resp(400, ['ok' => false, 'erro' => 'Campo "desde" inválido.']);

migrar();
$txt = fn($v, int $n) => mb_substr(trim((string)$v), 0, $n);
$int = fn($v) => ($v === null || $v === '') ? null : (int)$v;
$num = function ($v): float { if (is_string($v)) $v = str_contains($v, ',') ? str_replace(['.', ','], ['', '.'], $v) : $v; return round((float)$v, 2); };
$dt = function ($v): ?string { $s = substr(trim((string)$v), 0, 10); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null; };

$pdo = db();
$n = 0;
try {
    $pdo->beginTransaction();
    q('DELETE FROM folha_he WHERE emp = ? AND data >= ?', [$emp, $desde]);
    $st = $pdo->prepare('INSERT INTO folha_he (emp, cod_fun, cpf, nome, cod_cargo, cargo, cod_depto, depto, data, tipo, cod_eve, evento, horas, valor, pd, origem)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($d['linhas'] as $l) {
        $data = $dt($l['data'] ?? '');
        if (!$data || $data < $desde || !isset($l['cod_fun'], $l['cod_eve'])) continue;
        $st->execute([$emp, (int)$l['cod_fun'], preg_replace('/\D/', '', (string)($l['cpf'] ?? '')), $txt($l['nome'] ?? '', 120), $int($l['cod_cargo'] ?? null), $txt($l['cargo'] ?? '', 120),
            $int($l['cod_depto'] ?? null), $txt($l['depto'] ?? '', 120), $data, $int($l['tipo'] ?? null), (int)$l['cod_eve'], $txt($l['evento'] ?? '', 120),
            $num($l['horas'] ?? 0), $num($l['valor'] ?? 0), $txt($l['pd'] ?? '', 2), $txt($l['origem'] ?? '', 10)]);
        $n++;
    }
    q('INSERT INTO folha_envios (emp, desde, linhas) VALUES (?,?,?)', [$emp, $desde, $n]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $resp(500, ['ok' => false, 'erro' => 'Falha ao gravar: ' . $e->getMessage()]);
}
$resp(200, ['ok' => true, 'linhas' => $n]);

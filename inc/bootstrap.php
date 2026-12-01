<?php
declare(strict_types=1);

$configFile = dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Falta o arquivo config.php. Copie o config.exemplo.php para config.php e preencha os dados do banco.');
}
$CONFIG = require $configFile;
date_default_timezone_set($CONFIG['fuso'] ?? 'America/Sao_Paulo');

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_name('CHSESS');
session_start();

const PERFIS = ['gestor' => 'Gestor', 'aprovador' => 'Aprovadora', 'admin' => 'Administrador'];
const STATUS = ['pendente' => 'Pendente', 'aprovada' => 'Aprovada', 'recusada' => 'Recusada', 'cancelada' => 'Cancelada'];

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . $CONFIG['db_host'] . ';dbname=' . $CONFIG['db_nome'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $CONFIG['db_usuario'], $CONFIG['db_senha'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function app_nome(): string
{
    global $CONFIG;
    return $CONFIG['app_nome'] ?? 'Controle de Horas';
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

// ---------- Mensagens ----------
function flash(string $msg, string $tipo = 'ok'): void
{
    $_SESSION['flash'][] = [$tipo, $msg];
}
function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// ---------- Autenticação ----------
function usuario(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT * FROM usuarios WHERE id = ? AND ativo = 1', [$_SESSION['uid']])->fetch() ?: null;
            if (!$u) {
                unset($_SESSION['uid']);
            }
        }
    }
    return $u;
}

function exigir_login(array $perfis = []): array
{
    $u = usuario();
    if (!$u) {
        redirect('login.php');
    }
    if ($u['trocar_senha'] && basename($_SERVER['SCRIPT_NAME']) !== 'senha.php') {
        flash('Defina uma nova senha antes de continuar.', 'aviso');
        redirect('senha.php');
    }
    if ($perfis && !in_array($u['perfil'], $perfis, true)) {
        http_response_code(403);
        flash('Você não tem acesso a essa página.', 'erro');
        redirect('index.php');
    }
    return $u;
}

function pode_aprovar(array $u): bool
{
    return in_array($u['perfil'], ['aprovador', 'admin'], true);
}

// ---------- Formatação ----------
function fmt_horas(int $min): string
{
    return intdiv($min, 60) . 'h' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT);
}
function fmt_data(?string $d): string
{
    return $d ? date('d/m/Y', strtotime($d)) : '';
}
function fmt_dh(?string $d): string
{
    return $d ? date('d/m/Y H:i', strtotime($d)) : '';
}
function hm(string $t): string
{
    return substr($t, 0, 5);
}
function minutos_entre(string $ini, string $fim): int
{
    [$ah, $am] = array_map('intval', explode(':', $ini));
    [$bh, $bm] = array_map('intval', explode(':', $fim));
    $d = ($bh * 60 + $bm) - ($ah * 60 + $am);
    if ($d <= 0) {
        $d += 1440; // passou da meia-noite
    }
    return $d;
}
function pill(string $status): string
{
    return '<span class="pill ' . e($status) . '">' . e(STATUS[$status] ?? $status) . '</span>';
}

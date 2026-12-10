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

/**
 * Atualiza o banco automaticamente quando uma versão nova do sistema precisa de tabelas
 * ou colunas novas. Roda uma vez por sessão e não apaga nada.
 */
function migrar(): void
{
    if (($_SESSION['migracao'] ?? 0) >= 4) {
        return;
    }
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS colaboradores (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        matricula VARCHAR(20) NOT NULL,
        nome VARCHAR(100) NOT NULL,
        setor VARCHAR(60) NOT NULL DEFAULT '',
        ativo TINYINT(1) NOT NULL DEFAULT 1,
        atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uk_colab_matricula (matricula),
        KEY idx_colab_nome (nome)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $tem = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'solicitacoes' AND COLUMN_NAME = 'colaborador_id'")->fetchColumn();
    if (!$tem) {
        $pdo->exec('ALTER TABLE solicitacoes ADD colaborador_id INT UNSIGNED NULL AFTER gestor_id, ADD KEY idx_solic_colab (colaborador_id)');
    }
    // horas extras pagas na folha (Domínio), enviadas pelo script do servidor Apoio (api_folha.php)
    $pdo->exec("CREATE TABLE IF NOT EXISTS folha_he (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        emp INT NOT NULL,
        cod_fun INT NOT NULL,
        cpf VARCHAR(14) NOT NULL DEFAULT '',
        nome VARCHAR(120) NOT NULL DEFAULT '',
        cod_cargo INT NULL,
        cargo VARCHAR(120) NOT NULL DEFAULT '',
        cod_depto INT NULL,
        depto VARCHAR(120) NOT NULL DEFAULT '',
        data DATE NOT NULL,
        tipo INT NULL,
        cod_eve INT NOT NULL,
        evento VARCHAR(120) NOT NULL DEFAULT '',
        horas DECIMAL(10,2) NOT NULL DEFAULT 0,
        valor DECIMAL(12,2) NOT NULL DEFAULT 0,
        pd VARCHAR(2) NOT NULL DEFAULT '',
        origem VARCHAR(10) NOT NULL DEFAULT '',
        PRIMARY KEY (id),
        KEY idx_fhe_data (emp, data),
        KEY idx_fhe_fun (emp, cod_fun),
        KEY idx_fhe_depto (emp, cod_depto)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS folha_envios (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        emp INT NOT NULL, desde DATE NOT NULL, linhas INT NOT NULL, em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // lixeira: excluir só esconde; "apagar de vez" remove
    $tem = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'solicitacoes' AND COLUMN_NAME = 'excluido_em'")->fetchColumn();
    if (!$tem) {
        $pdo->exec('ALTER TABLE solicitacoes ADD excluido_em DATETIME NULL, ADD excluido_por INT UNSIGNED NULL, ADD KEY idx_solic_excl (excluido_em)');
    }
    $_SESSION['migracao'] = 4;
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
    migrar();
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
function fmt_hdec(float $h): string
{
    return number_format($h, 2, ',', '.') . ' h';
}
function fmt_rs(float $v): string
{
    return 'R$ ' . number_format($v, 2, ',', '.');
}
function folha_emp(): int
{
    global $CONFIG;
    return (int)($CONFIG['folha_empresa'] ?? 58);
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

/**
 * Departamento do funcionário na folha do Domínio (o mais recente que veio pelo envio do Apoio).
 * Procura pela matrícula (= código do funcionário no Domínio) e, sem ela, pelo nome igual.
 */
function depto_dominio(string $matricula, string $nome): string
{
    static $cache = [];
    $k = $matricula . '|' . mb_strtoupper(trim($nome));
    if (isset($cache[$k])) return $cache[$k];
    $d = false;
    try {
        if (ctype_digit(trim($matricula))) {
            $d = q('SELECT depto FROM folha_he WHERE emp = ? AND cod_fun = ? ORDER BY data DESC LIMIT 1', [folha_emp(), (int)$matricula])->fetchColumn();
        }
        if (($d === false || $d === '') && trim($nome) !== '') {
            $d = q('SELECT depto FROM folha_he WHERE emp = ? AND UPPER(TRIM(nome)) = UPPER(TRIM(?)) ORDER BY data DESC LIMIT 1', [folha_emp(), $nome])->fetchColumn();
        }
    } catch (Throwable $e) { $d = false; }
    return $cache[$k] = $d === false ? '' : depto_nome((string)$d);
}

/** "PRODUÇÃO SURFAÇAGEM" → "Produção Surfaçagem" (preposições minúsculas). */
function depto_nome(string $d): string
{
    $d = mb_convert_case(mb_strtolower(trim($d)), MB_CASE_TITLE, 'UTF-8');
    return preg_replace_callback('/\s(De|Da|Do|Das|Dos|E)\b/u', fn($m) => ' ' . mb_strtolower($m[1]), $d);
}


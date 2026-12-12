<?php
declare(strict_types=1);

// API do app Tech Santos Treino (Android). JSON in/out, autenticação por token Bearer.
require_once __DIR__ . '/../../db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function treino_tabelas(): void
{
    static $ok = false;
    if ($ok) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL UNIQUE,
        nome VARCHAR(120) NOT NULL,
        senha_hash VARCHAR(255) NOT NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_tokens (
        token_hash CHAR(64) PRIMARY KEY,
        usuario_id INT NOT NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (usuario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_backups (
        usuario_id INT PRIMARY KEY,
        dados MEDIUMTEXT NOT NULL,
        atualizado_em DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_limites (
        chave VARCHAR(120) NOT NULL,
        dia DATE NOT NULL,
        n INT NOT NULL DEFAULT 0,
        PRIMARY KEY (chave, dia)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // assinatura: por enquanto só liberada manualmente (Play Billing entra na publicação)
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_assinaturas (
        usuario_id INT PRIMARY KEY,
        ate DATETIME NOT NULL,
        origem VARCHAR(40) NOT NULL DEFAULT 'manual',
        atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // fotos reconhecidas pela IA (o plano grátis tem TREINO_FOTOS_GRATIS)
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_fotos_uso (
        usuario_id INT PRIMARY KEY,
        n INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // resultado por foto: hash exato (sha256) e perceptual (dHash 64 bits em hex)
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_foto_cache (
        sha CHAR(64) PRIMARY KEY,
        dhash CHAR(16) NOT NULL DEFAULT '',
        tipo VARCHAR(40) NOT NULL,
        confirmado TINYINT NOT NULL DEFAULT 0,
        usos INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (atualizado_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // colunas novas (12/2026): quem enviou a foto, se gastou foto grátis e se ela foi devolvida no "Não é esse?"
    $cols = $pdo->query("SHOW COLUMNS FROM treino_foto_cache LIKE 'usuario_id'")->fetch();
    if (!$cols) {
        $pdo->exec("ALTER TABLE treino_foto_cache
            ADD COLUMN usuario_id INT NOT NULL DEFAULT 0,
            ADD COLUMN contou TINYINT NOT NULL DEFAULT 0,
            ADD COLUMN devolvida TINYINT NOT NULL DEFAULT 0");
    }
    // versões anteriores do backup (até 3 por usuário), para desfazer uma sobrescrita acidental
    $pdo->exec("CREATE TABLE IF NOT EXISTS treino_backups_hist (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        dados MEDIUMTEXT NOT NULL,
        atualizado_em DATETIME NOT NULL,
        guardado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (usuario_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ok = true;
}

const TREINO_FOTOS_GRATIS = 3;

/** Plano do usuário: assinante e fotos grátis restantes. */
function plano_usuario(int $usuarioId): array
{
    treino_tabelas();
    $pdo = db();
    $st = $pdo->prepare('SELECT ate FROM treino_assinaturas WHERE usuario_id = ? AND ate > NOW()');
    $st->execute([$usuarioId]);
    $ate = $st->fetchColumn();
    $st = $pdo->prepare('SELECT n FROM treino_fotos_uso WHERE usuario_id = ?');
    $st->execute([$usuarioId]);
    $usadas = (int)$st->fetchColumn();
    $assinante = $ate !== false;
    return [
        'assinante' => $assinante,
        'assinatura_ate' => $assinante ? (string)$ate : null,
        'fotos_gratis' => TREINO_FOTOS_GRATIS,
        'fotos_usadas' => $usadas,
        'fotos_restantes' => $assinante ? null : max(0, TREINO_FOTOS_GRATIS - $usadas),
    ];
}

function responder(int $status, array $dados): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function corpo_json(int $maxBytes = 1_000_000): array
{
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) responder(413, ['erro' => 'Requisição grande demais.']);
    $d = json_decode($raw, true);
    if (!is_array($d)) responder(400, ['erro' => 'JSON inválido.']);
    return $d;
}

/** Conta uso por chave/dia; responde 429 se passar do limite. */
function limitar(string $chave, int $maxPorDia): void
{
    treino_tabelas();
    $pdo = db();
    $pdo->prepare('INSERT INTO treino_limites (chave, dia, n) VALUES (?, CURDATE(), 1) ON DUPLICATE KEY UPDATE n = n + 1')->execute([$chave]);
    $st = $pdo->prepare('SELECT n FROM treino_limites WHERE chave = ? AND dia = CURDATE()');
    $st->execute([$chave]);
    if ((int)$st->fetchColumn() > $maxPorDia) responder(429, ['erro' => 'Limite diário atingido. Tente amanhã.']);
}

function ip_cliente(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0');
}

/** Usuário do token Bearer, ou 401. */
function usuario_autenticado(): array
{
    treino_tabelas();
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+([A-Za-z0-9]{40,100})$/', $h, $m)) responder(401, ['erro' => 'Faça login.']);
    $st = db()->prepare('SELECT u.id, u.email, u.nome FROM treino_tokens t JOIN treino_usuarios u ON u.id = t.usuario_id WHERE t.token_hash = ?');
    $st->execute([hash('sha256', $m[1])]);
    $u = $st->fetch();
    if (!$u) responder(401, ['erro' => 'Sessão expirada. Faça login de novo.']);
    return $u;
}

function novo_token(int $usuarioId): string
{
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO treino_tokens (token_hash, usuario_id) VALUES (?, ?)')->execute([hash('sha256', $token), $usuarioId]);
    return $token;
}

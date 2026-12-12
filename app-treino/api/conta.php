<?php
declare(strict_types=1);

// POST {acao: registrar|entrar|plano|sair|apagar, ...}
require_once __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['erro' => 'Use POST.']);
treino_tabelas();
$d = corpo_json(20_000);
$acao = (string)($d['acao'] ?? '');
$pdo = db();

if ($acao === 'registrar' || $acao === 'entrar') {
    // por IP mais folgado (academia/4G compartilham IP); por e-mail mais apertado (tentativa de senha)
    limitar('conta:' . ip_cliente(), 150);
    $email = mb_strtolower(trim((string)($d['email'] ?? '')));
    $senha = (string)($d['senha'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) responder(422, ['erro' => 'E-mail inválido.']);
    limitar('contaemail:' . hash('sha256', $email), 20);
    if (strlen($senha) < 8) responder(422, ['erro' => 'A senha precisa ter pelo menos 8 caracteres.']);

    $st = $pdo->prepare('SELECT id, nome, senha_hash FROM treino_usuarios WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    if ($acao === 'registrar') {
        if ($u) responder(409, ['erro' => 'Esse e-mail já tem conta. Use Entrar.']);
        $nome = trim((string)($d['nome'] ?? ''));
        if ($nome === '' || mb_strlen($nome) > 120) responder(422, ['erro' => 'Informe seu nome.']);
        $pdo->prepare('INSERT INTO treino_usuarios (email, nome, senha_hash) VALUES (?, ?, ?)')->execute([$email, $nome, password_hash($senha, PASSWORD_DEFAULT)]);
        $id = (int)$pdo->lastInsertId();
        responder(200, ['token' => novo_token($id), 'nome' => $nome, 'email' => $email, 'plano' => plano_usuario($id)]);
    }

    if (!$u || !password_verify($senha, $u['senha_hash'])) responder(401, ['erro' => 'E-mail ou senha incorretos.']);
    responder(200, ['token' => novo_token((int)$u['id']), 'nome' => $u['nome'], 'email' => $email, 'plano' => plano_usuario((int)$u['id'])]);
}

if ($acao === 'plano') {
    $u = usuario_autenticado();
    responder(200, ['plano' => plano_usuario((int)$u['id'])]);
}

if ($acao === 'sair') {
    $u = usuario_autenticado();
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $token = preg_replace('/^Bearer\s+/', '', $h);
    $pdo->prepare('DELETE FROM treino_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    responder(200, ['ok' => true]);
}

if ($acao === 'apagar') {
    // LGPD: apaga conta, tokens e backup
    $u = usuario_autenticado();
    $pdo->prepare('DELETE FROM treino_backups WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('DELETE FROM treino_backups_hist WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('UPDATE treino_foto_cache SET usuario_id = 0 WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('DELETE FROM treino_fotos_uso WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('DELETE FROM treino_assinaturas WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('DELETE FROM treino_tokens WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('DELETE FROM treino_usuarios WHERE id = ?')->execute([$u['id']]);
    responder(200, ['ok' => true]);
}

responder(400, ['erro' => 'Ação desconhecida.']);

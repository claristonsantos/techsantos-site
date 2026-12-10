<?php
declare(strict_types=1);

// GET: devolve o último backup do usuário. POST {dados: {...}}: grava (substitui).
require_once __DIR__ . '/lib.php';

$u = usuario_autenticado();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = $pdo->prepare('SELECT dados, atualizado_em FROM treino_backups WHERE usuario_id = ?');
    $st->execute([$u['id']]);
    $r = $st->fetch();
    if (!$r) responder(404, ['erro' => 'Nenhum backup ainda.']);
    responder(200, ['dados' => json_decode($r['dados'], true), 'atualizado_em' => $r['atualizado_em']]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    limitar('backup:' . $u['id'], 200);
    $d = corpo_json(8_000_000);
    if (!isset($d['dados']) || !is_array($d['dados'])) responder(422, ['erro' => 'Sem dados.']);
    $json = json_encode($d['dados'], JSON_UNESCAPED_UNICODE);
    $pdo->prepare('INSERT INTO treino_backups (usuario_id, dados, atualizado_em) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE dados = VALUES(dados), atualizado_em = VALUES(atualizado_em)')
        ->execute([$u['id'], $json]);
    responder(200, ['ok' => true, 'bytes' => strlen($json)]);
}

responder(405, ['erro' => 'Use GET ou POST.']);

<?php
declare(strict_types=1);

// GET: devolve o último backup do usuário. POST {dados: {...}}: grava (substitui).
require_once __DIR__ . '/lib.php';

$u = usuario_autenticado();
treino_tabelas();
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
    // guarda a versão anterior (no máximo 1 por hora, até 3 por usuário) antes de substituir
    $pdo->prepare('INSERT INTO treino_backups_hist (usuario_id, dados, atualizado_em)
        SELECT usuario_id, dados, atualizado_em FROM treino_backups
        WHERE usuario_id = ? AND dados <> ? AND NOT EXISTS (
            SELECT 1 FROM (SELECT guardado_em FROM treino_backups_hist WHERE usuario_id = ? ORDER BY id DESC LIMIT 1) h
            WHERE h.guardado_em > NOW() - INTERVAL 1 HOUR)')
        ->execute([$u['id'], $json, $u['id']]);
    $st = $pdo->prepare('SELECT id FROM treino_backups_hist WHERE usuario_id = ? ORDER BY id DESC LIMIT 3');
    $st->execute([$u['id']]);
    $manter = $st->fetchAll(PDO::FETCH_COLUMN);
    if (count($manter) === 3) {
        $pdo->prepare('DELETE FROM treino_backups_hist WHERE usuario_id = ? AND id < ?')->execute([$u['id'], (int)end($manter)]);
    }
    $pdo->prepare('INSERT INTO treino_backups (usuario_id, dados, atualizado_em) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE dados = VALUES(dados), atualizado_em = VALUES(atualizado_em)')
        ->execute([$u['id'], $json]);
    responder(200, ['ok' => true, 'bytes' => strlen($json)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    limitar('backup:' . $u['id'], 200);
    $pdo->prepare('DELETE FROM treino_backups WHERE usuario_id = ?')->execute([$u['id']]);
    $pdo->prepare('DELETE FROM treino_backups_hist WHERE usuario_id = ?')->execute([$u['id']]);
    responder(200, ['ok' => true]);
}

responder(405, ['erro' => 'Use GET, POST ou DELETE.']);

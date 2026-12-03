<?php
declare(strict_types=1);

// Recebe as métricas de YouTube e TikTok enviadas pelo computador do dono (tools/placar_reels_push.py).
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inc/placar_reels.php';

header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals(SETUP_KEY, (string)($_SERVER['HTTP_X_PLACAR_KEY'] ?? ''))) {
    http_response_code(403);
    exit('{"erro":"forbidden"}');
}
$corpo = file_get_contents('php://input', false, null, 0, 3000000);
$dados = json_decode((string)$corpo, true);
if (!is_array($dados)) {
    http_response_code(400);
    exit('{"erro":"json"}');
}
$pdo = db();
placar_schema($pdo);
$res = [];
foreach (['youtube', 'tiktok', 'instagram', 'facebook'] as $rede) {
    if (!isset($dados[$rede]) || !is_array($dados[$rede])) continue;
    $res[$rede] = 0;
    foreach (array_slice($dados[$rede], 0, 3000) as $p) {
        if (is_array($p)) $res[$rede] += (int)placar_salvar($pdo, $rede, $p);
    }
}
echo json_encode($res);

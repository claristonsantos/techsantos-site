<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inc/placar_reels.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único: primeira coleta Meta do placar (testa o mesmo código do cron).
header('Content-Type: text/plain; charset=utf-8');
set_time_limit(0);
ignore_user_abort(true);
@unlink(__FILE__);
$pdo = db();
placar_schema($pdo);
foreach (['instagram', 'facebook'] as $rede) { [$n, $erro] = placar_coletar_meta($pdo, $rede); echo "$rede|$n|" . ($erro ?? 'ok') . "\n"; flush(); }

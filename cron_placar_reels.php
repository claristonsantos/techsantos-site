<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inc/placar_reels.php';

set_time_limit(0);
$pdo = db();
placar_schema($pdo);
foreach (['instagram', 'facebook'] as $rede) {
    [$n, $erro] = placar_coletar_meta($pdo, $rede);
    echo date('Y-m-d H:i:s') . " - {$rede}: {$n} reels" . ($erro ? " | ERRO: {$erro}" : '') . "\n";
}

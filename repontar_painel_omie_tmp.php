<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único (09/12/2026, pedido do dono): troca o vídeo do Painel da Semana #1 pela v7 (gancho 3D, narração em tomada única) no IG #785 e Threads #786.
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
$pdo = db();
$old = 'https://media.techsantos.com.br/reels/painel-semana-01-omie.mp4';
$new = 'https://media.techsantos.com.br/reels/painel-semana-01-omie-v7.mp4';
$h = @get_headers($new, true);
if (!is_array($h) || !str_contains((string)($h[0] ?? ''), '200')) { echo "MIDIA|ERRO\n"; exit; }
$up = $pdo->prepare("UPDATE social_posts SET imagem_url = ? WHERE id IN (785, 786) AND imagem_url = ? AND status = 'pendente'");
$up->execute([$new, $old]);
echo "atualizados: " . $up->rowCount() . "\n";
foreach ($pdo->query("SELECT id, canal, agendado_para, status, imagem_url FROM social_posts WHERE id IN (785, 786, 787)") as $r) echo "#{$r['id']} {$r['canal']} {$r['agendado_para']} {$r['status']} " . basename($r['imagem_url']) . "\n";

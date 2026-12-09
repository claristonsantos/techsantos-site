<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/meta_social.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único (09/12/2026): move o Reel Painel da Semana #1 (IG #785, Threads #786, FB #787) para fugir do Reel #687 já agendado às 22:00 UTC de 10/12.
// Novo: IG e FB 15:00 UTC (12h BRT), Threads 15:30 UTC. Lista os outros posts do dia (só id, canal, horário e início da legenda).
header('Content-Type: text/plain; charset=utf-8');
set_time_limit(0);
@unlink(__FILE__);
$pdo = db();
$url = 'https://media.techsantos.com.br/reels/painel-semana-01-omie.mp4';
$pdo->prepare("UPDATE social_posts SET agendado_para='2026-12-10 15:00:00' WHERE id=785 AND canal='instagram' AND imagem_url=? AND status='pendente'")->execute([$url]);
$pdo->prepare("UPDATE social_posts SET agendado_para='2026-12-10 15:30:00' WHERE id=786 AND canal='threads' AND imagem_url=? AND status='pendente'")->execute([$url]);
$fb = $pdo->prepare("SELECT meta_post_id, legenda FROM social_posts WHERE id=787 AND canal='facebook' AND imagem_url=? AND status='agendado_meta'");
$fb->execute([$url]);
$row = $fb->fetch(PDO::FETCH_ASSOC);
if ($row) {
    $e = null;
    $del = meta_delete_facebook_post((string)$row['meta_post_id'], $e);
    echo "FB delete antigo: " . ($del ? 'ok' : "ERRO $e") . "\n";
    if ($del) {
        $e2 = null;
        $vid = meta_schedule_facebook_reel($row['legenda'], $url, strtotime('2026-12-10 15:00:00 UTC'), $e2);
        if ($vid) { $pdo->prepare("UPDATE social_posts SET agendado_para='2026-12-10 15:00:00', meta_post_id=? WHERE id=787")->execute([$vid]); echo "FB novo: $vid\n"; }
        else { $pdo->prepare("UPDATE social_posts SET status='erro' WHERE id=787")->execute(); echo "FB reagendar ERRO: $e2\n"; }
    }
}
foreach ($pdo->query("SELECT id, canal, tipo, agendado_para, status, LEFT(REPLACE(legenda, '\n', ' '), 90) l, imagem_url FROM social_posts WHERE status IN ('pendente','agendado_meta') AND agendado_para BETWEEN '2026-12-10 00:00:00' AND '2026-12-11 06:00:00' ORDER BY agendado_para") as $r) {
    echo "{$r['agendado_para']} #{$r['id']} {$r['canal']}/{$r['tipo']} {$r['status']} | " . basename((string)$r['imagem_url']) . " | {$r['l']}\n";
}

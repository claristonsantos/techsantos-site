<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/meta_social.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único: troca os cortes de Excel agendados pela versão em tela cheia. Idempotente; Facebook em lotes de 2.
header('Content-Type: text/plain; charset=utf-8');
set_time_limit(0);
ignore_user_abort(true);
$slugs = json_decode('["xl-dias-corridos", "xl-dias-uteis", "xl-dias-sabado", "xl-idade-datadif", "xl-prazo-diatrabalho", "xl-se-simples", "xl-se-e", "xl-se-ou", "xl-ses-faixas", "xl-procv", "xl-procv-nd", "xl-procx", "xl-procx-esquerda", "xl-pct-crescimento", "xl-pct-total", "xl-pct-desconto", "xl-pct-aumento", "xl-horas-dia", "xl-hora-extra", "xl-horas-semana", "xl-horas-decimais", "xl-contse", "xl-somase", "xl-somases", "xl-contse-maior", "xl-lista-suspensa", "xl-lista-cores"]', true);
$pdo = db();
$base = 'https://media.techsantos.com.br/';
$ok = function (string $url): bool { $h = @get_headers($url, true); return is_array($h) && str_contains((string)($h[0] ?? ''), '200'); };
$limite = gmdate('Y-m-d H:i:s', time() + 900);
$out = []; $feitos = 0; $resta = 0;
$up = $pdo->prepare("UPDATE social_posts SET imagem_url=? WHERE imagem_url=? AND canal IN ('instagram','threads') AND status='pendente' AND agendado_para > ?");
foreach ($slugs as $s) {
    foreach ([["reels/$s.mp4", "reels/$s-v2.mp4"], ["stories/2026-12/$s.jpg", "stories/2026-12/$s-v2.jpg"]] as [$velho, $novo]) {
        if (!$ok($base . $novo)) { $out[] = "MIDIA|ERRO|$novo"; continue; }
        $up->execute([$base . $novo, $base . $velho, $limite]);
        if ($up->rowCount()) $out[] = "TROCADO|$novo|" . $up->rowCount();
    }
}
$err = null;
$lista = meta_graph_get(META_PAGE_ID . '/scheduled_posts', ['access_token' => META_PAGE_TOKEN, 'fields' => 'id', 'limit' => 100], $err);
$agendados = array_column($lista['data'] ?? [], 'id');
foreach (['1846320690835493', '1846320857502143'] as $velho) {
    $id = META_PAGE_ID . '_' . $velho;
    if (!in_array($id, $agendados, true)) continue;
    $err = null;
    $out[] = "FB|ANTIGO|$velho|" . (meta_delete_facebook_post($id, $err) ? 'cancelado' : "NAO_CANCELADO $err");
}
$fb = $pdo->prepare("SELECT id, legenda, agendado_para, meta_post_id FROM social_posts WHERE canal='facebook' AND imagem_url=? AND status='agendado_meta' AND agendado_para > ? ORDER BY agendado_para");
$set = $pdo->prepare("UPDATE social_posts SET imagem_url=?, meta_post_id=? WHERE id=?");
foreach ($slugs as $s) {
    $novo = $base . "reels/$s-v2.mp4";
    $fb->execute([$base . "reels/$s.mp4", gmdate('Y-m-d H:i:s', time() + 1500)]);
    foreach ($fb->fetchAll() as $r) {
        if ($feitos >= 2) { $resta++; continue; }
        if (!$ok($novo)) { $out[] = "FB|MIDIA_ERRO|$s"; continue; }
        $feitos++;
        $error = null;
        $vid = meta_schedule_facebook_reel($r['legenda'], $novo, strtotime($r['agendado_para'] . ' UTC'), $error);
        if ($vid === null) { $out[] = "FB|ERRO|$s|$error"; continue; }
        $set->execute([$novo, $vid, $r['id']]);
        $error = null;
        $apagou = meta_delete_facebook_post(META_PAGE_ID . '_' . $r['meta_post_id'], $error);
        $out[] = "FB|OK|$s|$vid|antigo {$r['meta_post_id']} " . ($apagou ? 'cancelado' : "NAO_CANCELADO $error");
    }
}
foreach ($pdo->query("SELECT canal, tipo, status, SUM(imagem_url LIKE '%-v2.%') novos, COUNT(*) n FROM social_posts WHERE (imagem_url LIKE '%/reels/xl-%' OR imagem_url LIKE '%/stories/2026-12/xl-%') GROUP BY canal, tipo, status ORDER BY canal, tipo, status") as $r) $out[] = "SALDO|{$r['canal']}|{$r['tipo']}|{$r['status']}|{$r['novos']}/{$r['n']}";
if ($resta === 0) @unlink(__FILE__);
$out[] = "RESTA|$resta";
echo implode("\n", $out) . "\n";

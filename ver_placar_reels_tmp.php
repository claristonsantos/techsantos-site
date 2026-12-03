<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/meta_social.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Temporário, somente leitura: métricas dos Reels (IG/FB), uma página por chamada. ?fim=1 apaga o arquivo.
header('Content-Type: application/json; charset=utf-8');
if (isset($_GET['fim'])) { @unlink(__FILE__); exit('{"fim":true}'); }
set_time_limit(90);
$rede = ($_GET['rede'] ?? 'ig') === 'fb' ? 'fb' : 'ig';
$after = preg_replace('/[^A-Za-z0-9_=\-]/', '', (string)($_GET['after'] ?? ''));
$multi = function (array $urls): array {
    $mh = curl_multi_init(); $hs = [];
    foreach ($urls as $k => $u) { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25]); curl_multi_add_handle($mh, $c); $hs[$k] = $c; }
    do { curl_multi_exec($mh, $run); curl_multi_select($mh, 1.0); } while ($run > 0);
    $out = []; foreach ($hs as $k => $c) { $out[$k] = json_decode((string)curl_multi_getcontent($c), true) ?: []; curl_multi_remove_handle($mh, $c); }
    return $out;
};
if ($rede === 'ig') {
    $tok = META_IG_TOKEN;
    $u = meta_ig_graph_url(META_IG_USER_ID . '/media') . '?' . http_build_query(array_filter(['fields' => 'id,media_product_type,timestamp,like_count,comments_count,caption,permalink', 'limit' => 25, 'after' => $after, 'access_token' => $tok]));
} else {
    $tok = META_PAGE_TOKEN;
    $u = 'https://graph.facebook.com/v25.0/' . META_PAGE_ID . '/video_reels?' . http_build_query(array_filter(['fields' => 'id,created_time,description,permalink_url', 'limit' => 25, 'after' => $after, 'access_token' => $tok]));
}
$page = $multi([$u])[0];
if (isset($page['error'])) exit(json_encode(['erro' => $page['error']['message']]));
$req = [];
foreach ($page['data'] ?? [] as $i => $x) {
    if ($rede === 'ig') {
        if (($x['media_product_type'] ?? '') !== 'REELS') continue;
        $req[$i] = meta_ig_graph_url($x['id'] . '/insights') . '?' . http_build_query(['metric' => 'reach,views,saved,shares,ig_reels_avg_watch_time', 'access_token' => $tok]);
    } else $req[$i] = 'https://graph.facebook.com/v25.0/' . $x['id'] . '/video_insights?' . http_build_query(['metric' => 'blue_reels_play_count,post_impressions_unique,post_video_avg_time_watched', 'access_token' => $tok]);
}
$ins = $req ? $multi($req) : [];
$items = [];
foreach ($ins as $i => $r) {
    $x = $page['data'][$i]; $v = [];
    foreach ($r['data'] ?? [] as $d) $v[$d['name']] = $d['values'][0]['value'] ?? null;
    $items[] = ['id' => $x['id'], 'data' => substr($x['timestamp'] ?? $x['created_time'] ?? '', 0, 10), 'texto' => mb_substr((string)($x['caption'] ?? $x['description'] ?? ''), 0, 160),
        'link' => $x['permalink'] ?? $x['permalink_url'] ?? '', 'likes' => $x['like_count'] ?? null, 'coment' => $x['comments_count'] ?? null, 'm' => $v, 'erro' => $r['error']['message'] ?? null];
}
echo json_encode(['items' => $items, 'next' => isset($page['paging']['next']) ? ($page['paging']['cursors']['after'] ?? '') : ''], JSON_UNESCAPED_UNICODE);

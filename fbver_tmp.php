<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/meta_social.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único, somente leitura: formato dos agendamentos no Facebook.
header('Content-Type: text/plain; charset=utf-8');
$err = null;
$r = meta_graph_get(META_PAGE_ID . '/scheduled_posts', ['access_token' => META_PAGE_TOKEN, 'fields' => 'id,message,scheduled_publish_time', 'limit' => 100], $err);
if ($r === null) exit("ERRO $err");
foreach (($r['data'] ?? []) as $p) {
    $t = $p['scheduled_publish_time'] ?? 0; $t = is_numeric($t) ? (int)$t : strtotime((string)$t);
    echo gmdate('m-d H:i', $t), ' | ', str_replace(META_PAGE_ID, 'PAGE', $p['id']), ' | ', mb_substr(str_replace("\n", ' ', $p['message'] ?? ''), 0, 45), "\n";
}
foreach (['1846320690835493', '1846320857502143', '1846618627472366'] as $id) {
    $e = null;
    $v = meta_graph_get($id, ['access_token' => META_PAGE_TOKEN, 'fields' => 'id,post_id,published,scheduled_publish_time'], $e);
    echo $id, ' => ', $v === null ? "ERRO $e" : str_replace(META_PAGE_ID, 'PAGE', json_encode($v)), "\n";
}

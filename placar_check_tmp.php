<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/inc/placar_reels.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único: valida a sintaxe da página do placar e a consulta de ganho em 7 dias.
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
foreach (['admin/placar_reels.php', 'inc/placar_reels.php', 'admin/_partials.php', 'api_placar_reels.php', 'cron_placar_reels.php'] as $f) {
    try { token_get_all(file_get_contents(__DIR__ . '/' . $f), TOKEN_PARSE); echo "sintaxe ok $f\n"; } catch (Throwable $e) { echo "ERRO $f L{$e->getLine()} {$e->getMessage()}\n"; }
}
$src = file_get_contents(__DIR__ . '/admin/placar_reels.php');
preg_match('/\$pdo->prepare\("(SELECT p\.\*.*?)"\);/s', $src, $m);
try { $s = db()->prepare(str_replace('{$sqlWhere}', 'WHERE p.rede = ?', $m[1])); $c = date('Y-m-d', time() - 7 * 86400); $s->execute([$c, $c, 'tiktok']); $r = $s->fetchAll(PDO::FETCH_ASSOC); echo 'consulta ok ' . count($r) . ' ganho ' . array_sum(array_column($r, 'ganho')) . "\n"; } catch (Throwable $e) { echo 'ERRO consulta ' . $e->getMessage() . "\n"; }
foreach (db()->query('SELECT rede, COUNT(*) n, SUM(views) v, MAX(atualizado_em) u FROM reel_posts GROUP BY rede') as $r) echo "{$r['rede']}|{$r['n']}|{$r['v']}|{$r['u']}\n";
echo 'PHP ' . PHP_VERSION . "\n";

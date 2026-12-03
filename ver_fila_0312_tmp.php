<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único, somente leitura: fila de publicações sociais.
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
$pdo = db();
$q = function (string $t, string $sql) use ($pdo) { echo "== $t\n"; try { foreach ($pdo->query($sql) as $r) echo "  " . implode(' | ', array_map(fn($k) => (string)$r[$k], array_filter(array_keys($r), 'is_string'))) . "\n"; } catch (Throwable $e) { echo "  ERRO " . $e->getMessage() . "\n"; } };
$q('agora', "SELECT NOW()");
$q('futuros por canal/status', "SELECT canal, status, COUNT(*) n, MIN(agendado_para) prox, MAX(agendado_para) ultimo FROM social_posts WHERE agendado_para >= NOW() GROUP BY canal, status ORDER BY canal");
$q('lista futura', "SELECT agendado_para, canal, tipo, status, LEFT(REPLACE(legenda, CHAR(10), ' '), 60) FROM social_posts WHERE agendado_para >= NOW() ORDER BY agendado_para, canal LIMIT 80");
$q('atrasados ou com erro 7d', "SELECT agendado_para, canal, tipo, status, LEFT(COALESCE(erro_msg,''), 110) FROM social_posts WHERE agendado_para >= NOW() - INTERVAL 7 DAY AND agendado_para < NOW() AND status <> 'publicado' AND status <> 'agendado_meta' ORDER BY agendado_para");

<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único, somente leitura: confere o agendamento dos cortes de Excel.
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
$pdo = db();
foreach ($pdo->query("SELECT canal, tipo, status, COUNT(*) n, MIN(agendado_para) a, MAX(agendado_para) b FROM social_posts WHERE imagem_url LIKE 'https://media.techsantos.com.br/%/xl-%' OR imagem_url LIKE 'https://media.techsantos.com.br/stories/2026-12/xl-%' GROUP BY canal, tipo, status ORDER BY canal, tipo") as $r) echo "{$r['canal']}|{$r['tipo']}|{$r['status']}|{$r['n']}|{$r['a']}|{$r['b']}\n";
echo "-- duplicados\n";
foreach ($pdo->query("SELECT canal, imagem_url, COUNT(*) n FROM social_posts WHERE imagem_url LIKE '%/xl-%' GROUP BY canal, imagem_url HAVING n > 1") as $r) echo "{$r['canal']}|{$r['imagem_url']}|{$r['n']}\n";

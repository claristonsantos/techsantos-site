<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
$pdo = db();
$st = $pdo->prepare("UPDATE social_auto_reply_rules SET ativo = 0 WHERE id = 16 AND palavra_chave = 'BLACK'");
$st->execute();
echo 'linhas atualizadas: ' . $st->rowCount() . "\n";
foreach ($pdo->query("SELECT id, palavra_chave, ativo FROM social_auto_reply_rules WHERE id IN (16,17) ORDER BY id") as $r) echo json_encode($r) . "\n";

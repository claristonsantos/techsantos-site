<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único: troca "7 dias de garantia" por "30 dias de garantia" nas respostas automáticas ativas
// (o site oferece garantia incondicional de 30 dias) e lista os pedidos Pix do combo pendentes, sem dados pessoais.
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
$pdo = db();
$antes = $pdo->query("SELECT id, palavra_chave FROM social_auto_reply_rules WHERE ativo = 1 AND mensagem LIKE '%7 dias de garantia%'")->fetchAll(PDO::FETCH_ASSOC);
$up = $pdo->prepare("UPDATE social_auto_reply_rules SET mensagem = REPLACE(mensagem, '7 dias de garantia', '30 dias de garantia') WHERE ativo = 1 AND mensagem LIKE '%7 dias de garantia%'");
$up->execute();
echo "regras alteradas: " . $up->rowCount() . "\n";
foreach ($antes as $r) echo "  id=" . $r['id'] . " " . $r['palavra_chave'] . "\n";
$resto = (int)$pdo->query("SELECT COUNT(*) FROM social_auto_reply_rules WHERE ativo = 1 AND mensagem LIKE '%7 dias%'")->fetchColumn();
echo "regras ativas ainda com '7 dias': $resto\n";
echo "pedidos combo pendentes (id, data, rota, tem_whatsapp):\n";
foreach ($pdo->query("SELECT id, DATE_FORMAT(criado_em,'%d/%m %H:%i') d, IF(mercadopago_payment_id IS NULL,'cartao','pix') rota, IF(COALESCE(telefone,'')='','nao','sim') wa FROM pedidos WHERE oferta='natal-2026' AND status='pendente' AND email NOT LIKE '%techsantos%' AND email NOT LIKE '%claristonsantos%' AND email NOT LIKE '%.invalid' ORDER BY id") as $r) {
    echo "  #{$r['id']} {$r['d']} {$r['rota']} whatsapp={$r['wa']}\n";
}

<?php
declare(strict_types=1);
if(php_sapi_name()!=='cli'){http_response_code(403);exit('CLI only.');}
require_once __DIR__.'/db.php'; require_once __DIR__.'/mercadopago.php'; require_once __DIR__.'/pedidos.php';
// Pedidos com preference_id (cartão) OU payment_id (Pix): o Pix nunca recebe
// preference_id, então o SELECT antigo ignorava todo pedido Pix pendente.
$pedidos=db()->query("SELECT id, mercadopago_payment_id FROM pedidos WHERE status='pendente' AND (mercadopago_preference_id IS NOT NULL OR mercadopago_payment_id IS NOT NULL) AND criado_em>=DATE_SUB(NOW(),INTERVAL 14 DAY) ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$aprovados=0; $erros=0;
compra_ensure_schema(db());
foreach($pedidos as $row){
 $id=(int)$row['id'];
 try{
  $payment=null;
  if(!empty($row['mercadopago_payment_id'])){
   // Pix: consulta direta do pagamento pelo id gravado no checkout.
   $payment=mercadopago_get_payment((string)$row['mercadopago_payment_id']);
   if(!$payment||($payment['status']??'')!=='approved')continue;
  }else{
   $payment=mercadopago_search_approved_payment('PEDIDO-'.$id);if(!$payment)continue;
  }
  if(!pagamento_cobre_pedido((int)$id,$payment))continue;
  marcar_pedido_pago($id,$payment['payer']['identification']['number']??null,(string)$payment['id']);compra_avisar(db(),$id);$aprovados++;
 }catch(Throwable $e){$erros++;error_log('Reconciliação pedido '.$id.': '.$e->getMessage());}
}
echo date('Y-m-d H:i:s')." - verificados=".count($pedidos)." aprovados={$aprovados} erros={$erros}\n";
if($erros>0)exit(1);

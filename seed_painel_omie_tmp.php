<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/meta_social.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único (aprovado pelo dono em 09/12/2026): agenda o Reel "Painel da Semana #1 — Omie" para 10/12/2026.
// IG + Facebook 22:00 UTC (19h BRT), Threads 15:00 UTC (12h BRT). Idempotente. Horários UTC.
header('Content-Type: text/plain; charset=utf-8');
set_time_limit(0);
ignore_user_abort(true);
@unlink(__FILE__);
$p = json_decode(<<<'JSON'
{"file": "painel-semana-01-omie.mp4", "ig": "Usa Omie ERP e ainda monta DRE e fluxo de caixa exportando relatório pra planilha?\n\nEsse template de Power BI puxa os dados direto da API do Omie e monta 4 telas:\n→ Visão geral: receita, despesa, resultado e margem\n→ Fluxo de caixa: recebido x pago, conta por conta\n→ Contas em aberto: a receber, a pagar e vencidos\n→ DRE mês a mês, no seu plano de contas\n\nComo instala: cola a App Key e o App Secret do Omie e clica em Atualizar. Só precisa do Power BI Desktop (gratuito). Vem com manual passo a passo.\n\nBom pra fechar o ano com a DRE pronta, sem copiar e colar.\n\nR$ 147 · licença para 1 empresa · 30 dias de garantia pela Hotmart\n\nComente OMIE que eu te mando o link no direct.\n\nPainel da Semana #1.\nValores do vídeo: dados de exemplo da conta de teste do Omie.\nProduto compatível com Omie ERP, sem vínculo oficial com a Omie.\n\n#powerbi #omie #omieerp #dre #fluxodecaixa #dashboard #contabilidade #gestaofinanceira", "th": "Usa Omie e ainda exporta relatório pra planilha pra montar DRE?\n\nFiz um template de Power BI que puxa direto da API do Omie: visão geral, fluxo de caixa (recebido x pago por conta), contas em aberto e DRE mês a mês no seu plano de contas.\n\nCola App Key e App Secret, clica em Atualizar. Só precisa do Power BI Desktop (gratuito).\n\nR$ 147, licença pra 1 empresa, 30 dias de garantia:\nhttps://go.hotmart.com/M108684943N?dp=1\n\nPainel da Semana #1 · compatível com Omie ERP, sem vínculo oficial.", "ig_when": "2026-12-10 22:00:00", "th_when": "2026-12-10 15:00:00"}
JSON, true);
$pdo = db();
$out = [];
$url = 'https://media.techsantos.com.br/reels/' . $p['file'];
$h = @get_headers($url, true);
if (!is_array($h) || !str_contains((string)($h[0] ?? ''), '200')) { echo "MIDIA|ERRO|$url\n"; exit; }
$exists = $pdo->prepare("SELECT id FROM social_posts WHERE canal=? AND imagem_url=? LIMIT 1");
$ins = $pdo->prepare("INSERT INTO social_posts (canal,tipo,midia_tipo,legenda,imagem_url,link_url,carousel_urls,agendado_para,status,meta_post_id) VALUES (?,?,?,?,?,NULL,?,?,?,?)");
$exists->execute(['instagram', $url]);
if (!$exists->fetchColumn()) { $ins->execute(['instagram', 'reels', 'video', $p['ig'], $url, null, $p['ig_when'], 'pendente', null]); $out[] = "IG|OK|" . $pdo->lastInsertId(); } else $out[] = "IG|IGNORADO";
$exists->execute(['threads', $url]);
if (!$exists->fetchColumn()) { $ins->execute(['threads', 'reels', 'video', $p['th'], $url, null, $p['th_when'], 'pendente', null]); $out[] = "THREADS|OK|" . $pdo->lastInsertId(); } else $out[] = "THREADS|IGNORADO";
$exists->execute(['facebook', $url]);
if ($exists->fetchColumn()) { $out[] = "FB|IGNORADO"; }
else {
    $error = null;
    $vid = meta_schedule_facebook_reel($p['ig'], $url, strtotime($p['ig_when'] . ' UTC'), $error);
    if ($vid === null) $out[] = "FB|ERRO|$error";
    else { $ins->execute(['facebook', 'reels', 'video', $p['ig'], $url, null, $p['ig_when'], 'agendado_meta', $vid]); $out[] = "FB|OK|$vid"; }
}
$q = $pdo->query("SELECT id, canal, tipo, agendado_para, status FROM social_posts WHERE status IN ('pendente','agendado_meta') AND agendado_para BETWEEN '2026-12-10 00:00:00' AND '2026-12-11 06:00:00' ORDER BY agendado_para");
foreach ($q as $r) $out[] = "DIA|{$r['agendado_para']}|{$r['canal']}|{$r['tipo']}|#{$r['id']}|{$r['status']}";
echo implode("\n", $out) . "\n";

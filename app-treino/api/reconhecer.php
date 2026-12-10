<?php
declare(strict_types=1);

// POST {imagem: base64 jpeg} -> {aparelho, ids[]}. Visão: NVIDIA (nemotron VL). Exige login.
require_once __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['erro' => 'Use POST.']);
$u = usuario_autenticado();
limitar('foto:' . $u['id'], 40);
if (!defined('NVIDIA_API_KEY') || NVIDIA_API_KEY === '') responder(503, ['erro' => 'Reconhecimento indisponível no momento.']);

$d = corpo_json(3_000_000);
$img = (string)($d['imagem'] ?? '');
if ($img === '' || !preg_match('/^[A-Za-z0-9+\/=]+$/', $img)) responder(422, ['erro' => 'Imagem inválida.']);
$bin = base64_decode($img, true);
if ($bin === false || strlen($bin) < 2000 || substr($bin, 0, 3) !== "\xFF\xD8\xFF") responder(422, ['erro' => 'Envie uma foto JPEG.']);

$cand = json_decode((string)file_get_contents(__DIR__ . '/aparelhos.json'), true) ?: [];
$lista = implode("\n", array_map(fn($c) => $c['id'] . ': ' . $c['n'], $cand));
$prompt = "Foto tirada numa academia. Identifique o APARELHO (máquina ou estação de cabo) e diga quais exercícios da lista abaixo se fazem nele. "
    . "Se a foto não mostrar um aparelho de academia, responda ids vazio. "
    . "Responda SOMENTE JSON {\"aparelho\":\"nome em pt-BR\",\"ids\":[até 3 ids da lista, do mais provável ao menos]}.\nLista:\n" . $lista;

$body = [
    'model' => 'nvidia/nemotron-3.5-super-vl-120b-a12b',
    'temperature' => 0.1,
    'max_tokens' => 1500,
    'reasoning_effort' => 'none',
    'messages' => [[
        'role' => 'user',
        'content' => [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . $img]],
        ],
    ]],
];
$ch = curl_init('https://integrate.api.nvidia.com/v1/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . NVIDIA_API_KEY, 'Content-Type: application/json'],
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 45,
]);
$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($resp === false || $code !== 200) {
    error_log('treino reconhecer: HTTP ' . $code);
    responder(502, ['erro' => 'Não consegui analisar a foto agora. Tente de novo.']);
}
$txt = (string)(json_decode($resp, true)['choices'][0]['message']['content'] ?? '');
$ini = strpos($txt, '{');
$fim = strrpos($txt, '}');
$out = ($ini !== false && $fim !== false) ? json_decode(substr($txt, $ini, $fim - $ini + 1), true) : null;
$validos = array_column($cand, 'id');
$ids = array_values(array_filter(array_map('strval', (array)($out['ids'] ?? [])), fn($i) => in_array($i, $validos, true)));
responder(200, ['aparelho' => (string)($out['aparelho'] ?? ''), 'ids' => array_slice($ids, 0, 3)]);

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

$tipos = json_decode((string)file_get_contents(__DIR__ . '/tipos.json'), true) ?: [];
$lista = implode("\n", array_map(fn($t) => $t['codigo'] . ': ' . $t['nome'] . ' (' . $t['desc'] . ')', $tipos));
// O modelo escolhe um TIPO de aparelho (lista curta); os exercícios vêm do mapa tipos.json.
// Testado: com a lista longa de exercícios ele confundia fotos giradas (leg press virava hack/smith).
$prompt = "Foto de academia (pode estar girada, tremida ou ser foto de uma tela). Olhe a POSIÇÃO DO CORPO e a MECÂNICA do aparelho:\n"
    . "- onde a pessoa apoia (sentada, reclinada, deitada de bruços, deitada de costas, em pé)\n"
    . "- o que ela move (plataforma com os pés, rolo nas pernas, barra, pegadores, cabo)\n"
    . "- como a carga se move (trilho diagonal com anilhas, pilha de placas com cabo, barra em trilho vertical)\n"
    . "Depois escolha UM tipo desta lista:\n" . $lista
    . "\nResponda SOMENTE JSON {\"descricao\":\"frase curta\",\"tipo\":\"codigo\"}. Se não for aparelho de academia, tipo \"nenhum\".";
$body = [
    'model' => 'nvidia/nemotron-3.5-super-vl-120b-a12b',
    'temperature' => 0.1,
    'max_tokens' => 800,
    'reasoning_effort' => 'none',
    'messages' => [[
        'role' => 'user',
        'content' => [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . $img]],
        ],
    ]],
];
// lista de tipos vai junto para o app oferecer "Não é esse? Escolher aparelho"
$menu = array_map(fn($t) => ['codigo' => $t['codigo'], 'nome' => $t['nome'], 'ids' => $t['ids']], $tipos);
// chama o modelo; em falha passageira (429/5xx) tenta mais uma vez
$resp = false; $code = 0;
for ($tent = 0; $tent < 2; $tent++) {
    $ch = curl_init('https://integrate.api.nvidia.com/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . NVIDIA_API_KEY, 'Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 40,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp !== false && $code === 200) break;
    if ($code !== 0 && $code !== 429 && $code < 500) break;
    if ($tent === 0) usleep(1500000);
}
if ($resp === false || $code !== 200) {
    error_log('treino reconhecer: HTTP ' . $code . ' ' . substr((string)$resp, 0, 200));
    // sem reconhecimento automático: o app mostra a lista para escolher o aparelho
    responder(200, [
        'tipo' => '', 'aparelho' => '', 'ids' => [], 'tipos' => $menu,
        'aviso' => 'O reconhecimento automático está fora do ar agora. Escolha o aparelho na lista.',
    ]);
}
$txt = (string)(json_decode($resp, true)['choices'][0]['message']['content'] ?? '');
$ini = strpos($txt, '{');
$fim = strrpos($txt, '}');
$out = ($ini !== false && $fim !== false) ? json_decode(substr($txt, $ini, $fim - $ini + 1), true) : null;
$cod = (string)($out['tipo'] ?? '');
$achado = null;
foreach ($tipos as $t) if ($t['codigo'] === $cod) $achado = $t;
responder(200, [
    'tipo' => $achado['codigo'] ?? '',
    'aparelho' => $achado['nome'] ?? '',
    'ids' => $achado ? array_slice($achado['ids'], 0, 6) : [],
    'tipos' => $menu,
]);

<?php
declare(strict_types=1);

// POST {imagem: base64 jpeg} -> {aparelho, ids[]}. Visão: Gemini (principal) e NVIDIA nemotron VL (reserva). Exige login.
require_once __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['erro' => 'Use POST.']);
$u = usuario_autenticado();
limitar('foto:' . $u['id'], 40);
$temGemini = defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '';
$temNvidia = defined('NVIDIA_API_KEY') && NVIDIA_API_KEY !== '';
if (!$temGemini && !$temNvidia) responder(503, ['erro' => 'Reconhecimento indisponível no momento.']);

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
// lista de tipos vai junto para o app oferecer "Não é esse? Escolher aparelho"
$menu = array_map(fn($t) => ['codigo' => $t['codigo'], 'nome' => $t['nome'], 'ids' => $t['ids']], $tipos);

// POST JSON; em falha passageira (429/5xx/rede) tenta mais uma vez. Devolve o corpo (HTTP 200) ou null.
function postar_json(string $url, array $headers, array $body, string $rotulo): ?string
{
    for ($tent = 0; $tent < 2; $tent++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/json']),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $GLOBALS['diag'][$rotulo] = $code;
        if ($resp !== false && $code === 200) return (string)$resp;
        error_log('treino reconhecer ' . $rotulo . ': HTTP ' . $code . ' ' . substr((string)$resp, 0, 200));
        if ($code !== 0 && $code !== 429 && $code < 500) return null;
        if ($tent === 0) usleep(1000000);
    }
    return null;
}

function texto_gemini(string $prompt, string $img): ?string
{
    $resp = postar_json(
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent',
        ['x-goog-api-key: ' . GEMINI_API_KEY],
        [
            'contents' => [['parts' => [
                ['text' => $prompt],
                ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $img]],
            ]]],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 400,
                'responseMimeType' => 'application/json',
            ],
        ],
        'gemini'
    );
    if ($resp === null) return null;
    $partes = json_decode($resp, true)['candidates'][0]['content']['parts'] ?? [];
    $txt = implode('', array_map(fn($p) => (string)($p['text'] ?? ''), $partes));
    return $txt !== '' ? $txt : null;
}

function texto_nvidia(string $prompt, string $img): ?string
{
    $resp = postar_json(
        'https://integrate.api.nvidia.com/v1/chat/completions',
        ['Authorization: Bearer ' . NVIDIA_API_KEY],
        [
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
        ],
        'nvidia'
    );
    if ($resp === null) return null;
    $txt = (string)(json_decode($resp, true)['choices'][0]['message']['content'] ?? '');
    return $txt !== '' ? $txt : null;
}

$diag = ['gemini' => $temGemini ? 'nao chamado' : 'sem chave', 'nvidia' => $temNvidia ? 'nao chamado' : 'sem chave'];
$txt = null;
if ($temGemini) $txt = texto_gemini($prompt, $img);
if ($txt === null && $temNvidia) $txt = texto_nvidia($prompt, $img);
if ($txt === null) {
    // sem reconhecimento automático: o app mostra a lista para escolher o aparelho
    responder(200, [
        'tipo' => '', 'aparelho' => '', 'ids' => [], 'tipos' => $menu,
        'aviso' => 'O reconhecimento automático está fora do ar agora. Escolha o aparelho na lista.',
        'diag' => $diag,
    ]);
}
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

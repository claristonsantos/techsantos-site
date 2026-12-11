<?php
declare(strict_types=1);

// POST {imagem: base64 jpeg} -> {aparelho, ids[], foto}. Visão: Gemini (principal) e NVIDIA nemotron VL (reserva). Exige login.
// POST {acao: "confirmar", foto: sha256, tipo: codigo} -> grava a escolha do usuário no cache da foto.
// Cache: a mesma foto (hash exato ou quase igual pelo dHash) não chama a IA de novo nem gasta foto grátis.
require_once __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['erro' => 'Use POST.']);
$u = usuario_autenticado();
$uid = (int)$u['id'];
$d = corpo_json(3_000_000);
$tipos = json_decode((string)file_get_contents(__DIR__ . '/tipos.json'), true) ?: [];
$porCodigo = [];
foreach ($tipos as $t) $porCodigo[$t['codigo']] = $t;
// lista de tipos vai junto para o app oferecer "Não é esse? Escolher aparelho"
$menu = array_map(fn($t) => ['codigo' => $t['codigo'], 'nome' => $t['nome'], 'ids' => $t['ids']], $tipos);
$pdo = db();

if (($d['acao'] ?? '') === 'confirmar') {
    limitar('fotoconf:' . $uid, 200);
    $sha = (string)($d['foto'] ?? '');
    $cod = (string)($d['tipo'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $sha) || !isset($porCodigo[$cod])) responder(422, ['erro' => 'Dados inválidos.']);
    $pdo->prepare('UPDATE treino_foto_cache SET tipo = ?, confirmado = 1, atualizado_em = NOW() WHERE sha = ?')->execute([$cod, $sha]);
    responder(200, ['ok' => true]);
}

$img = (string)($d['imagem'] ?? '');
if ($img === '' || !preg_match('/^[A-Za-z0-9+\/=]+$/', $img)) responder(422, ['erro' => 'Imagem inválida.']);
$bin = base64_decode($img, true);
if ($bin === false || strlen($bin) < 2000 || substr($bin, 0, 3) !== "\xFF\xD8\xFF") responder(422, ['erro' => 'Envie uma foto JPEG.']);
limitar('foto:' . $uid, 40);

/** dHash 64 bits (hex): igual para a mesma foto mesmo recomprimida ou redimensionada. */
function dhash_hex(string $bin): string
{
    if (!function_exists('imagecreatefromstring')) return '';
    $im = @imagecreatefromstring($bin);
    if (!$im) return '';
    $p = imagecreatetruecolor(9, 8);
    imagecopyresampled($p, $im, 0, 0, 0, 0, 9, 8, imagesx($im), imagesy($im));
    imagedestroy($im);
    $bits = '';
    for ($y = 0; $y < 8; $y++) {
        $prev = null;
        for ($x = 0; $x < 9; $x++) {
            $c = imagecolorat($p, $x, $y);
            $g = (($c >> 16) & 255) * 299 + (($c >> 8) & 255) * 587 + ($c & 255) * 114;
            if ($prev !== null) $bits .= $g > $prev ? '1' : '0';
            $prev = $g;
        }
    }
    imagedestroy($p);
    $hex = '';
    foreach (str_split($bits, 4) as $n) $hex .= dechex(bindec($n));
    return $hex;
}

function distancia_hex(string $a, string $b): int
{
    $d = 0;
    foreach ([0, 8] as $i) {
        $d += substr_count(decbin(hexdec(substr($a, $i, 8)) ^ hexdec(substr($b, $i, 8))), '1');
    }
    return $d;
}

function resposta_tipo(?array $achado, array $extra): never
{
    global $menu;
    responder(200, array_merge([
        'tipo' => $achado['codigo'] ?? '',
        'aparelho' => $achado['nome'] ?? '',
        'ids' => $achado ? array_slice($achado['ids'], 0, 6) : [],
        'tipos' => $menu,
    ], $extra));
}

$sha = hash('sha256', $bin);
$dh = dhash_hex($bin);
$plano = plano_usuario($uid);

// 1) cache: foto idêntica ou quase igual (distância de Hamming <= 5 em 64 bits)
$hit = null;
$st = $pdo->prepare('SELECT sha, tipo FROM treino_foto_cache WHERE sha = ?');
$st->execute([$sha]);
$hit = $st->fetch() ?: null;
if (!$hit && $dh !== '') {
    $melhor = 6;
    $rows = $pdo->query("SELECT sha, dhash, tipo FROM treino_foto_cache WHERE dhash <> '' ORDER BY confirmado DESC, atualizado_em DESC LIMIT 3000")->fetchAll();
    foreach ($rows as $r) {
        $dist = distancia_hex($dh, (string)$r['dhash']);
        if ($dist < $melhor) { $melhor = $dist; $hit = $r; }
    }
}
if ($hit && isset($porCodigo[$hit['tipo']])) {
    $pdo->prepare('UPDATE treino_foto_cache SET usos = usos + 1, atualizado_em = NOW() WHERE sha = ?')->execute([$hit['sha']]);
    resposta_tipo($porCodigo[$hit['tipo']], ['foto' => $hit['sha'], 'cache' => true, 'plano' => $plano]);
}

// 2) plano grátis: só TREINO_FOTOS_GRATIS fotos pela IA; depois, lista manual + convite para assinar
if (!$plano['assinante'] && $plano['fotos_restantes'] <= 0) {
    responder(402, [
        'erro' => 'Você já usou as ' . TREINO_FOTOS_GRATIS . ' fotos grátis. Assine para reconhecer aparelhos sem limite, ou escolha o aparelho na lista.',
        'assinatura' => true, 'tipo' => '', 'aparelho' => '', 'ids' => [], 'tipos' => $menu, 'plano' => $plano,
    ]);
}

$temGemini = defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '';
$temNvidia = defined('NVIDIA_API_KEY') && NVIDIA_API_KEY !== '';
if (!$temGemini && !$temNvidia) responder(503, ['erro' => 'Reconhecimento indisponível no momento.']);
$lista = implode("\n", array_map(fn($t) => $t['codigo'] . ': ' . $t['nome'] . ' (' . $t['desc'] . ')', $tipos));
// O modelo escolhe um TIPO de aparelho (lista curta); os exercícios vêm do mapa tipos.json.
// Testado: com a lista longa de exercícios ele confundia fotos giradas (leg press virava hack/smith).
$prompt = "Foto de academia (pode estar girada, tremida ou ser foto de uma tela). Olhe a POSIÇÃO DO CORPO e a MECÂNICA do aparelho:\n"
    . "- onde a pessoa apoia (sentada, reclinada, deitada de bruços, deitada de costas, em pé)\n"
    . "- o que ela move (plataforma com os pés, rolo nas pernas, barra, pegadores, cabo)\n"
    . "- como a carga se move (trilho diagonal com anilhas, pilha de placas com cabo, barra em trilho vertical)\n"
    . "Depois escolha UM tipo desta lista:\n" . $lista
    . "\nResponda SOMENTE JSON {\"descricao\":\"frase curta\",\"tipo\":\"codigo\"}. Se não for aparelho de academia, tipo \"nenhum\".";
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
    // sem reconhecimento automático: o app mostra a lista para escolher o aparelho (não gasta foto grátis)
    responder(200, [
        'tipo' => '', 'aparelho' => '', 'ids' => [], 'tipos' => $menu, 'plano' => $plano,
        'aviso' => 'O reconhecimento automático está fora do ar agora. Escolha o aparelho na lista.',
        'diag' => $diag,
    ]);
}
$ini = strpos($txt, '{');
$fim = strrpos($txt, '}');
$out = ($ini !== false && $fim !== false) ? json_decode(substr($txt, $ini, $fim - $ini + 1), true) : null;
$achado = $porCodigo[(string)($out['tipo'] ?? '')] ?? null;
if ($achado) {
    // conta a foto grátis e guarda o resultado para a próxima vez
    $pdo->prepare('INSERT INTO treino_fotos_uso (usuario_id, n) VALUES (?, 1) ON DUPLICATE KEY UPDATE n = n + 1')->execute([$uid]);
    $pdo->prepare('INSERT INTO treino_foto_cache (sha, dhash, tipo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE usos = usos + 1, atualizado_em = NOW()')
        ->execute([$sha, $dh, $achado['codigo']]);
    $plano = plano_usuario($uid);
}
resposta_tipo($achado, ['foto' => $sha, 'plano' => $plano]);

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
    $st = $pdo->prepare('SELECT tipo, usuario_id, contou, devolvida FROM treino_foto_cache WHERE sha = ?');
    $st->execute([$sha]);
    $row = $st->fetch();
    // só quem enviou a foto pode corrigir o cache dela (evita que um usuário estrague o resultado de todos)
    if ($row && (int)$row['usuario_id'] === $uid) {
        $pdo->prepare('UPDATE treino_foto_cache SET tipo = ?, confirmado = 1, atualizado_em = NOW() WHERE sha = ?')->execute([$cod, $sha]);
        // "Não é esse?": a IA errou, então a foto grátis gasta nela volta
        if ($row['tipo'] !== $cod && (int)$row['contou'] === 1 && (int)$row['devolvida'] === 0) {
            $pdo->prepare('UPDATE treino_foto_cache SET devolvida = 1 WHERE sha = ?')->execute([$sha]);
            $pdo->prepare('UPDATE treino_fotos_uso SET n = GREATEST(n - 1, 0) WHERE usuario_id = ?')->execute([$uid]);
        }
    }
    responder(200, ['ok' => true, 'plano' => plano_usuario($uid)]);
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

// 1) cache: foto idêntica ou quase igual (distância de Hamming <= 3 em 64 bits; 5 juntava fotos escuras de aparelhos diferentes)
$hit = null;
$st = $pdo->prepare('SELECT sha, tipo FROM treino_foto_cache WHERE sha = ?');
$st->execute([$sha]);
$hit = $st->fetch() ?: null;
if (!$hit && $dh !== '') {
    $melhor = 4;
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

$temGemini = defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '';
$temNvidia = defined('NVIDIA_API_KEY') && NVIDIA_API_KEY !== '';
if (!$temGemini && !$temNvidia) responder(503, ['erro' => 'Reconhecimento indisponível no momento.']);

// 2) plano grátis: só TREINO_FOTOS_GRATIS fotos pela IA; depois, lista manual + convite para assinar.
// A foto é RESERVADA antes de chamar a IA (UPDATE atômico), para fotos enviadas ao mesmo tempo não passarem do limite;
// se a IA não reconhecer, a reserva é devolvida no fim.
$reservou = false;
if (!$plano['assinante']) {
    $pdo->prepare('INSERT IGNORE INTO treino_fotos_uso (usuario_id, n) VALUES (?, 0)')->execute([$uid]);
    $st = $pdo->prepare('UPDATE treino_fotos_uso SET n = n + 1 WHERE usuario_id = ? AND n < ?');
    $st->execute([$uid, TREINO_FOTOS_GRATIS]);
    if ($st->rowCount() === 0) {
        responder(402, [
            'erro' => 'Você já usou as ' . TREINO_FOTOS_GRATIS . ' fotos grátis. Assine para reconhecer aparelhos sem limite, ou escolha o aparelho na lista.',
            'assinatura' => true, 'tipo' => '', 'aparelho' => '', 'ids' => [], 'tipos' => $menu, 'plano' => $plano,
        ]);
    }
    $reservou = true;
}
function devolver_reserva(): void
{
    global $reservou, $pdo, $uid;
    if (!$reservou) return;
    $pdo->prepare('UPDATE treino_fotos_uso SET n = GREATEST(n - 1, 0) WHERE usuario_id = ?')->execute([$uid]);
    $reservou = false;
}
$lista = implode("\n", array_map(fn($t) => $t['codigo'] . ': ' . $t['nome'] . ' (' . $t['desc'] . ')', $tipos));
// O modelo escolhe um TIPO de aparelho (lista curta); os exercícios vêm do mapa tipos.json.
// Testado: com a lista longa de exercícios ele confundia fotos giradas (leg press virava hack/smith).
$prompt = "Foto de academia (pode estar girada, tremida ou ser foto de uma tela). Olhe a POSIÇÃO DO CORPO e a MECÂNICA do aparelho:\n"
    . "- onde a pessoa apoia (sentada, reclinada, deitada de bruços, deitada de costas, em pé)\n"
    . "- o que ela move (plataforma com os pés, rolo nas pernas, barra, pegadores, cabo)\n"
    . "- como a carga se move (trilho diagonal com anilhas, pilha de placas com cabo, barra em trilho vertical)\n"
    . "Depois escolha UM tipo desta lista:\n" . $lista
    . "\nResponda SOMENTE JSON {\"descricao\":\"frase curta\",\"tipo\":\"codigo\"}. Se não for aparelho de academia, tipo \"nenhum\".";
// Orçamento total da IA: o app espera ~30 s; o servidor responde em até ~25 s.
$GLOBALS['prazo'] = microtime(true) + 25.0;
function resta(): float { return $GLOBALS['prazo'] - microtime(true); }

// POST JSON; em 429/5xx tenta mais uma vez se ainda houver tempo (timeout não repete). Devolve o corpo (HTTP 200) ou null.
function postar_json(string $url, array $headers, array $body, string $rotulo, float $limite): ?string
{
    for ($tent = 0; $tent < 2; $tent++) {
        $t = min($limite, resta());
        if ($t < 3) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => array_merge($headers, ['Content-Type: application/json']),
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT_MS => (int)($t * 1000),
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp !== false && $code === 200) return (string)$resp;
        error_log('treino reconhecer ' . $rotulo . ': HTTP ' . $code . ' ' . substr((string)$resp, 0, 200));
        if ($code !== 429 && $code < 500) return null; // inclui timeout/rede (0): não repete
        if (resta() < 5) return null;
        usleep(700000);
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
        'gemini',
        15.0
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
        'nvidia',
        25.0
    );
    if ($resp === null) return null;
    $txt = (string)(json_decode($resp, true)['choices'][0]['message']['content'] ?? '');
    return $txt !== '' ? $txt : null;
}

$txt = null;
if ($temGemini) $txt = texto_gemini($prompt, $img);
if ($txt === null && $temNvidia && resta() > 6) $txt = texto_nvidia($prompt, $img);
if ($txt === null) {
    // sem reconhecimento automático: o app mostra a lista para escolher o aparelho (não gasta foto grátis)
    devolver_reserva();
    responder(200, [
        'tipo' => '', 'aparelho' => '', 'ids' => [], 'tipos' => $menu, 'plano' => plano_usuario($uid),
        'aviso' => 'O reconhecimento automático está fora do ar agora. Escolha o aparelho na lista.',
    ]);
}
$ini = strpos($txt, '{');
$fim = strrpos($txt, '}');
$out = ($ini !== false && $fim !== false) ? json_decode(substr($txt, $ini, $fim - $ini + 1), true) : null;
$achado = $porCodigo[(string)($out['tipo'] ?? '')] ?? null;
if ($achado) {
    // assinante: conta só para estatística; grátis: a reserva feita antes vira consumo
    if (!$reservou) {
        $pdo->prepare('INSERT INTO treino_fotos_uso (usuario_id, n) VALUES (?, 1) ON DUPLICATE KEY UPDATE n = n + 1')->execute([$uid]);
    }
    $pdo->prepare('INSERT INTO treino_foto_cache (sha, dhash, tipo, usuario_id, contou) VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE usos = usos + 1, atualizado_em = NOW()')
        ->execute([$sha, $dh, $achado['codigo'], $uid, $reservou ? 1 : 0]);
    $reservou = false;
} else {
    devolver_reserva();
}
resposta_tipo($achado, ['foto' => $sha, 'plano' => plano_usuario($uid)]);

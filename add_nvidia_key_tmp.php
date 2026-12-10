<?php
declare(strict_types=1);

// One-shot: grava NVIDIA_API_KEY no config.php do servidor (a chave vem no corpo do POST, nunca no git).
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');

if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('forbidden');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('use POST');
}
$valor = trim((string)($_POST['valor'] ?? ''));
if (!preg_match('/^nvapi-[A-Za-z0-9_\-]{20,200}$/', $valor)) {
    http_response_code(422);
    exit('valor invalido');
}

$arq = __DIR__ . '/config.php';
$src = (string)file_get_contents($arq);
if (str_contains($src, "'NVIDIA_API_KEY'")) {
    @unlink(__FILE__);
    exit('ja existe; nada alterado');
}
$antes = substr_count($src, 'define(');
$linha = "define('NVIDIA_API_KEY', '" . $valor . "');\n";
$t = rtrim($src);
if (str_ends_with($t, '?>')) {
    $novo = substr($t, 0, -2) . "\n" . $linha . "?>\n";
} else {
    $novo = $t . "\n" . $linha;
}
if (substr_count($novo, 'define(') !== $antes + 1) {
    exit('checagem falhou; nada alterado');
}
$tmp = $arq . '.tmp';
file_put_contents($tmp, $novo, LOCK_EX);
rename($tmp, $arq);
if (function_exists('opcache_invalidate')) opcache_invalidate($arq, true);
@unlink(__FILE__);
echo 'ok: NVIDIA_API_KEY gravada (defines ' . $antes . ' -> ' . ($antes + 1) . ')';

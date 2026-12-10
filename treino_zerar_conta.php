<?php
declare(strict_types=1);

// Uso único: lista contas do app Treino; com &apagar=<email> apaga conta, tokens e backup dessa conta.
require_once __DIR__ . '/db.php';

$key = $_GET['key'] ?? '';
if (!hash_equals(SETUP_KEY, $key)) {
    http_response_code(403);
    exit('Forbidden.');
}

header('Content-Type: text/plain; charset=utf-8');
$pdo = db();

$apagar = strtolower(trim((string)($_GET['apagar'] ?? '')));
if ($apagar !== '') {
    $st = $pdo->prepare('SELECT id FROM treino_usuarios WHERE email = ?');
    $st->execute([$apagar]);
    $id = $st->fetchColumn();
    if (!$id) exit("conta nao encontrada\n");
    $pdo->prepare('DELETE FROM treino_backups WHERE usuario_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM treino_tokens WHERE usuario_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM treino_usuarios WHERE id = ?')->execute([$id]);
    echo "apagada: $apagar\n";
    @unlink(__FILE__);
    exit;
}

$rows = $pdo->query('SELECT u.id, u.email, u.criado_em, LENGTH(b.dados) AS backup
    FROM treino_usuarios u LEFT JOIN treino_backups b ON b.usuario_id = u.id ORDER BY u.id')->fetchAll();
foreach ($rows as $r) {
    echo "#{$r['id']} {$r['email']} criado={$r['criado_em']} backup=" . ($r['backup'] ?? 'nenhum') . "\n";
}
if (!$rows) echo "nenhuma conta\n";

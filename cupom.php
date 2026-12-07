<?php
declare(strict_types=1);

/*
 * Cupons de desconto do checkout do site.
 * TECH10: 10% de desconto nos 4 cursos (Power BI, Excel, Python e Inglês),
 * igual ao cupom TECH10 da Hotmart. Válido até 06/01/2027 23h59 (Brasília).
 * Não vale para o Combo de Natal (já tem 60% OFF e a página diz "sem cupom").
 * A validação é sempre no servidor: o valor com desconto é calculado aqui e
 * gravado no pedido; o que vem do navegador é só o código digitado.
 * O servidor roda em UTC: 06/01 23:59:59 em Brasília = 07/01 02:59:59 UTC.
 */
const CUPOM_TECH10 = 'TECH10';
const CUPOM_TECH10_DESCONTO_PCT = 10;
const CUPOM_TECH10_FIM_UTC = '2027-01-07 02:59:59';
const CUPOM_TECH10_CURSOS = ['power-bi', 'excel', 'python', 'ingles'];

function cupom_validar(string $codigo, string $slug, ?string $momentoUtc = null): ?array
{
    $codigo = strtoupper(trim($codigo));
    if ($codigo !== CUPOM_TECH10) return null;
    if (!in_array($slug, CUPOM_TECH10_CURSOS, true)) return null;
    $agora = $momentoUtc ?? gmdate('Y-m-d H:i:s');
    if ($agora > CUPOM_TECH10_FIM_UTC) return null;
    return ['codigo' => CUPOM_TECH10, 'desconto_pct' => CUPOM_TECH10_DESCONTO_PCT];
}

function cupom_aplicar(int $precoCentavos, int $descontoPct): int
{
    return (int)round($precoCentavos * (100 - $descontoPct) / 100);
}

/** Cria a coluna pedidos.cupom na primeira vez (mesmo padrão de bf_ensure_schema). */
function cupom_ensure_schema(PDO $pdo): void
{
    static $ok = false;
    if ($ok) return;
    $col = $pdo->query("SHOW COLUMNS FROM pedidos LIKE 'cupom'")->fetch();
    if (!$col) {
        $pdo->exec('ALTER TABLE pedidos ADD COLUMN cupom VARCHAR(32) NULL DEFAULT NULL');
    }
    $ok = true;
}

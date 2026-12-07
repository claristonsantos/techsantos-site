<?php
declare(strict_types=1);
require_once __DIR__ . '/../promo_black_friday.php';

/*
 * Faixa do combo de Natal no topo das páginas de venda. Some sozinha depois de
 * BF_FIM_UTC. Usa a classe .combo-banner do style.css (tokens do site).
 * A home (index.html, estática) tem uma cópia desta faixa com o mesmo texto,
 * escondida por JavaScript depois do fim da oferta.
 */
function bf_banner(string $origem): string
{
    if (!bf_ativa()) return '';
    // Sem UTM em link interno: UTM abre sessão nova no GA4 e apaga a origem real do visitante
    // (Instagram, anúncio, busca). O clique no banner é medido pelo evento course_cta_click.
    $href = '/combo-natal.php?origem=' . rawurlencode($origem);
    return '<a href="' . htmlspecialchars($href, ENT_QUOTES) . '" data-course-cta="' . htmlspecialchars('bf-banner-' . $origem, ENT_QUOTES) . '" class="combo-banner">'
        . '<span class="combo-banner-tag">NATAL</span>'
        . '4 cursos (Excel, Power BI, Python e Inglês) por <strong>R$ 119,90</strong> · até ' . BF_FIM_TEXTO
        . ' <span class="combo-banner-link">Ver oferta →</span></a>';
}

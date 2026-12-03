<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/_partials.php';
require_once __DIR__ . '/../inc/placar_reels.php';
require_admin();

$pdo = db();
placar_schema($pdo);
$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = new DateTimeImmutable('today', $tz);
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$num = fn($v) => number_format((float)$v, 0, ',', '.');

$rede = isset(PLACAR_REDES[$_GET['rede'] ?? '']) ? $_GET['rede'] : '';
$temas = $pdo->query('SELECT DISTINCT tema FROM reel_posts ORDER BY tema')->fetchAll(PDO::FETCH_COLUMN);
$tema = in_array($_GET['tema'] ?? '', $temas, true) ? $_GET['tema'] : '';
$periodos = ['' => 'Desde o começo', '7' => 'Publicados nos últimos 7 dias', '30' => 'Últimos 30 dias', '90' => 'Últimos 90 dias'];
$periodo = isset($periodos[$_GET['periodo'] ?? '']) ? (string)($_GET['periodo'] ?? '') : '';
$ordens = ['views' => 'Views', 'ganho' => 'Ganho em 7 dias', 'retencao' => 'Retenção', 'curtidas' => 'Curtidas'];
$ordem = isset($ordens[$_GET['ordem'] ?? '']) ? $_GET['ordem'] : 'views';

$where = [];
$args = [];
if ($rede !== '') { $where[] = 'p.rede = ?'; $args[] = $rede; }
if ($tema !== '') { $where[] = 'p.tema = ?'; $args[] = $tema; }
if ($periodo !== '') { $where[] = 'p.publicado_em >= ?'; $args[] = $hoje->modify("-{$periodo} days")->format('Y-m-d'); }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Ganho em 7 dias: views atuais menos o retrato mais antigo dos últimos 7 dias (post novo conta tudo).
$corte = $hoje->modify('-7 days')->format('Y-m-d');
$stmt = $pdo->prepare("SELECT p.*, CASE WHEN p.publicado_em >= ? THEN p.views ELSE GREATEST(CAST(p.views AS SIGNED) - CAST(COALESCE(
        (SELECT s.views FROM reel_snapshots s WHERE s.rede=p.rede AND s.post_id=p.post_id AND s.dia >= ? ORDER BY s.dia LIMIT 1), p.views) AS SIGNED), 0) END AS ganho
    FROM reel_posts p {$sqlWhere}");
$stmt->execute(array_merge([$corte, $corte], $args));
$posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

$mediana = function (array $v): float {
    if (!$v) return 0;
    sort($v);
    $n = count($v);
    return $n % 2 ? (float)$v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
};
$resumo = [];
$porTema = [];
foreach ($posts as $p) {
    $resumo[$p['rede']]['v'][] = (int)$p['views'];
    $resumo[$p['rede']]['ganho'] = ($resumo[$p['rede']]['ganho'] ?? 0) + (int)$p['ganho'];
    $porTema[$p['tema']][$p['rede']][] = (int)$p['views'];
}
$atualizado = [];
foreach ($pdo->query('SELECT rede, MAX(atualizado_em) u FROM reel_posts GROUP BY rede') as $r) {
    $atualizado[$r['rede']] = (new DateTimeImmutable($r['u'], new DateTimeZone('UTC')))->setTimezone($tz);
}
$atrasadas = [];
foreach (PLACAR_REDES as $k => $nome) {
    if (!isset($atualizado[$k]) || $atualizado[$k] < new DateTimeImmutable('-36 hours')) $atrasadas[] = $nome;
}

$campo = ['views' => 'views', 'ganho' => 'ganho', 'retencao' => 'retencao_s', 'curtidas' => 'curtidas'][$ordem];
usort($posts, fn($a, $b) => (float)$b[$campo] <=> (float)$a[$campo]);

if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="placar-reels-' . $hoje->format('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Rede', 'Views', 'Ganho 7d', 'Data', 'Tema', 'Curtidas', 'Comentários', 'Alcance', 'Retenção (s)', 'Texto', 'Link'], ';', '"', '');
    foreach ($posts as $p) {
        $texto = preg_match('/^[=+\-@]/', $p['texto']) ? "'" . $p['texto'] : $p['texto'];
        fputcsv($f, [PLACAR_REDES[$p['rede']], $p['views'], $p['ganho'], $p['publicado_em'], $p['tema'], $p['curtidas'], $p['comentarios'], $p['alcance'], $p['retencao_s'], $texto, $p['link']], ';', '"', '');
    }
    exit;
}

$porPagina = 50;
$total = count($posts);
$paginas = max(1, (int)ceil($total / $porPagina));
$pagina = min($paginas, max(1, (int)($_GET['pagina'] ?? 1)));
$lista = array_slice($posts, ($pagina - 1) * $porPagina, $porPagina);

admin_head('Placar de Reels');
admin_topbar('placar_reels');
?>
<style>
.placar-filtros { display:flex; flex-wrap:wrap; gap:.75rem; margin:0 0 1rem; align-items:flex-end; }
.placar-filtros label { display:flex; flex-direction:column; gap:.25rem; font-size:.75rem; font-weight:600; color:var(--ink-soft); }
.placar-filtros select { min-height:40px; padding:.35rem .6rem; border:1px solid var(--line); border-radius:6px; background:var(--surface); color:var(--ink); }
.placar-nota { color:var(--ink-faint); font-size:.78rem; margin:0 0 1rem; }
.placar-aviso { padding:.85rem 1rem; background:#fff8e8; border:1px solid #ead6a4; border-radius:5px; color:#725818; font-size:.82rem; margin-bottom:1rem; }
.placar-scroll { overflow-x:auto; }
.placar-scroll table { width:100%; border-collapse:collapse; font-size:.82rem; }
.placar-scroll th, .placar-scroll td { padding:.55rem .7rem; border-bottom:1px solid var(--line); text-align:right; white-space:nowrap; }
.placar-scroll th.t, .placar-scroll td.t { text-align:left; }
.placar-scroll td.texto { white-space:normal; min-width:260px; }
.placar-scroll a { color:var(--green-strong); }
.placar-bloco { margin-bottom:1rem; padding:0; }
</style>
<main class="admin-main" id="adminContent">
  <div class="admin-head">
    <div>
      <h1>Placar de Reels e Shorts</h1>
      <p class="placar-nota">Atualização diária. <?php foreach (PLACAR_REDES as $k => $nome): ?><?= $h($nome) ?>: <?= isset($atualizado[$k]) ? $atualizado[$k]->format('d/m H:i') : 'sem dados' ?> · <?php endforeach; ?></p>
    </div>
  </div>

  <?php if ($atrasadas): ?>
    <div class="placar-aviso">Sem atualização há mais de 36 horas: <?= $h(implode(', ', $atrasadas)) ?>. YouTube e TikTok dependem do seu computador ligado.</div>
  <?php endif; ?>

  <form class="placar-filtros" method="get">
    <label>Rede<select name="rede" onchange="this.form.submit()"><option value="">Todas</option><?php foreach (PLACAR_REDES as $k => $nome): ?><option value="<?= $k ?>" <?= $rede === $k ? 'selected' : '' ?>><?= $h($nome) ?></option><?php endforeach; ?></select></label>
    <label>Tema<select name="tema" onchange="this.form.submit()"><option value="">Todos</option><?php foreach ($temas as $t): ?><option <?= $tema === $t ? 'selected' : '' ?>><?= $h($t) ?></option><?php endforeach; ?></select></label>
    <label>Publicação<select name="periodo" onchange="this.form.submit()"><?php foreach ($periodos as $k => $nome): ?><option value="<?= $k ?>" <?= $periodo === (string)$k ? 'selected' : '' ?>><?= $h($nome) ?></option><?php endforeach; ?></select></label>
    <label>Ordenar por<select name="ordem" onchange="this.form.submit()"><?php foreach ($ordens as $k => $nome): ?><option value="<?= $k ?>" <?= $ordem === $k ? 'selected' : '' ?>><?= $h($nome) ?></option><?php endforeach; ?></select></label>
    <a href="<?= $h(admin_page_url(['csv' => 1, 'pagina' => null])) ?>">Baixar planilha (CSV)</a>
  </form>

  <div class="admin-kpi-grid">
    <?php foreach (PLACAR_REDES as $k => $nome): if (!isset($resumo[$k])) continue; $v = $resumo[$k]['v']; ?>
      <div class="admin-kpi-card">
        <span class="admin-kpi-label"><?= $h($nome) ?> · <?= count($v) ?> vídeos</span>
        <strong><?= $num(array_sum($v)) ?></strong>
        <small>views · típico <?= $num($mediana($v)) ?> por vídeo · +<?= $num($resumo[$k]['ganho']) ?> em 7 dias</small>
      </div>
    <?php endforeach; ?>
  </div>

  <section class="admin-panel placar-bloco">
    <div class="admin-panel-head"><h2>Views típicas (mediana) por tema</h2></div>
    <div class="placar-scroll"><table>
      <tr><th class="t">Tema</th><?php foreach (PLACAR_REDES as $nome): ?><th><?= $h($nome) ?></th><?php endforeach; ?></tr>
      <?php ksort($porTema); foreach ($porTema as $t => $redes): ?>
        <tr><td class="t"><?= $h($t) ?></td><?php foreach (PLACAR_REDES as $k => $nome): ?><td><?= isset($redes[$k]) ? $num($mediana($redes[$k])) . ' <small>(' . count($redes[$k]) . ')</small>' : '-' ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </table></div>
  </section>

  <section class="admin-panel placar-bloco">
    <div class="admin-panel-head"><h2>Ranking · <?= $total ?> vídeos</h2></div>
    <div class="placar-scroll"><table>
      <tr><th>#</th><th class="t">Vídeo</th><th class="t">Rede</th><th class="t">Tema</th><th class="t">Data</th><th>Views</th><th>+7 dias</th><th>Retenção</th><th>Curtidas</th><th>Coment.</th></tr>
      <?php foreach ($lista as $i => $p): $titulo = $p['texto'] !== '' ? mb_strimwidth($p['texto'], 0, 90, '…') : '(sem legenda)'; ?>
        <tr>
          <td><?= ($pagina - 1) * $porPagina + $i + 1 ?></td>
          <td class="t texto"><?php if ($p['link'] !== ''): ?><a href="<?= $h($p['link']) ?>" target="_blank" rel="noopener noreferrer"><?= $h($titulo) ?></a><?php else: ?><?= $h($titulo) ?><?php endif; ?></td>
          <td class="t"><?= $h(PLACAR_REDES[$p['rede']] ?? $p['rede']) ?></td>
          <td class="t"><?= $h($p['tema']) ?></td>
          <td class="t"><?= $p['publicado_em'] ? (new DateTimeImmutable($p['publicado_em']))->format('d/m/y') : '-' ?></td>
          <td><strong><?= $num($p['views']) ?></strong></td>
          <td><?= $p['ganho'] > 0 ? '+' . $num($p['ganho']) : '-' ?></td>
          <td><?= $p['retencao_s'] !== null ? number_format((float)$p['retencao_s'], 1, ',', '.') . ' s' : '-' ?></td>
          <td><?= $p['curtidas'] !== null ? $num($p['curtidas']) : '-' ?></td>
          <td><?= $p['comentarios'] !== null ? $num($p['comentarios']) : '-' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$lista): ?><tr><td class="t" colspan="10">Nenhum vídeo para este filtro.</td></tr><?php endif; ?>
    </table></div>
  </section>
  <?php admin_pagination($pagina, $paginas, $total); ?>
</main>
<?php admin_foot(); ?>

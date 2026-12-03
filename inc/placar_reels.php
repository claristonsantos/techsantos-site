<?php
declare(strict_types=1);

// Placar de Reels/Shorts: tabelas, classificação por tema, gravação e coleta Meta (IG/FB).
require_once __DIR__ . '/../meta_social.php';

const PLACAR_REDES = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'];

function placar_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS reel_posts (
        rede VARCHAR(12) NOT NULL, post_id VARCHAR(40) NOT NULL, publicado_em DATE NULL, texto VARCHAR(300) NOT NULL DEFAULT '',
        tema VARCHAR(20) NOT NULL DEFAULT 'Outros', link VARCHAR(300) NOT NULL DEFAULT '', views INT UNSIGNED NOT NULL DEFAULT 0,
        curtidas INT UNSIGNED NULL, comentarios INT UNSIGNED NULL, compartilhamentos INT UNSIGNED NULL, salvos INT UNSIGNED NULL,
        alcance INT UNSIGNED NULL, retencao_s DECIMAL(6,1) NULL, atualizado_em DATETIME NOT NULL,
        PRIMARY KEY (rede, post_id), KEY idx_views (views)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS reel_snapshots (
        rede VARCHAR(12) NOT NULL, post_id VARCHAR(40) NOT NULL, dia DATE NOT NULL, views INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (rede, post_id, dia), KEY idx_dia (dia)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function placar_tema(string $texto): string
{
    $t = mb_strtolower($texto);
    $regras = [
        'Inglês' => '/ingl[eê]s|english|\bverbo/u',
        'Python' => '/python|pandas/u',
        'Fabric' => '/fabric|onelake|lakehouse|dataflow|direct lake/u',
        'Excel' => '/excel|procv|procx|planilha|somase|cont\.se/u',
        'Power BI' => '/power ?bi|\bdax\b|power ?query|dashboard|copilot/u',
        'IA' => '/\bia\b|claude|chatgpt|inteligência artificial/u',
    ];
    foreach ($regras as $tema => $rx) if (preg_match($rx, $t)) return $tema;
    return 'Outros';
}

/** Grava (ou atualiza) um post e o retrato do dia. Campos numéricos ausentes ficam nulos. */
function placar_salvar(PDO $pdo, string $rede, array $p): bool
{
    $id = substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($p['id'] ?? '')), 0, 40);
    if ($id === '' || !isset(PLACAR_REDES[$rede])) return false;
    $n = fn($v) => is_numeric($v) ? max(0, (int)$v) : null;
    $texto = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($p['texto'] ?? ''))), 0, 300);
    $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($p['data'] ?? '')) ? $p['data'] : null;
    $link = (string)($p['link'] ?? '');
    if (!str_starts_with($link, 'https://')) $link = '';
    $views = $n($p['views'] ?? 0) ?? 0;
    static $post = null, $snap = null;
    $post ??= $pdo->prepare("INSERT INTO reel_posts (rede,post_id,publicado_em,texto,tema,link,views,curtidas,comentarios,compartilhamentos,salvos,alcance,retencao_s,atualizado_em)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE publicado_em=COALESCE(VALUES(publicado_em),publicado_em), texto=VALUES(texto), tema=VALUES(tema), link=VALUES(link),
        views=VALUES(views), curtidas=VALUES(curtidas), comentarios=VALUES(comentarios), compartilhamentos=VALUES(compartilhamentos),
        salvos=VALUES(salvos), alcance=VALUES(alcance), retencao_s=VALUES(retencao_s), atualizado_em=UTC_TIMESTAMP()");
    $post->execute([$rede, $id, $data, $texto, placar_tema($texto), mb_substr($link, 0, 300), $views, $n($p['curtidas'] ?? null), $n($p['comentarios'] ?? null),
        $n($p['compartilhamentos'] ?? null), $n($p['salvos'] ?? null), $n($p['alcance'] ?? null), is_numeric($p['retencao_s'] ?? null) ? round((float)$p['retencao_s'], 1) : null]);
    $snap ??= $pdo->prepare("INSERT INTO reel_snapshots (rede,post_id,dia,views) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE views=VALUES(views)");
    $snap->execute([$rede, $id, (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d'), $views]);
    return true;
}

function placar_http_multi(array $urls): array
{
    $mh = curl_multi_init();
    $handles = [];
    foreach ($urls as $k => $u) {
        $c = curl_init($u);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25]);
        curl_multi_add_handle($mh, $c);
        $handles[$k] = $c;
    }
    do { curl_multi_exec($mh, $rodando); curl_multi_select($mh, 1.0); } while ($rodando > 0);
    $out = [];
    foreach ($handles as $k => $c) {
        $out[$k] = json_decode((string)curl_multi_getcontent($c), true) ?: [];
        curl_multi_remove_handle($mh, $c);
    }
    return $out;
}

/** Coleta todos os Reels do Instagram ou do Facebook. Retorna [quantidade gravada, erro ou null]. */
function placar_coletar_meta(PDO $pdo, string $rede): array
{
    $ig = $rede === 'instagram';
    $token = $ig ? META_IG_TOKEN : META_PAGE_TOKEN;
    $base = fn(string $path) => $ig ? meta_ig_graph_url($path) : meta_graph_url($path);
    $after = '';
    $total = 0;
    for ($pagina = 0; $pagina < 40; $pagina++) {
        $q = $ig
            ? ['fields' => 'id,media_product_type,timestamp,like_count,comments_count,caption,permalink', 'limit' => 25]
            : ['fields' => 'id,created_time,description,permalink_url', 'limit' => 25];
        if ($after !== '') $q['after'] = $after;
        $q['access_token'] = $token;
        $url = $base($ig ? META_IG_USER_ID . '/media' : META_PAGE_ID . '/video_reels') . '?' . http_build_query($q);
        $page = placar_http_multi([$url])[0];
        if (isset($page['error'])) return [$total, (string)$page['error']['message']];
        $reqs = [];
        foreach ($page['data'] ?? [] as $i => $x) {
            if ($ig && ($x['media_product_type'] ?? '') !== 'REELS') continue;
            $metric = $ig ? 'reach,views,saved,shares,ig_reels_avg_watch_time' : 'blue_reels_play_count,post_impressions_unique,post_video_avg_time_watched';
            $reqs[$i] = $base($x['id'] . ($ig ? '/insights' : '/video_insights')) . '?' . http_build_query(['metric' => $metric, 'access_token' => $token]);
        }
        foreach ($reqs ? placar_http_multi($reqs) : [] as $i => $r) {
            if (!isset($r['data'])) continue;
            $x = $page['data'][$i];
            $m = [];
            foreach ($r['data'] as $d) $m[$d['name']] = $d['values'][0]['value'] ?? null;
            $watch = $m[$ig ? 'ig_reels_avg_watch_time' : 'post_video_avg_time_watched'] ?? null;
            $link = (string)($x[$ig ? 'permalink' : 'permalink_url'] ?? '');
            if (str_starts_with($link, '/')) $link = 'https://www.facebook.com' . $link;
            $total += (int)placar_salvar($pdo, $rede, [
                'id' => $x['id'], 'data' => substr((string)($x[$ig ? 'timestamp' : 'created_time'] ?? ''), 0, 10),
                'texto' => $x[$ig ? 'caption' : 'description'] ?? '', 'link' => $link,
                'views' => $m[$ig ? 'views' : 'blue_reels_play_count'] ?? 0,
                'curtidas' => $x['like_count'] ?? null, 'comentarios' => $x['comments_count'] ?? null,
                'compartilhamentos' => $m['shares'] ?? null, 'salvos' => $m['saved'] ?? null,
                'alcance' => $m[$ig ? 'reach' : 'post_impressions_unique'] ?? null,
                'retencao_s' => is_numeric($watch) ? $watch / 1000 : null,
            ]);
        }
        if (!isset($page['paging']['next'])) break;
        $after = (string)($page['paging']['cursors']['after'] ?? '');
        if ($after === '') break;
    }
    return [$total, null];
}

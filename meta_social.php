<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

const META_GRAPH_VERSION = 'v21.0';

function meta_graph_url(string $path): string
{
    return 'https://graph.facebook.com/' . META_GRAPH_VERSION . '/' . ltrim($path, '/');
}

function meta_ig_graph_url(string $path): string
{
    return 'https://graph.instagram.com/' . META_GRAPH_VERSION . '/' . ltrim($path, '/');
}

/**
 * Low-level POST against a full URL. Returns the decoded JSON body on
 * success, or null on failure (with $error filled in by reference).
 */
function meta_http_post(string $url, array $fields, ?string &$error = null): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_TIMEOUT => 25,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $data = $response !== false ? json_decode($response, true) : null;

    if ($response === false || $httpCode < 200 || $httpCode >= 300 || !is_array($data)) {
        $error = $curlError ?: ($data['error']['message'] ?? ('HTTP ' . $httpCode));
        return null;
    }

    return $data;
}

/**
 * POST to Meta's resumable-upload endpoints (rupload.facebook.com), which
 * take the access token via an Authorization header and other parameters
 * (like file_url) as headers too — NOT as POST body fields the way every
 * other Graph API call in this file works. Sending them as body fields
 * fails with a misleading "NotAuthorizedError: User not authorized to
 * perform this request" even though the token itself is valid — confirmed
 * empirically 2026-07-23 while debugging the first real Facebook Story
 * publish attempt.
 */
function meta_http_post_upload(string $url, string $accessToken, array $headers, ?string &$error = null): ?array
{
    $headerLines = ['Authorization: OAuth ' . $accessToken];
    foreach ($headers as $key => $value) {
        $headerLines[] = "{$key}: {$value}";
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => '',
        CURLOPT_HTTPHEADER => $headerLines,
        CURLOPT_TIMEOUT => 60,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $data = $response !== false ? json_decode($response, true) : null;

    if ($response === false || $httpCode < 200 || $httpCode >= 300 || !is_array($data)) {
        $error = $curlError ?: ($data['debug_info']['message'] ?? $data['error']['message'] ?? ('HTTP ' . $httpCode));
        return null;
    }

    return $data;
}

/**
 * Fallback for CDNs that reject Meta's crawler while still allowing our own
 * server to fetch the file. Downloads the public MP4 into memory, then sends
 * its raw bytes with the offset/file_size headers required by rupload.
 */
function meta_http_post_upload_bytes(string $uploadUrl, string $accessToken, string $mediaUrl, ?string &$error = null): ?array
{
    $download = curl_init($mediaUrl);
    curl_setopt_array($download, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_USERAGENT => 'TechSantos-MediaUploader/1.0',
    ]);
    $bytes = curl_exec($download);
    $downloadCode = curl_getinfo($download, CURLINFO_HTTP_CODE);
    $downloadError = curl_error($download);
    curl_close($download);

    if ($bytes === false || $downloadCode < 200 || $downloadCode >= 300 || $bytes === '') {
        $error = $downloadError ?: ('Falha ao baixar o vídeo: HTTP ' . $downloadCode);
        return null;
    }

    $ch = curl_init($uploadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $bytes,
        CURLOPT_HTTPHEADER => [
            'Authorization: OAuth ' . $accessToken,
            'Content-Type: application/octet-stream',
            'offset: 0',
            'file_size: ' . strlen($bytes),
        ],
        CURLOPT_TIMEOUT => 180,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $data = $response !== false ? json_decode($response, true) : null;
    if ($response === false || $httpCode < 200 || $httpCode >= 300 || !is_array($data)) {
        $error = $curlError ?: ($data['debug_info']['message'] ?? $data['error']['message'] ?? ('HTTP ' . $httpCode));
        return null;
    }

    return $data;
}
/**
 * Low-level GET against a full URL.
 */
function meta_http_get(string $url, array $query, ?string &$error = null): ?array
{
    $ch = curl_init($url . '?' . http_build_query($query));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $data = $response !== false ? json_decode($response, true) : null;

    if ($response === false || $httpCode < 200 || $httpCode >= 300 || !is_array($data)) {
        $error = $curlError ?: ($data['error']['message'] ?? ('HTTP ' . $httpCode));
        return null;
    }

    return $data;
}

function meta_graph_post(string $path, array $fields, ?string &$error = null): ?array
{
    return meta_http_post(meta_graph_url($path), $fields, $error);
}

function meta_graph_get(string $path, array $query, ?string &$error = null): ?array
{
    return meta_http_get(meta_graph_url($path), $query, $error);
}

/**
 * Schedules a Facebook Page post. Meta holds and publishes it automatically
 * at $scheduledUnixTime — no cron needed on our side for Facebook.
 * Returns the scheduled post id on success, or null (with $error set) on failure.
 *
 * When $linkUrl is given, this always posts via /feed with a real `link`
 * field — Meta scrapes that URL's own OG tags to build a clickable preview
 * card (title/description/image), which is what makes the link tappable at
 * all; a plain-text URL inside `message` is never clickable on Facebook.
 * $imageUrl is ignored in that case (a /feed link post can't be paired with
 * a separate custom photo through this simple form — the card's image
 * always comes from the destination page itself).
 */
function meta_schedule_facebook_post(string $message, ?string $imageUrl, int $scheduledUnixTime, ?string &$error = null, ?string $linkUrl = null): ?string
{
    $fields = [
        'access_token' => META_PAGE_TOKEN,
        'published' => 'false',
        'scheduled_publish_time' => (string)$scheduledUnixTime,
    ];

    if ($linkUrl) {
        $fields['message'] = $message;
        $fields['link'] = $linkUrl;
        $data = meta_graph_post(META_PAGE_ID . '/feed', $fields, $error);
    } elseif ($imageUrl) {
        $fields['url'] = $imageUrl;
        $fields['caption'] = $message;
        $data = meta_graph_post(META_PAGE_ID . '/photos', $fields, $error);
    } else {
        $fields['message'] = $message;
        $data = meta_graph_post(META_PAGE_ID . '/feed', $fields, $error);
    }

    if ($data === null) {
        return null;
    }

    return (string)($data['post_id'] ?? $data['id'] ?? '');
}

/**
 * Uploads a public MP4 and schedules it as a Facebook Page Reel using the
 * official start -> hosted-file upload -> finish flow.
 */
function meta_schedule_facebook_reel(string $description, string $videoUrl, int $scheduledUnixTime, ?string &$error = null): ?string
{
    if ($scheduledUnixTime < time() + 600) {
        $error = 'O Reel precisa ser agendado com pelo menos 10 minutos de antecedência.';
        return null;
    }
    if ($scheduledUnixTime > time() + (29 * 86400)) {
        $error = 'O Facebook permite agendar Reels com no máximo 29 dias de antecedência.';
        return null;
    }

    $reelsEndpoint = 'https://graph.facebook.com/v25.0/' . META_PAGE_ID . '/video_reels';
    $start = meta_http_post($reelsEndpoint, [
        'access_token' => META_PAGE_TOKEN,
        'upload_phase' => 'start',
    ], $error);

    if ($start === null || empty($start['video_id']) || empty($start['upload_url'])) {
        $error = $error ?: 'Resposta de início do Reel sem video_id/upload_url.';
        return null;
    }

    $videoId = (string)$start['video_id'];
    $uploaded = meta_http_post_upload((string)$start['upload_url'], META_PAGE_TOKEN, [
        'file_url' => $videoUrl,
    ], $error);

    if ($uploaded === null) {
        $urlUploadError = $error;
        $error = null;
        $uploaded = meta_http_post_upload_bytes((string)$start['upload_url'], META_PAGE_TOKEN, $videoUrl, $error);
        if ($uploaded === null) {
            $error = 'Upload por URL falhou: ' . $urlUploadError . ' | Upload direto falhou: ' . $error;
            return null;
        }
    }

    if (empty($uploaded['success'])) {
        $error = 'O Facebook não confirmou o upload do Reel.';
        return null;
    }

    $finish = meta_http_post($reelsEndpoint, [
        'access_token' => META_PAGE_TOKEN,
        'upload_phase' => 'finish',
        'video_id' => $videoId,
        'video_state' => 'SCHEDULED',
        'scheduled_publish_time' => (string)$scheduledUnixTime,
        'description' => $description,
    ], $error);

    if ($finish === null || empty($finish['success'])) {
        $error = $error ?: 'O Facebook não confirmou o agendamento do Reel.';
        return null;
    }

    return (string)($finish['post_id'] ?? $videoId);
}

/**
 * Cancels a scheduled (not-yet-published) Facebook Page post.
 */
function meta_delete_facebook_post(string $postId, ?string &$error = null): bool
{
    $ch = curl_init(meta_graph_url($postId) . '?' . http_build_query(['access_token' => META_PAGE_TOKEN]));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_TIMEOUT => 25,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = $response !== false ? json_decode($response, true) : null;

    if ($httpCode < 200 || $httpCode >= 300 || !is_array($data) || empty($data['success'])) {
        $error = $data['error']['message'] ?? ('HTTP ' . $httpCode);
        return false;
    }

    return true;
}

/**
 * Publishes a Facebook Page Story from a public image or video URL. Two
 * distinct Graph API flows depending on media type — this is a separate
 * feature from meta_schedule_facebook_post() (which only ever targets the
 * Page feed): Stories use their own /photo_stories and /video_stories edges.
 * Facebook Stories have no native scheduling (same as Instagram), so this
 * must be called right when the story should go live, not ahead of time.
 * Returns the story-post id on success, or null (with $error set) on failure.
 */
function meta_publish_facebook_story(string $mediaUrl, bool $isVideo, ?string &$error = null): ?string
{
    if ($isVideo) {
        return meta_publish_facebook_video_story($mediaUrl, $error);
    }
    return meta_publish_facebook_photo_story($mediaUrl, $error);
}

function meta_publish_facebook_photo_story(string $imageUrl, ?string &$error = null): ?string
{
    // Photo Stories need a photo already uploaded (but unpublished to the
    // feed) first, then a second call turns that photo into a story.
    $photo = meta_graph_post(META_PAGE_ID . '/photos', [
        'access_token' => META_PAGE_TOKEN,
        'url' => $imageUrl,
        'published' => 'false',
    ], $error);

    if ($photo === null || empty($photo['id'])) {
        return null;
    }

    $story = meta_graph_post(META_PAGE_ID . '/photo_stories', [
        'access_token' => META_PAGE_TOKEN,
        'photo_id' => (string)$photo['id'],
    ], $error);

    if ($story === null) {
        return null;
    }

    return (string)($story['post_id'] ?? $story['id'] ?? '');
}

function meta_publish_facebook_video_story(string $videoUrl, ?string &$error = null): ?string
{
    $start = meta_graph_post(META_PAGE_ID . '/video_stories', [
        'access_token' => META_PAGE_TOKEN,
        'upload_phase' => 'start',
    ], $error);

    if ($start === null || empty($start['video_id']) || empty($start['upload_url'])) {
        $error = $error ?: 'Resposta de início de upload sem video_id/upload_url.';
        return null;
    }

    $videoId = (string)$start['video_id'];

    // The upload step hands the remote video URL to Meta's upload endpoint —
    // Meta fetches the bytes itself, we never download/re-upload the file.
    // Auth + file_url go via headers here, not POST fields (see
    // meta_http_post_upload's doc comment for why).
    $uploaded = meta_http_post_upload($start['upload_url'], META_PAGE_TOKEN, [
        'file_url' => $videoUrl,
    ], $error);

    if ($uploaded === null) {
        return null;
    }

    $finish = meta_graph_post(META_PAGE_ID . '/video_stories', [
        'access_token' => META_PAGE_TOKEN,
        'upload_phase' => 'finish',
        'video_id' => $videoId,
    ], $error);

    if ($finish === null) {
        return null;
    }

    return (string)($finish['post_id'] ?? $finish['id'] ?? $videoId);
}

/**
 * Publishes an Instagram carousel post (2-10 images, Meta's hard cap — not
 * a limitation of this code). Unlike the single image/video container flow
 * below, this runs synchronously start-to-finish in one call rather than
 * across multiple cron passes: creates every child container, polls each to
 * FINISHED, creates the CAROUSEL parent container referencing all children,
 * polls that, then publishes. Safe to do inline because carousel image
 * children normally reach FINISHED within a couple seconds — nothing like
 * video transcoding time. Returns the published media id, or null (with
 * $error set) on failure.
 */
function meta_publish_instagram_carousel(array $imageUrls, string $caption, ?string &$error = null): ?string
{
    if (count($imageUrls) < 2 || count($imageUrls) > 10) {
        $error = 'Carrossel precisa ter entre 2 e 10 imagens — limite do próprio Instagram.';
        return null;
    }

    // Item .mp4 vira VIDEO no carrossel: é o jeito de ter música, já que a API não
    // acessa a biblioteca de músicas do app (cada lâmina é um vídeo curto com a trilha).
    $childIds = [];
    $hasVideo = false;
    foreach ($imageUrls as $url) {
        $isVideo = (bool)preg_match('/\.(mp4|mov)(\?|$)/i', (string)$url);
        $hasVideo = $hasVideo || $isVideo;
        $data = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/media'), [
            'access_token' => META_IG_TOKEN,
            'is_carousel_item' => 'true',
        ] + ($isVideo ? ['media_type' => 'VIDEO', 'video_url' => $url] : ['image_url' => $url]), $error);
        if ($data === null || empty($data['id'])) {
            return null;
        }
        $childIds[] = (string)$data['id'];
    }

    foreach ($childIds as $childId) {
        if (!meta_wait_instagram_container_finished($childId, $error, $hasVideo ? 180 : 30)) {
            return null;
        }
    }

    $parent = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/media'), [
        'access_token' => META_IG_TOKEN,
        'media_type' => 'CAROUSEL',
        'children' => implode(',', $childIds),
        'caption' => $caption,
    ], $error);
    if ($parent === null || empty($parent['id'])) {
        return null;
    }
    $parentId = (string)$parent['id'];

    if (!meta_wait_instagram_container_finished($parentId, $error, $hasVideo ? 180 : 30)) {
        return null;
    }

    return meta_publish_instagram_container($parentId, $error);
}

/**
 * Cria as lâminas de um carrossel sem esperar o processamento (o cron confere
 * nas próximas execuções). .mp4 vira VIDEO (lâmina com música), o resto IMAGE.
 */
function meta_create_instagram_carousel_children(array $urls, ?string &$error = null): ?array
{
    if (count($urls) < 2 || count($urls) > 10) {
        $error = 'Carrossel precisa ter entre 2 e 10 itens — limite do próprio Instagram.';
        return null;
    }
    $ids = [];
    foreach ($urls as $url) {
        $isVideo = (bool)preg_match('/\.(mp4|mov)(\?|$)/i', (string)$url);
        $data = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/media'), [
            'access_token' => META_IG_TOKEN,
            'is_carousel_item' => 'true',
        ] + ($isVideo ? ['media_type' => 'VIDEO', 'video_url' => $url] : ['image_url' => $url]), $error);
        if ($data === null || empty($data['id'])) {
            return null;
        }
        $ids[] = (string)$data['id'];
    }
    return $ids;
}

/** Cria o container do carrossel com as lâminas já prontas; publica depois, como qualquer container. */
function meta_create_instagram_carousel_parent(array $childIds, string $caption, ?string &$error = null): ?string
{
    $parent = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/media'), [
        'access_token' => META_IG_TOKEN,
        'media_type' => 'CAROUSEL',
        'children' => implode(',', $childIds),
        'caption' => $caption,
    ], $error);
    return ($parent === null || empty($parent['id'])) ? null : (string)$parent['id'];
}

/**
 * Polls a container (child or parent) until FINISHED, up to 30s. Shared by
 * the carousel flow above — regular single-media containers are polled by
 * social_publish_cron.php across cron ticks instead, since video can take
 * much longer than 30s to process.
 */
function meta_wait_instagram_container_finished(string $containerId, ?string &$error = null, int $timeoutSeconds = 30): bool
{
    $deadline = microtime(true) + $timeoutSeconds;
    while (microtime(true) < $deadline) {
        $status = meta_get_instagram_container_status($containerId, $error);
        if ($status === 'FINISHED') {
            return true;
        }
        if ($status === 'ERROR' || $status === 'EXPIRED') {
            $error = "Container {$containerId}: {$status}";
            return false;
        }
        usleep(800000);
    }
    $error = "Container {$containerId}: timeout aguardando FINISHED";
    return false;
}

/**
 * Step 1 of Instagram publishing: creates a media container. Must be followed
 * by meta_publish_instagram_container() to actually make it go live — Instagram
 * has no native scheduling, so this pair must run at the intended publish time.
 * Uses graph.instagram.com with META_IG_TOKEN (Instagram API with Instagram
 * Login — a separate token from the Facebook Page token).
 *
 * $mediaType: 'FEED' (default, image), 'STORIES' (image or video), or 'REELS'
 * (video only). Poll meta_get_instagram_container_status() until FINISHED
 * before publishing — this matters for video, but also for images, since
 * Meta may not have finished fetching image_url immediately after creation.
 */
function meta_create_instagram_container(string $mediaUrl, string $caption, ?string &$error = null, string $mediaType = 'FEED', bool $isVideo = false): ?string
{
    $fields = [
        'access_token' => META_IG_TOKEN,
        'caption' => $caption,
    ];

    if ($isVideo) {
        $fields['video_url'] = $mediaUrl;
    } else {
        $fields['image_url'] = $mediaUrl;
    }

    if ($mediaType === 'STORIES') {
        $fields['media_type'] = 'STORIES';
    } elseif ($mediaType === 'REELS') {
        $fields['media_type'] = 'REELS';
    }

    $data = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/media'), $fields, $error);

    if ($data === null) {
        return null;
    }

    return (string)($data['id'] ?? '');
}

function meta_publish_instagram_container(string $containerId, ?string &$error = null): ?string
{
    $data = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/media_publish'), [
        'access_token' => META_IG_TOKEN,
        'creation_id' => $containerId,
    ], $error);

    if ($data === null) {
        return null;
    }

    return (string)($data['id'] ?? '');
}

/**
 * Polls an Instagram media container's processing status. Used for every
 * container (image or video) before publishing — Meta may still be fetching
 * image_url/video_url right after container creation, and publishing too
 * early fails with "Media ID is not available".
 * Returns one of IN_PROGRESS / FINISHED / ERROR / EXPIRED, or null on API failure.
 */
function meta_get_instagram_container_status(string $containerId, ?string &$error = null): ?string
{
    $data = meta_http_get(meta_ig_graph_url($containerId), [
        'access_token' => META_IG_TOKEN,
        'fields' => 'status_code',
    ], $error);

    if ($data === null) {
        return null;
    }

    return (string)($data['status_code'] ?? '');
}

/**
 * Sends a private reply to a Facebook Page comment (Messenger "Private Replies").
 * Only works within Meta's messaging window after the comment was posted.
 */
function meta_send_facebook_private_reply(string $commentId, string $message, ?string &$error = null): bool
{
    $data = meta_graph_post('me/messages', [
        'access_token' => META_PAGE_TOKEN,
        'recipient' => json_encode(['comment_id' => $commentId]),
        'message' => json_encode(['text' => $message]),
    ], $error);

    return $data !== null && isset($data['message_id']);
}

/**
 * Sends a private reply to an Instagram comment.
 */
function meta_send_instagram_private_reply(string $commentId, string $message, ?string &$error = null): bool
{
    // Instagram API with Instagram Login sends private replies through the unified
    // messaging endpoint (POST /{ig-user-id}/messages), not the legacy
    // /{comment-id}/private_replies edge — the comment being replied to is identified
    // via the recipient.comment_id field in the body, both JSON-encoded as strings.
    $data = meta_http_post(meta_ig_graph_url(META_IG_USER_ID . '/messages'), [
        'access_token' => META_IG_TOKEN,
        'recipient' => json_encode(['comment_id' => $commentId]),
        'message' => json_encode(['text' => $message]),
    ], $error);

    return $data !== null;
}

/**
 * Verifies a Meta webhook's X-Hub-Signature-256 header against the raw request
 * body using the given app secret. Always use hash_equals (timing-safe).
 */
function meta_verify_webhook_signature(string $rawBody, string $signatureHeader, string $secret): bool
{
    if (!str_starts_with($signatureHeader, 'sha256=')) {
        return false;
    }

    $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    return hash_equals($expected, $signatureHeader);
}

/**
 * One-time setup helper: exchanges a short-lived Facebook user token (from the
 * Graph API Explorer) for a long-lived one, then resolves the Page access token.
 * Used only by admin/social_setup.php.
 */
function meta_exchange_long_lived_token(string $shortLivedToken, ?string &$error = null): ?string
{
    $data = meta_graph_get('oauth/access_token', [
        'grant_type' => 'fb_exchange_token',
        'client_id' => META_APP_ID,
        'client_secret' => META_APP_SECRET,
        'fb_exchange_token' => $shortLivedToken,
    ], $error);

    if ($data === null) {
        return null;
    }

    return (string)($data['access_token'] ?? '');
}

function meta_list_pages(string $longLivedUserToken, ?string &$error = null): ?array
{
    $data = meta_graph_get('me/accounts', ['access_token' => $longLivedUserToken], $error);

    if ($data === null) {
        return null;
    }

    return $data['data'] ?? [];
}

/**
 * Instagram API with Instagram Login — real OAuth flow. A token minted via the
 * App Dashboard's "generate token for tester" shortcut cannot be exchanged for
 * a long-lived token; only a token obtained through this authorize → code →
 * token flow can.
 */
function meta_instagram_authorize_url(): string
{
    return 'https://api.instagram.com/oauth/authorize?' . http_build_query([
        'client_id' => META_IG_APP_ID,
        'redirect_uri' => META_IG_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'instagram_business_basic,instagram_business_content_publish',
    ]);
}

function meta_instagram_exchange_code(string $code, ?string &$error = null): ?array
{
    return meta_http_post('https://api.instagram.com/oauth/access_token', [
        'client_id' => META_IG_APP_ID,
        'client_secret' => META_IG_APP_SECRET,
        'grant_type' => 'authorization_code',
        'redirect_uri' => META_IG_REDIRECT_URI,
        'code' => $code,
    ], $error);
}

function meta_instagram_exchange_long_lived(string $shortLivedToken, ?string &$error = null): ?array
{
    return meta_http_get(meta_ig_graph_url('access_token'), [
        'grant_type' => 'ig_exchange_token',
        'client_secret' => META_IG_APP_SECRET,
        'access_token' => $shortLivedToken,
    ], $error);
}

/*
 * ---------------------------------------------------------------------------
 * Threads API (graph.threads.net). Usa o caso de uso "Acessar a API do Threads"
 * do app da Meta, que tem App ID/Secret próprios (META_THREADS_APP_ID/SECRET).
 * Token de usuário de longa duração (60 dias), renovado todo dia por
 * cron_threads_token.php — renovação só funciona enquanto o token não expirou.
 * Constantes podem ainda não existir no config.php antes da primeira conexão.
 * ---------------------------------------------------------------------------
 */
function threads_cfg(string $name): string
{
    return defined($name) ? (string)constant($name) : '';
}

function threads_redirect_uri(): string
{
    return 'https://techsantos.com.br/admin/social_setup.php';
}

/** Opções de enquete, uma por linha. Devolve [] quando o campo está vazio. */
function threads_poll_options(string $raw): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', $raw) ?: []), static fn($o) => $o !== ''));
}

/** A coluna da enquete é criada na primeira execução (painel ou cron). */
function social_posts_ensure_poll_column(PDO $pdo): void
{
    if (!$pdo->query("SHOW COLUMNS FROM social_posts LIKE 'enquete_opcoes'")->fetch()) {
        $pdo->exec('ALTER TABLE social_posts ADD COLUMN enquete_opcoes VARCHAR(200) NULL');
    }
}

function threads_graph_url(string $path): string
{
    return 'https://graph.threads.net/v1.0/' . ltrim($path, '/');
}

function meta_threads_authorize_url(): string
{
    return 'https://threads.net/oauth/authorize?' . http_build_query([
        'client_id' => threads_cfg('META_THREADS_APP_ID'),
        'redirect_uri' => threads_redirect_uri(),
        'scope' => 'threads_basic,threads_content_publish,threads_manage_insights',
        'response_type' => 'code',
        'state' => 'threads',
    ]);
}

function meta_threads_exchange_code(string $code, ?string &$error = null): ?array
{
    return meta_http_post('https://graph.threads.net/oauth/access_token', [
        'client_id' => threads_cfg('META_THREADS_APP_ID'),
        'client_secret' => threads_cfg('META_THREADS_APP_SECRET'),
        'grant_type' => 'authorization_code',
        'redirect_uri' => threads_redirect_uri(),
        'code' => $code,
    ], $error);
}

function meta_threads_exchange_long_lived(string $shortLivedToken, ?string &$error = null): ?array
{
    return meta_http_get('https://graph.threads.net/access_token', [
        'grant_type' => 'th_exchange_token',
        'client_secret' => threads_cfg('META_THREADS_APP_SECRET'),
        'access_token' => $shortLivedToken,
    ], $error);
}

/** Renova o token de longa duração (precisa ter mais de 24h e ainda não ter expirado). */
function meta_threads_refresh_token(string $token, ?string &$error = null): ?array
{
    return meta_http_get('https://graph.threads.net/refresh_access_token', [
        'grant_type' => 'th_refresh_token',
        'access_token' => $token,
    ], $error);
}

function meta_threads_me(string $token, ?string &$error = null): ?array
{
    return meta_http_get(threads_graph_url('me'), ['fields' => 'id,username', 'access_token' => $token], $error);
}

/**
 * Cria um container do Threads. $mediaType: TEXT, IMAGE, VIDEO ou CAROUSEL.
 * Itens de carrossel passam $isCarouselItem=true (sem texto); o pai CAROUSEL
 * recebe os ids dos filhos em $children.
 */
function meta_threads_create_container(string $mediaType, string $text, ?string $mediaUrl, ?string &$error = null, bool $isCarouselItem = false, array $children = [], array $pollOptions = []): ?string
{
    $fields = ['media_type' => $mediaType, 'access_token' => threads_cfg('META_THREADS_TOKEN')];
    // Enquete: só em post de texto, de 2 a 4 opções.
    if ($mediaType === 'TEXT' && count($pollOptions) >= 2) {
        $keys = ['option_a', 'option_b', 'option_c', 'option_d'];
        $options = array_slice(array_values($pollOptions), 0, 4);
        $fields['poll_attachment'] = json_encode(array_combine(array_slice($keys, 0, count($options)), $options), JSON_UNESCAPED_UNICODE);
    }
    if ($text !== '' && !$isCarouselItem) $fields['text'] = $text;
    if ($mediaType === 'IMAGE') $fields['image_url'] = (string)$mediaUrl;
    if ($mediaType === 'VIDEO') $fields['video_url'] = (string)$mediaUrl;
    if ($isCarouselItem) $fields['is_carousel_item'] = 'true';
    if ($children) $fields['children'] = implode(',', $children);
    $res = meta_http_post(threads_graph_url(threads_cfg('META_THREADS_USER_ID') . '/threads'), $fields, $error);
    return $res === null ? null : (string)($res['id'] ?? '');
}

function meta_threads_container_status(string $containerId, ?string &$error = null): ?string
{
    $res = meta_http_get(threads_graph_url($containerId), ['fields' => 'status,error_message', 'access_token' => threads_cfg('META_THREADS_TOKEN')], $error);
    if ($res === null) return null;
    if (($res['status'] ?? '') === 'ERROR') $error = (string)($res['error_message'] ?? 'erro no processamento');
    return (string)($res['status'] ?? '');
}

/** Espera o container ficar FINISHED (vídeo/carrossel podem levar alguns segundos). */
function meta_threads_wait_finished(string $containerId, int $maxSeconds, ?string &$error = null): bool
{
    $deadline = time() + $maxSeconds;
    do {
        $status = meta_threads_container_status($containerId, $error);
        if ($status === 'FINISHED') return true;
        if ($status === 'ERROR' || $status === 'EXPIRED') return false;
        sleep(5);
    } while (time() < $deadline);
    $error = $error ?: 'container ainda processando';
    return false;
}

function meta_threads_publish(string $containerId, ?string &$error = null): ?string
{
    $res = meta_http_post(threads_graph_url(threads_cfg('META_THREADS_USER_ID') . '/threads_publish'), [
        'creation_id' => $containerId,
        'access_token' => threads_cfg('META_THREADS_TOKEN'),
    ], $error);
    return $res === null ? null : (string)($res['id'] ?? '');
}

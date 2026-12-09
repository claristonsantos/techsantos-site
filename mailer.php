<?php
declare(strict_types=1);

const MAIL_FROM = 'contato@techsantos.com.br';
const MAIL_FROM_NAME = 'TECH SANTOS BR';
const WHATSAPP_LINK = 'https://wa.me/5564992905785';
const WHATSAPP_DISPLAY = '(64) 99290-5785';
const SOCIAL_INSTAGRAM = 'https://www.instagram.com/tech_santos_br/';
const SOCIAL_FACEBOOK = 'https://www.facebook.com/techsantosbr/';
const SOCIAL_LINKEDIN = 'https://br.linkedin.com/company/techsantos-br';

function email_footer_html(): string
{
    $sInsta = SOCIAL_INSTAGRAM;
    $sFace = SOCIAL_FACEBOOK;
    $sLinked = SOCIAL_LINKEDIN;
    return <<<HTML
        <tr><td style="background:#F5F6F1; padding:16px 32px; font-size:12px; color:#7C8798;">
          <p style="margin:0 0 12px;">TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29</p>
          <p style="margin:0;">
            <a href="{$sInsta}" style="display:inline-block; background:#0F2440; color:#ffffff; text-decoration:none; padding:6px 14px; border-radius:14px; font-size:11px; margin:0 6px 6px 0;">Instagram</a>
            <a href="{$sFace}" style="display:inline-block; background:#0F2440; color:#ffffff; text-decoration:none; padding:6px 14px; border-radius:14px; font-size:11px; margin:0 6px 6px 0;">Facebook</a>
            <a href="{$sLinked}" style="display:inline-block; background:#0F2440; color:#ffffff; text-decoration:none; padding:6px 14px; border-radius:14px; font-size:11px; margin:0 6px 6px 0;">LinkedIn</a>
          </p>
        </td></tr>
HTML;
}

/**
 * Sends one line of an SMTP command and reads the (possibly multiline) reply.
 * Returns the raw reply text.
 */
function smtp_command($sock, string $cmd): string
{
    if ($cmd !== '') {
        fwrite($sock, $cmd . "\r\n");
    }
    $data = '';
    while (($line = fgets($sock, 515)) !== false) {
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $data;
}

/**
 * Hostinger shared hosting's PHP mail() silently "succeeds" (returns true) but
 * the message never actually leaves the server for external providers like
 * Gmail/Hotmail. Talking SMTP directly to Hostinger's authenticated mail
 * server is what actually delivers it.
 */
// Cópia de tudo que é enviado a clientes vai para o dono como um e-mail SEPARADO (não CC):
// um CC na mesma mensagem chegou a não aparecer na caixa dele; a cópia própria, com o
// destinatário no assunto, sempre chega e fica fácil de achar.
const OWNER_COPY_EMAIL = 'claristonsantos@techsantos.com.br';

function send_html_email(string $toEmail, string $subject, string $html, string $text, ?string $ccEmail = null): bool
{
    $ok = smtp_send_message($toEmail, $subject, $html, $text);
    if ($ok && $ccEmail !== null && strcasecmp($ccEmail, $toEmail) !== 0) {
        $aviso = '<div style="font-family:Arial,sans-serif;font-size:13px;background:#FFF6DA;border:1px solid #F5B301;border-radius:6px;padding:10px 14px;margin:12px">'
            . 'Cópia do e-mail enviado para <strong>' . htmlspecialchars($toEmail, ENT_QUOTES) . '</strong> em ' . date('d/m/Y H:i') . ' (horário do servidor, UTC).</div>';
        if (!smtp_send_message($ccEmail, '[Cópia] ' . $subject . ' → ' . $toEmail, $aviso . $html, "Cópia do e-mail enviado para {$toEmail}.\n\n" . $text)) {
            error_log("Cópia para {$ccEmail} falhou (original para {$toEmail} foi enviado)");
        }
    }
    return $ok;
}

function smtp_send_message(string $toEmail, string $subject, string $html, string $text): bool
{
    $ccEmail = null;
    $errno = 0;
    $errstr = '';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $sock = @stream_socket_client('ssl://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) {
        error_log("SMTP connect failed: $errstr ($errno)");
        return false;
    }

    $expect = function (string $cmd, string $expectedCode) use ($sock): bool {
        $resp = smtp_command($sock, $cmd);
        if (substr($resp, 0, 3) !== $expectedCode) {
            error_log("SMTP unexpected response to '{$cmd}': {$resp}");
            return false;
        }
        return true;
    };

    smtp_command($sock, ''); // greeting
    if (!$expect('EHLO techsantos.com.br', '250')
        || !$expect('AUTH LOGIN', '334')
        || !$expect(base64_encode(SMTP_USER), '334')
        || !$expect(base64_encode(SMTP_PASS), '235')
        || !$expect('MAIL FROM:<' . MAIL_FROM . '>', '250')
        || !$expect('RCPT TO:<' . $toEmail . '>', '250')
        || ($ccEmail !== null && !$expect('RCPT TO:<' . $ccEmail . '>', '250'))
        || !$expect('DATA', '354')
    ) {
        fclose($sock);
        return false;
    }

    $boundary = 'ts_' . bin2hex(random_bytes(16));
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>',
        'To: <' . $toEmail . '>',
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'Reply-To: ' . MAIL_FROM,
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '.' . time() . '@techsantos.com.br>',
        'X-Mailer: TECH-SANTOS-BR',
    ];
    if ($ccEmail !== null) {
        $headers[] = 'Cc: <' . $ccEmail . '>';
    }

    $textEncoded = rtrim(chunk_split(base64_encode($text), 76, "\r\n"));
    $htmlEncoded = rtrim(chunk_split(base64_encode($html), 76, "\r\n"));
    $body = "This is a multi-part message in MIME format.\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . $textEncoded . "\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . $htmlEncoded . "\r\n\r\n"
        . "--{$boundary}--";
    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    // dot-stuffing per RFC 5321: a lone leading "." on a line must be escaped
    $message = preg_replace('/^\./m', '..', $message);

    fwrite($sock, $message . "\r\n.\r\n");
    $resp = smtp_command($sock, '');
    $ok = substr($resp, 0, 3) === '250';
    if (!$ok) {
        error_log("SMTP DATA rejected: {$resp}");
    }
    smtp_command($sock, 'QUIT');
    fclose($sock);

    return $ok;
}

function send_enrollment_email(string $toEmail, string $toName, string $senha, array $curso): bool
{

    // Resumo/módulos por curso: antes o e-mail listava sempre o Power BI, até pra quem comprou Excel/Python/Inglês.
    $slug = (string)($curso['slug'] ?? (stripos((string)$curso['nome'], 'Power BI') !== false ? 'power-bi' : ''));
    $combo = $slug === 'combo';
    $subject = $combo ? 'Seu Combo de Natal está liberado — TECH SANTOS BR' : 'Sua vaga no curso ' . $curso['nome'] . ' está garantida — TECH SANTOS BR';
    $noQue = $combo ? 'no' : 'no curso';
    $resumos = [
        'combo' => 'os 4 cursos completos (Excel, Power BI, Python e Inglês), com 235 videoaulas, exercícios práticos e certificado de conclusão em cada um',
        'power-bi' => '46 videoaulas, mais de 7 horas de conteúdo, laboratórios práticos guiados e certificado de conclusão ao final',
        'excel' => '17 módulos, 68 videoaulas com demonstração no Excel, avaliações, 2 simulados finais e certificado de conclusão',
        'python' => '14 módulos, 55 videoaulas, laboratório de código no navegador, 54 desafios práticos e certificado de conclusão',
        'ingles' => '17 módulos, 66 aulas com videoaulas em conversa, mais de 800 exercícios com áudio e certificado de conclusão',
    ];
    $resumo = $resumos[$slug] ?? 'videoaulas, exercícios práticos e certificado de conclusão ao final';
    $modulos = $slug !== 'power-bi' ? [] : [
        'Módulo 01 — Fundamentos de Modelagem de Dados',
        'Módulo 02 — Perfil dos Dados',
        'Módulo 03 — Power Query: Conectando e Importando Dados',
        'Módulo 04 — Power Query: Transformação e Limpeza de Dados',
        'Módulo 05 — Laboratórios Práticos de Power Query',
        'Módulo 06 — Modelo de Dados & Otimização de Desempenho',
        'Módulo 07 — Fórmulas DAX',
        'Módulo 08 — Criar e Enriquecer Relatórios',
        'Módulo 09 — Análise Avançada & Insights de IA',
        'Módulo 10 — Laboratório Prático: DAX e DataViz',
        'Módulo 11 — Dashboards, Publicação & Governança',
        'Módulo 12 — Estudo de Caso Final: Construa Seu Relatório do Zero',
        'Módulo 13 — Encerramento & Avaliação Final',
    ];
    $primeiroModulo = $modulos[0] ?? 'Módulo 01';
    $comeceTexto = $combo ? 'Os 4 cursos já estão na sua Área do Aluno: comece pelo que quiser.' : "Comece pelo {$primeiroModulo}, logo que entrar.";
    $comeceHtml = $combo ? $comeceTexto : "Comece pelo <strong>{$primeiroModulo}</strong>, logo que entrar.";
    $modulosHtml = '';
    foreach ($modulos as $m) {
        $modulosHtml .= '<li style="margin-bottom:6px;">' . htmlspecialchars($m, ENT_QUOTES) . '</li>';
    }
    $modulosBlocoHtml = $modulos ? '<h2 style="font-size:16px; margin:0 0 12px;">O que você vai ver no curso</h2><ul style="font-size:14px; color:#48546A; line-height:1.5; padding-left:20px; margin:0 0 24px;">' . $modulosHtml . '</ul>' : '';

    $primeiroNome = htmlspecialchars(explode(' ', trim($toName))[0], ENT_QUOTES);
    $emailHtml = htmlspecialchars($toEmail, ENT_QUOTES);
    $senhaHtml = htmlspecialchars($senha, ENT_QUOTES);
    $cursoHtml = htmlspecialchars($curso['nome'], ENT_QUOTES);
    $sInsta = SOCIAL_INSTAGRAM;
    $sFace = SOCIAL_FACEBOOK;
    $sLinked = SOCIAL_LINKEDIN;
    $waLink = WHATSAPP_LINK;
    $waDisplay = WHATSAPP_DISPLAY;
    $footerHtml = email_footer_html();

    $html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<body style="margin:0; padding:0; background:#F5F6F1; font-family: Arial, Helvetica, sans-serif; color:#10192B;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6F1; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" style="max-width:560px; background:#ffffff; border-radius:8px; overflow:hidden; border:1px solid #DBDECF;">
        <tr><td style="background:#0F2440; padding:24px 32px;">
          <span style="color:#ffffff; font-size:18px; font-weight:bold;">TECH <span style="color:#6DC24D;">SANTOS BR</span></span>
        </td></tr>
        <tr><td style="padding:32px;">
          <h1 style="font-size:20px; margin:0 0 16px;">Oi, {$primeiroNome}! Sua vaga já está garantida</h1>
          <p style="font-size:15px; line-height:1.6; color:#48546A; margin:0 0 20px;">Que bom ter você com a gente! Você garantiu sua vaga {$noQue} <strong>{$cursoHtml}</strong>: {$resumo}. Abaixo estão seus dados de acesso e tudo o que vem por aí.</p>

          <table role="presentation" width="100%" style="background:#EBEEE3; border-radius:6px; margin-bottom:24px;">
            <tr><td style="padding:16px 20px;">
              <p style="margin:0 0 8px; font-size:13px; color:#48546A;">Acesse em <a href="https://techsantos.com.br/login.php" style="color:#35762A;">techsantos.com.br/login.php</a></p>
              <p style="margin:0 0 4px; font-size:14px;"><strong>Usuário (e-mail):</strong> {$emailHtml}</p>
              <p style="margin:0; font-size:14px;"><strong>Senha provisória:</strong> {$senhaHtml}</p>
            </td></tr>
          </table>

          <p style="font-size:13px; color:#7C8798; margin:0 0 24px;">Por segurança, é só criar uma senha nova assim que você entrar pela primeira vez. {$comeceHtml}</p>

          {$modulosBlocoHtml}

          <p style="font-size:14px; color:#48546A; margin:0;">Qualquer dúvida é só responder este e-mail ou chamar a gente no <a href="{$waLink}" style="color:#35762A;">WhatsApp ({$waDisplay})</a> — estamos por aqui!</p>
        </td></tr>
{$footerHtml}
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;

    $modulosTexto = implode("\n", array_map(fn($m) => '- ' . $m, $modulos));
    $modulosBlocoTexto = $modulos ? "O que você vai ver no curso:\n" . $modulosTexto . "\n" : '';
    $text = <<<TEXT
Oi, {$primeiroNome}!

Que bom ter você com a gente! Sua vaga {$noQue} {$curso['nome']} já está garantida: {$resumo}. Aqui vão seus dados de acesso e tudo o que vem por aí.

Acesse em: https://techsantos.com.br/login.php
Usuário (e-mail): {$toEmail}
Senha provisória: {$senha}

Por segurança, é só criar uma senha nova assim que você entrar pela primeira vez. {$comeceTexto}

{$modulosBlocoTexto}
Qualquer dúvida é só responder este e-mail ou chamar a gente no WhatsApp {$waDisplay} ({$waLink}) — estamos por aqui!

TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29
Instagram: {$sInsta}
Facebook: {$sFace}
LinkedIn: {$sLinked}
TEXT;

    $ok = send_html_email($toEmail, $subject, $html, $text);
    // Cópia para o dono sem a senha do aluno.
    if ($ok && strcasecmp($toEmail, OWNER_COPY_EMAIL) !== 0) {
        $oculta = '(oculta na cópia)';
        send_html_email(OWNER_COPY_EMAIL, '[Cópia] ' . $subject . ' → ' . $toEmail, str_replace($senhaHtml, $oculta, $html), str_replace($senha, $oculta, $text));
    }
    return $ok;
}

/** Compra de quem já tinha conta: avisa que o acesso foi liberado, sem mexer na senha. */
function send_access_released_email(string $toEmail, string $toName, array $curso): bool
{
    $combo = ($curso['slug'] ?? '') === 'combo';
    $subject = ($combo ? 'Seu Combo de Natal está liberado' : 'Seu curso ' . $curso['nome'] . ' está liberado') . ' — TECH SANTOS BR';
    $primeiroNome = explode(' ', trim($toName))[0];
    $nomeHtml = htmlspecialchars($primeiroNome, ENT_QUOTES);
    $cursoHtml = htmlspecialchars($curso['nome'], ENT_QUOTES);
    $oQue = $combo ? 'Os 4 cursos (Excel, Power BI, Python e Inglês) já estão' : 'O curso já está';
    $login = 'https://techsantos.com.br/login.php';
    $esqueci = 'https://techsantos.com.br/esqueci-senha.php';
    $waLink = WHATSAPP_LINK;
    $waDisplay = WHATSAPP_DISPLAY;
    $footerHtml = email_footer_html();
    $html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<body style="margin:0; padding:0; background:#F5F6F1; font-family: Arial, Helvetica, sans-serif; color:#10192B;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6F1; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" style="max-width:560px; background:#ffffff; border-radius:8px; overflow:hidden; border:1px solid #DBDECF;">
        <tr><td style="background:#0F2440; padding:24px 32px;"><span style="color:#ffffff; font-size:18px; font-weight:bold;">TECH <span style="color:#6DC24D;">SANTOS BR</span></span></td></tr>
        <tr><td style="padding:32px; font-size:15px; line-height:1.6; color:#48546A;">
          <h1 style="font-size:20px; margin:0 0 16px; color:#10192B;">Oi, {$nomeHtml}! Pagamento confirmado</h1>
          <p style="margin:0 0 16px;">Sua compra de <strong>{$cursoHtml}</strong> foi confirmada. {$oQue} na sua Área do Aluno, na conta que você já tinha.</p>
          <p style="margin:0 0 24px; text-align:center;"><a href="{$login}" style="display:inline-block; background:#6DC24D; color:#0F2440; text-decoration:none; padding:12px 28px; border-radius:6px; font-weight:bold;">Entrar na Área do Aluno</a></p>
          <p style="margin:0 0 16px;">Use o mesmo login e senha de sempre. Esqueceu a senha? <a href="{$esqueci}" style="color:#35762A;">Crie uma nova aqui</a>.</p>
          <p style="margin:0; font-size:14px;">Não reconhece a conta ou não encontrou o curso? Responda este e-mail ou chame no <a href="{$waLink}" style="color:#35762A;">WhatsApp ({$waDisplay})</a>.</p>
        </td></tr>
{$footerHtml}
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
    $text = "Oi, {$primeiroNome}!\n\nSua compra de {$curso['nome']} foi confirmada. {$oQue} na sua Área do Aluno, na conta que você já tinha.\n\n"
        . "Entrar: {$login}\nUse o mesmo login e senha de sempre. Esqueceu a senha? {$esqueci}\n\n"
        . "Não reconhece a conta ou não encontrou o curso? Responda este e-mail ou chame no WhatsApp {$waDisplay} ({$waLink}).";
    return send_html_email($toEmail, $subject, $html, $text, OWNER_COPY_EMAIL);
}

/** Aviso de venda para o dono, a cada pedido que vira pago. */
function send_sale_notice_email(array $pedido, string $cursoNome, bool $contaNova, bool $emailOk, ?string $contaExistente = null): bool
{
    $valor = 'R$ ' . number_format(((int)($pedido['valor_centavos'] ?? 0)) / 100, 2, ',', '.');
    $linhas = [
        'Pedido' => '#' . (int)$pedido['id'],
        'Curso' => $cursoNome,
        'Valor' => $valor,
        'Comprador' => (string)$pedido['nome'] . ' · ' . (string)$pedido['email'] . ' · ' . (string)($pedido['telefone'] ?? ''),
        'Conta' => $contaNova ? 'nova (login e senha enviados)' : 'já era aluno (aviso de liberação, senha mantida)',
        'E-mail ao comprador' => $emailOk ? 'enviado' : 'FALHOU: use "Reenviar acesso" no admin',
        'Origem' => trim((string)($pedido['utm_source'] ?? '') . ' / ' . (string)($pedido['utm_medium'] ?? '') . ' / ' . (string)($pedido['utm_campaign'] ?? ''), ' /') ?: 'não informada',
    ];
    if ($contaExistente !== null) $linhas['Atenção'] = 'o CPF bateu com a conta ' . $contaExistente . '; o acesso foi liberado nela';
    $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#10192B"><h2>Venda confirmada: ' . htmlspecialchars($valor, ENT_QUOTES) . '</h2>';
    $text = "Venda confirmada: {$valor}\n\n";
    foreach ($linhas as $rotulo => $v) {
        $html .= '<p style="margin:0 0 6px"><strong>' . $rotulo . ':</strong> ' . htmlspecialchars($v, ENT_QUOTES) . '</p>';
        $text .= "{$rotulo}: {$v}\n";
    }
    $html .= '<p><a href="https://techsantos.com.br/admin/pedidos.php">Abrir Pedidos no admin</a></p></div>';
    return send_html_email(OWNER_COPY_EMAIL, 'Venda #' . (int)$pedido['id'] . ': ' . $valor . ' · ' . $cursoNome, $html, $text);
}

function send_abandoned_cart_email(string $toEmail, string $toName, array $curso, float $valorReais, int $pedidoId = 0, string $preferenceId = '', bool $isCombo = false, string $cursoSlug = ''): bool
{
    $subject = 'Sua matrícula no ' . $curso['nome'] . ' ficou pendente — TECH SANTOS BR';

    $primeiroNome = htmlspecialchars(explode(' ', trim($toName))[0], ENT_QUOTES);
    $cursoHtml = htmlspecialchars($curso['nome'], ENT_QUOTES);
    $precoFormatado = number_format($valorReais, 2, ',', '.');
    $sInsta = SOCIAL_INSTAGRAM;
    $sFace = SOCIAL_FACEBOOK;
    $sLinked = SOCIAL_LINKEDIN;
    $waLink = WHATSAPP_LINK;
    $waDisplay = WHATSAPP_DISPLAY;
    $checkoutUrl = 'https://techsantos.com.br/comprar.php' . ($cursoSlug !== '' && $cursoSlug !== 'power-bi' ? '?curso=' . rawurlencode($cursoSlug) : '');
    if ($pedidoId > 0 && $preferenceId !== '' && defined('MERCADOPAGO_ACCESS_TOKEN')) {
        $token = hash_hmac('sha256', $pedidoId . '|' . $preferenceId, MERCADOPAGO_ACCESS_TOKEN);
        $checkoutUrl = 'https://techsantos.com.br/retomar-pagamento.php?pedido=' . $pedidoId . '&token=' . rawurlencode($token);
    } elseif ($isCombo) {
        // Pedido do combo sem preferência (rota Pix): o botão volta ao combo
        // para gerar um novo Pix. comprar.php é a página do curso avulso.
        $checkoutUrl = 'https://techsantos.com.br/combo-natal.php';
    }
    $footerHtml = email_footer_html();

    $html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<body style="margin:0; padding:0; background:#F5F6F1; font-family: Arial, Helvetica, sans-serif; color:#10192B;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6F1; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" style="max-width:560px; background:#ffffff; border-radius:8px; overflow:hidden; border:1px solid #DBDECF;">
        <tr><td style="background:#0F2440; padding:24px 32px;">
          <span style="color:#ffffff; font-size:18px; font-weight:bold;">TECH <span style="color:#6DC24D;">SANTOS BR</span></span>
        </td></tr>
        <tr><td style="padding:32px;">
          <h1 style="font-size:20px; margin:0 0 16px;">Oi, {$primeiroNome}! Sua vaga ainda está reservada</h1>
          <p style="font-size:15px; line-height:1.6; color:#48546A; margin:0 0 20px;">Vimos que você começou a matrícula no curso <strong>{$cursoHtml}</strong> (R$ {$precoFormatado}) mas o pagamento não foi concluído. Sem problema — sua vaga ainda está disponível, é só finalizar quando quiser.</p>

          <table role="presentation" width="100%" style="background:#EBEEE3; border-radius:6px; margin-bottom:24px;">
            <tr><td style="padding:20px; text-align:center;">
              <a href="{$checkoutUrl}" style="display:inline-block; background:#6DC24D; color:#0F2440; text-decoration:none; padding:12px 28px; border-radius:6px; font-size:15px; font-weight:bold;">Finalizar matrícula</a>
            </td></tr>
          </table>

          <p style="font-size:13px; color:#7C8798; margin:0 0 24px;">O acesso é liberado automaticamente assim que o pagamento é confirmado — cartão em até 12x ou Pix.</p>

          <p style="font-size:14px; color:#48546A; margin:0;">Ficou alguma dúvida sobre o curso? É só responder este e-mail ou chamar no <a href="{$waLink}" style="color:#35762A;">WhatsApp ({$waDisplay})</a>.</p>
        </td></tr>
{$footerHtml}
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;

    $text = <<<TEXT
Oi, {$primeiroNome}!

Vimos que você começou a matrícula no curso {$curso['nome']} (R$ {$precoFormatado}) mas o pagamento não foi concluído. Sua vaga ainda está disponível, é só finalizar quando quiser.

Finalizar matrícula: {$checkoutUrl}

O acesso é liberado automaticamente assim que o pagamento é confirmado — cartão em até 12x ou Pix.

Ficou alguma dúvida sobre o curso? É só responder este e-mail ou chamar no WhatsApp {$waDisplay} ({$waLink}).

TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29
Instagram: {$sInsta}
Facebook: {$sFace}
LinkedIn: {$sLinked}
TEXT;

    return send_html_email($toEmail, $subject, $html, $text, OWNER_COPY_EMAIL);
}

function send_admin_credentials_email(string $toEmail, string $toName, string $usuario, string $senha): bool
{
    $subject = 'Seu acesso ao Painel Administrativo — TECH SANTOS BR';
    $primeiroNome = htmlspecialchars(explode(' ', trim($toName))[0], ENT_QUOTES);
    $usuarioHtml = htmlspecialchars($usuario, ENT_QUOTES);
    $senhaHtml = htmlspecialchars($senha, ENT_QUOTES);
    $sInsta = SOCIAL_INSTAGRAM;
    $sFace = SOCIAL_FACEBOOK;
    $sLinked = SOCIAL_LINKEDIN;
    $footerHtml = email_footer_html();

    $html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<body style="margin:0; padding:0; background:#F5F6F1; font-family: Arial, Helvetica, sans-serif; color:#10192B;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6F1; padding:32px 16px;">
    <tr><td align="center">
      <table role="presentation" width="100%" style="max-width:560px; background:#ffffff; border-radius:8px; overflow:hidden; border:1px solid #DBDECF;">
        <tr><td style="background:#0F2440; padding:24px 32px;">
          <span style="color:#ffffff; font-size:18px; font-weight:bold;">TECH <span style="color:#6DC24D;">SANTOS BR</span></span>
        </td></tr>
        <tr><td style="padding:32px;">
          <h1 style="font-size:20px; margin:0 0 16px;">Olá, {$primeiroNome}! Você tem acesso ao Painel Administrativo.</h1>
          <p style="font-size:15px; line-height:1.6; color:#48546A; margin:0 0 20px;">Um administrador criou uma conta para você gerenciar alunos, cursos, avaliações e pedidos da TECH SANTOS BR.</p>

          <table role="presentation" width="100%" style="background:#EBEEE3; border-radius:6px; margin-bottom:24px;">
            <tr><td style="padding:16px 20px;">
              <p style="margin:0 0 8px; font-size:13px; color:#48546A;">Acesse em <a href="https://techsantos.com.br/admin/login.php" style="color:#35762A;">techsantos.com.br/admin/login.php</a></p>
              <p style="margin:0 0 4px; font-size:14px;"><strong>Usuário:</strong> {$usuarioHtml}</p>
              <p style="margin:0; font-size:14px;"><strong>Senha provisória:</strong> {$senhaHtml}</p>
            </td></tr>
          </table>

          <p style="font-size:13px; color:#7C8798; margin:0;">Por segurança, você vai precisar definir uma nova senha no seu primeiro acesso.</p>
        </td></tr>
{$footerHtml}
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;

    $text = <<<TEXT
Olá, {$primeiroNome}!

Um administrador criou uma conta para você gerenciar alunos, cursos, avaliações e pedidos da TECH SANTOS BR.

Acesse em: https://techsantos.com.br/admin/login.php
Usuário: {$usuario}
Senha provisória: {$senha}

Por segurança, você vai precisar definir uma nova senha no seu primeiro acesso.

TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29
Instagram: {$sInsta}
Facebook: {$sFace}
LinkedIn: {$sLinked}
TEXT;

    return send_html_email($toEmail, $subject, $html, $text);
}

function send_password_reset_email(string $toEmail, string $toName, string $token): bool
{
    $url = 'https://techsantos.com.br/redefinir-senha.php?token=' . rawurlencode($token);
    $nome = htmlspecialchars(explode(' ', trim($toName))[0] ?: 'Aluno', ENT_QUOTES);
    $safeUrl = htmlspecialchars($url, ENT_QUOTES);
    $subject = 'Redefinição de senha — Área do Aluno';
    $html = '<!doctype html><html><body style="margin:0;background:#f4f6f8;font-family:Arial,sans-serif;color:#15243b"><table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px"><table width="100%" style="max-width:600px;background:#fff;border-radius:12px;overflow:hidden"><tr><td style="background:#0f2440;color:#fff;padding:24px 32px"><strong>TECH SANTOS BR</strong></td></tr><tr><td style="padding:32px"><h1 style="font-size:24px">Olá, ' . $nome . '.</h1><p>Recebemos uma solicitação para redefinir a senha da sua Área do Aluno.</p><p style="margin:28px 0"><a href="' . $safeUrl . '" style="background:#75df4b;color:#10213a;text-decoration:none;font-weight:bold;padding:13px 20px;border-radius:8px">Criar nova senha</a></p><p>O link expira em 30 minutos e só pode ser usado uma vez. Se você não fez a solicitação, ignore este e-mail.</p></td></tr>' . email_footer_html() . '</table></td></tr></table></body></html>';
    $text = "Olá, {$toName}.\n\nCrie uma nova senha usando o link abaixo (válido por 30 minutos):\n{$url}\n\nSe você não fez a solicitação, ignore este e-mail.";
    return send_html_email($toEmail, $subject, $html, $text);
}

function send_student_reengagement_email(string $toEmail, string $toName, int $completedLessons, int $inactiveDays): bool
{
    $firstName = htmlspecialchars(explode(' ', trim($toName))[0] ?: 'Aluno', ENT_QUOTES);
    $completed = max(0, min(63, $completedLessons));
    $percent = (int)round($completed / 63 * 100);
    $subject = $completed ? 'Continue seu curso de Power BI de onde parou' : 'Seu primeiro resultado em Power BI está a 20 minutos';
    $html = '<!doctype html><html><body style="margin:0;background:#f4f6f8;font-family:Arial,sans-serif;color:#15243b"><table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px"><table width="100%" style="max-width:600px;background:#fff;border-radius:12px;overflow:hidden"><tr><td style="background:#0f2440;color:#fff;padding:24px 32px"><strong>TECH SANTOS BR</strong></td></tr><tr><td style="padding:32px"><h1 style="font-size:23px">Olá, ' . $firstName . '.</h1><p>Seu progresso está salvo: <strong>' . $completed . ' de 63 aulas (' . $percent . '%)</strong>.</p><p>Ao entrar, a área do aluno mostra exatamente a próxima aula ou avaliação recomendada. Você não precisa procurar onde parou.</p><p style="margin:28px 0"><a href="https://techsantos.com.br/aluno/" style="background:#75df4b;color:#10213a;text-decoration:none;font-weight:bold;padding:13px 20px;border-radius:8px">Retomar meu curso</a></p><p style="font-size:13px;color:#667085">Este lembrete corresponde à faixa de ' . $inactiveDays . ' dias de inatividade e não será repetido nesta faixa.</p></td></tr>' . email_footer_html() . '</table></td></tr></table></body></html>';
    $text = "Olá, {$toName}.\n\nSeu progresso está salvo: {$completed} de 63 aulas ({$percent}%).\nRetome exatamente de onde parou: https://techsantos.com.br/aluno/";
    return send_html_email($toEmail, $subject, $html, $text, OWNER_COPY_EMAIL);
}

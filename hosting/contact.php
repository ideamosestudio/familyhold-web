<?php
declare(strict_types=1);

header('Cache-Control: no-store');
$siteParent = dirname(__DIR__, 2);
if (basename($siteParent) === 'public_html') {
    $siteParent = dirname($siteParent);
}
$configFile = $siteParent . '/familyhold-contact.php';
$config = is_readable($configFile) ? require $configFile : [];
$ready = extension_loaded('curl') && is_array($config)
    && !empty($config['smtp_password']) && !empty($config['recaptcha_site_key'])
    && !empty($config['recaptcha_secret']);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$notice = '';
$name = $email = $message = '';

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

function captchaValid(string $secret, string $token): bool
{
    if ($token === '' || strlen($token) > 4096) {
        return false;
    }
    $curl = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => $secret, 'response' => $token]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
    ]);
    $body = curl_exec($curl);
    $result = is_string($body) ? json_decode($body, true) : null;
    return ($result['success'] ?? false) === true
        && in_array($result['hostname'] ?? '', ['www.familyhold.com.ar', 'familyhold.com.ar'], true);
}

function sendContact(array $config, string $name, string $email, string $message): bool
{
    $mailbox = 'consultas@familyhold.com.ar';
    $text = "Nombre: {$name}\nCorreo: {$email}\n\nConsulta:\n{$message}\n";
    $safeName = escape($name);
    $safeEmail = escape($email);
    $replyUrl = 'mailto:' . str_replace('%40', '@', rawurlencode($email));
    $safeMessage = nl2br(escape($message), false);
    $html = <<<HTML
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#edf0e7;color:#172d25;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#edf0e7">
  <tr><td align="center" style="padding:28px 12px">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#fcfaf3;border:1px solid #d2ddce;border-radius:20px">
      <tr><td style="padding:30px 26px;background:#123c32;color:#fcfaf3;border-radius:19px 19px 0 0">
        <p style="margin:0 0 12px;color:#e6d6a6;font-size:12px;font-weight:bold;letter-spacing:2px">FAMILY HOLD</p>
        <h1 style="margin:0;font:normal 34px/1.1 Georgia,serif">Nueva consulta</h1>
      </td></tr>
      <tr><td style="padding:26px">
        <p style="margin:0 0 5px;font-size:21px;line-height:1.3;font-weight:bold;overflow-wrap:anywhere">{$safeName}</p>
        <p style="margin:0 0 22px;font-size:15px;line-height:1.5;overflow-wrap:anywhere"><a href="{$replyUrl}" style="color:#245747">{$safeEmail}</a></p>
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#edf2e8;border-radius:12px;table-layout:fixed">
          <tr><td style="padding:18px">
            <h2 style="margin:0 0 9px;font-size:13px;letter-spacing:1px">MENSAJE</h2>
            <p style="margin:0;font-size:16px;line-height:1.6;overflow-wrap:anywhere;word-wrap:break-word">{$safeMessage}</p>
          </td></tr>
        </table>
        <p style="margin:22px 0 0;font-size:14px;line-height:1.5;color:#42594c">Usá «Responder» para contactar a quien escribió.</p>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
    $boundary = 'familyhold-' . bin2hex(random_bytes(18));
    $headers = [
        "From: Family Hold <{$mailbox}>",
        "To: <{$mailbox}>",
        "Reply-To: <{$email}>",
        'Subject: Nueva consulta desde Family Hold',
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@familyhold.com.ar>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $payload = implode("\r\n", $headers) . "\r\n\r\n";
    foreach (['text/plain' => $text, 'text/html' => $html] as $type => $body) {
        $payload .= "--{$boundary}\r\nContent-Type: {$type}; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body));
    }
    $payload .= "--{$boundary}--\r\n";
    $stream = fopen('php://temp', 'w+b');
    fwrite($stream, $payload);
    rewind($stream);
    try {
        $curl = curl_init('smtps://c1000262.ferozo.com:465');
        curl_setopt_array($curl, [
            CURLOPT_USERNAME => $mailbox,
            CURLOPT_PASSWORD => $config['smtp_password'],
            CURLOPT_MAIL_FROM => "<{$mailbox}>",
            CURLOPT_MAIL_RCPT => ["<{$mailbox}>"],
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $stream,
            CURLOPT_INFILESIZE => strlen($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
        ]);
        return curl_exec($curl) !== false;
    } finally {
        fclose($stream);
    }
}

if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

if ($ready && $method !== 'HEAD') {
    ini_set('session.use_strict_mode', '1');
    session_name('fh_contact');
    session_set_cookie_params(['path' => '/contacto/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    $ready = session_start();
}

if ($method === 'POST') {
    if (!$ready) {
        http_response_code(503);
    } elseif ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16000) {
        http_response_code(413);
        $notice = 'El mensaje es demasiado largo.';
    } else {
        $token = field('csrf');
        $issued = (int) ($_SESSION['issued'] ?? 0);
        $now = time();
        $name = field('name');
        $email = field('email');
        $message = field('message');
        $attempts = array_filter($_SESSION['attempts'] ?? [], static fn($time): bool => $time > $now - 900);
        if (count($attempts) >= 5) {
            http_response_code(429);
            $notice = 'Esperá unos minutos antes de volver a intentar.';
        } elseif ($token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)
            || $now - $issued < 2 || $now - $issued > 1800 || field('website') !== '') {
            http_response_code(400);
            $notice = 'Volvé a intentar desde este formulario.';
        } else {
            $attempts[] = $now;
            $_SESSION['attempts'] = $attempts;
            if ($name === '' || strlen($name) > 320 || preg_match('/[\x00-\x1F\x7F]/', $name)
                || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || $message === '' || strlen($message) > 6000
                || preg_match_all('~https?://|www\.~i', $message) > 3) {
                http_response_code(422);
                $notice = 'Revisá el nombre, el correo y el mensaje.';
            } elseif (!captchaValid($config['recaptcha_secret'], field('g-recaptcha-response'))) {
                http_response_code(422);
                $notice = 'No se pudo validar reCAPTCHA. Intentá nuevamente.';
            } elseif (!sendContact($config, $name, $email, $message)) {
                http_response_code(502);
                $notice = 'No pudimos enviar tu consulta. Tu mensaje sigue en el formulario. Completá el reCAPTCHA y volvé a intentar.';
            } else {
                $_SESSION['sent'] = true;
                header('Location: /contacto/#formulario', true, 303);
                exit;
            }
        }
    }
}

$sent = $ready && $method === 'GET' && !empty($_SESSION['sent']);
if ($ready && $method !== 'HEAD') {
    unset($_SESSION['sent']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['issued'] = time();
    $csrf = $_SESSION['csrf'];
    session_write_close();
}

ob_start();
if ($ready && $method !== 'HEAD') {
?>
    <?php if ($sent): ?>
    <h2 class="display" id="formulario-title">Tu consulta <em>fue enviada.</em></h2>
    <div class="contact-success" role="status">
      <span class="contact-success-mark" aria-hidden="true"></span>
      <div>
        <strong>Gracias por escribirnos</strong>
        <p>Te responderemos al correo que nos dejaste.</p>
      </div>
    </div>
    <p><a href="/contacto/#formulario">Enviar otra consulta</a></p>
    <?php else: ?>
    <h2 class="display" id="formulario-title">Contanos qué estás <em>buscando.</em></h2>
    <?php if ($notice !== ''): ?><p class="contact-form-notice contact-form-error" role="alert"><?= escape($notice) ?></p><?php endif; ?>
    <p>Dejanos un mensaje breve y un correo para responderte.</p>
    <form class="contact-form" action="/contacto/#formulario" method="post">
      <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
      <div hidden><label>Sitio web <input name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="contact-form-fields">
        <label>Nombre <input name="name" autocomplete="name" maxlength="80" value="<?= escape($name) ?>" required></label>
        <label>Correo electrónico <input type="email" name="email" autocomplete="email" maxlength="254" value="<?= escape($email) ?>" required></label>
      </div>
      <label>Mensaje <textarea name="message" rows="4" maxlength="1500" aria-describedby="contact-message-hint" required><?= escape($message) ?></textarea></label>
      <p class="contact-form-hint" id="contact-message-hint">Evitá incluir información clínica o datos sensibles.</p>
      <div class="contact-form-actions">
        <div class="contact-verification" role="group" aria-labelledby="contact-verification-title">
          <p class="contact-verification-title" id="contact-verification-title">Verificación antispam</p>
          <div class="g-recaptcha" data-sitekey="<?= escape($config['recaptcha_site_key']) ?>"></div>
        </div>
        <button class="btn" type="submit"><span data-submit-label>Enviar consulta</span> <span aria-hidden="true">↗</span></button>
      </div>
      <p class="contact-submit-status" role="status"></p>
    </form>
    <script>
      const form = document.querySelector('.contact-form');
      const captcha = form.querySelector('.g-recaptcha');
      if (captcha.closest('.contact-form-actions').clientWidth < 304) captcha.dataset.size = 'compact';
      const submitButton = form.querySelector('button[type="submit"]');
      const submitLabel = submitButton.querySelector('[data-submit-label]');
      const submitStatus = form.querySelector('.contact-submit-status');
      form.addEventListener('submit', event => {
        if (submitButton.disabled) {
          event.preventDefault();
          return;
        }
        submitStatus.textContent = 'Enviando tu consulta…';
        submitLabel.textContent = 'Enviando…';
        submitButton.disabled = true;
      });
      window.addEventListener('pageshow', () => {
        submitButton.disabled = false;
        submitLabel.textContent = 'Enviar consulta';
        submitStatus.textContent = '';
      });
    </script>
    <script src="https://www.google.com/recaptcha/api.js?hl=es-419" async defer></script>
    <?php endif; ?>
<?php
} elseif ($method === 'POST') {
    echo '<h2 class="display" id="formulario-title">Formulario <em>no disponible.</em></h2>'
        . '<p role="alert">Podés escribirnos por <a href="mailto:consultas@familyhold.com.ar">correo</a>.</p>';
}
$form = ob_get_clean();
$page = file_get_contents(__DIR__ . '/index.html');
echo $form === '' ? $page : preg_replace_callback(
    '/<!-- contact-form:start -->.*?<!-- contact-form:end -->/s',
    static fn(): string => $form,
    $page,
    1
);

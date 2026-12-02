<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

date_default_timezone_set(APP_TIMEZONE);

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

$__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
    session_name('corrida_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $__https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

require __DIR__ . '/functions.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/pix.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/qrcode.php';
require __DIR__ . '/comprovante.php';
require __DIR__ . '/email.php';
require __DIR__ . '/migrar.php';

/*
 * Erros inesperados: em vez da tela "HTTP ERROR 500", mostra uma página
 * explicando o problema. Detalhes técnicos aparecem só para a equipe
 * logada no painel (ou com APP_DEBUG ligado) e sempre vão para o log.
 */
set_exception_handler(function (Throwable $ex): void {
    error_log('[corrida] ' . $ex->getMessage() . ' em ' . $ex->getFile() . ':' . $ex->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    $detalhe = (APP_DEBUG || !empty($_SESSION['staff_id']) || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/'))
        ? '<pre style="white-space:pre-wrap;background:#f6f9fc;border:1px solid #dbe5f2;padding:12px;border-radius:8px;font-size:13px">'
          . htmlspecialchars($ex->getMessage() . "\n" . basename($ex->getFile()) . ':' . $ex->getLine(), ENT_QUOTES, 'UTF-8') . '</pre>'
        : '';
    $dica = ($ex instanceof PDOException)
        ? '<p>Parece um problema com o banco de dados. Confira os dados em <b>app/config.php</b> e se o banco foi importado.</p>'
        : '';
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Erro</title></head>'
       . '<body style="font-family:system-ui,sans-serif;background:#fbfcfe;color:#14223a;padding:40px 20px"><div style="max-width:640px;margin:auto;background:#fff;border:1px solid #e3e9f2;border-top:4px solid #c6ae72;border-radius:12px;padding:28px">'
       . '<h1 style="color:#0a4787;margin-top:0;font-size:1.5rem">Ops! Algo deu errado.</h1>'
       . '<p>Não foi possível carregar esta página agora. Tente novamente em instantes.</p>' . $dica . $detalhe
       . '<p><a href="javascript:history.back()" style="color:#0a4787">← Voltar</a></p></div></body></html>';
});

migrar_banco();

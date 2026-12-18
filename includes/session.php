<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/security.php';

if (ob_get_level() === 0) {
    // Keep existing /Ahmad references compatible while emitting URLs for the detected install path.
    ob_start(static function (string $response): string {
        $legacyPrefix = '/Ahmad/';
        $currentPrefix = APP_BASE_PATH === '' ? '/' : rtrim(APP_BASE_PATH, '/') . '/';
        return APP_BASE_PATH === '/Ahmad' ? $response : str_replace($legacyPrefix, $currentPrefix, $response);
    });
}

ini_set('log_errors', '1');
ini_set('display_errors', APP_DEBUG ? '1' : '0');
set_exception_handler(static function (Throwable $error): void {
    error_log(sprintf('Uncaught %s at %s:%d', get_class($error), $error->getFile(), $error->getLine()));
    http_response_code(500);
    if (APP_DEBUG) {
        echo htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8');
        return;
    }
    echo 'A server error occurred. Check the PHP error log for details.';
});

$requestIsHttps = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off' && $_SERVER['HTTPS'] !== '';
$appUrlParts = parse_url(APP_BASE_URL);
$appUsesHttps = strtolower((string) ($appUrlParts['scheme'] ?? 'http')) === 'https';

if ($appUsesHttps && !$requestIsHttps) {
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if (!str_starts_with($requestUri, '/') || str_contains($requestUri, "\r") || str_contains($requestUri, "\n")) {
        $requestUri = '/';
    }
    if (APP_BASE_PATH !== '/Ahmad' && ($requestUri === '/Ahmad' || str_starts_with($requestUri, '/Ahmad/'))) {
        $requestUri = substr($requestUri, strlen('/Ahmad')) ?: '/';
    }
    header('Location: ' . APP_BASE_URL . $requestUri, true, 308);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('Cache-Control: no-store, private');
if ($requestIsHttps) {
    header('Strict-Transport-Security: max-age=15552000');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    $cookiePath = (string) ($appUrlParts['path'] ?? '/');
    $cookiePath = $cookiePath === '' ? '/' : rtrim($cookiePath, '/') . '/';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'secure' => $appUsesHttps || $requestIsHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/environment.php';

$projectRoot = realpath(dirname(__DIR__));
$documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$detectedBasePath = null;
if ($projectRoot !== false && $documentRoot !== false) {
    $normalizedProjectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
    $normalizedDocumentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
    if ($normalizedProjectRoot === $normalizedDocumentRoot) {
        $detectedBasePath = '';
    } elseif (str_starts_with($normalizedProjectRoot, $normalizedDocumentRoot . '/')) {
        $detectedBasePath = '/' . substr($normalizedProjectRoot, strlen($normalizedDocumentRoot) + 1);
    }
}

$configuredBasePath = getenv('APP_BASE_PATH');
$basePath = $configuredBasePath !== false
    ? '/' . trim(str_replace('\\', '/', $configuredBasePath), '/')
    : ($detectedBasePath ?? '/Ahmad');
if ($basePath === '/') {
    $basePath = '';
}

$configuredBaseUrl = getenv('APP_BASE_URL');
if ($configuredBaseUrl !== false && $configuredBaseUrl !== '') {
    $baseUrlParts = parse_url($configuredBaseUrl);
    if (!is_array($baseUrlParts) || !in_array(strtolower((string) ($baseUrlParts['scheme'] ?? '')), ['http', 'https'], true) || empty($baseUrlParts['host'])) {
        throw new RuntimeException('APP_BASE_URL must be an absolute http or https URL.');
    }
    $baseUrlOrigin = strtolower((string) $baseUrlParts['scheme']) . '://' . $baseUrlParts['host']
        . (isset($baseUrlParts['port']) ? ':' . (int) $baseUrlParts['port'] : '');
} else {
    $requestIsHttps = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off' && $_SERVER['HTTPS'] !== '';
    $scheme = $requestIsHttps || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443 ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    if (!preg_match('/\A[a-z0-9.\-\[\]:]+\z/i', $host)) {
        $host = 'localhost';
    }
    $baseUrlOrigin = $scheme . '://' . $host;
}

define('APP_BASE_PATH', $basePath);
define('APP_BASE_URL', rtrim($baseUrlOrigin . $basePath, '/'));
define('APP_DEBUG', filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL));

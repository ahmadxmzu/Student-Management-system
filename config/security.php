<?php
declare(strict_types=1);

$configuredBaseUrl = getenv('APP_BASE_URL') ?: 'http://localhost/Ahmad';
$baseUrlParts = parse_url($configuredBaseUrl);
if (!is_array($baseUrlParts) || !in_array(strtolower((string) ($baseUrlParts['scheme'] ?? '')), ['http', 'https'], true) || empty($baseUrlParts['host'])) {
    throw new RuntimeException('APP_BASE_URL must be an absolute http or https URL.');
}

define('APP_BASE_URL', rtrim($configuredBaseUrl, '/'));
define('APP_DEBUG', filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL));

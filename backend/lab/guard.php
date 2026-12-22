<?php
declare(strict_types=1);
function airLabAuthorized(): bool {
    return (strtolower((string)($_SERVER['HTTPS'] ?? '')) === 'on' || (string)($_SERVER['SERVER_PORT'] ?? '') === '443')
        && strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) === 'air-staging.suavetaps.xyz'
        && strtolower((string)($_SERVER['AUTH_TYPE'] ?? '')) === 'basic'
        && isset($_SERVER['REMOTE_USER']) && $_SERVER['REMOTE_USER'] !== '';
}

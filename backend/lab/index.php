<?php
declare(strict_types=1);
require __DIR__.'/guard.php';
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (!airLabAuthorized()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Air private staging lab requires verified server directory protection.');
}
$source=dirname(__DIR__).'/index.html';
if (!is_file($source)) { http_response_code(503); exit('Air preview not installed.'); }
$html=file_get_contents($source);
if ($html===false || !str_contains($html,'</body>')) { http_response_code(503); exit('Air preview unavailable.'); }
header('Content-Type: text/html; charset=utf-8');
echo str_replace('</body>','<script src="/air-lab/lab.js" defer></script></body>',$html);

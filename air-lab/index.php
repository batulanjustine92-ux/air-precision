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
$css='<style id="air-private-lab-style">
[data-screen="order"] > :not([data-air-server-panel]),[data-screen="services"] > :not([data-air-server-panel]),[data-screen="orders"] > :not([data-air-server-panel]),[data-screen="analytics"] > :not([data-air-server-panel]),[data-screen="support"] > :not([data-air-server-panel]),[data-screen="bulk"] > :not([data-air-server-panel]),[data-screen="wallet"] > :not([data-air-server-panel]),[data-screen="admin"] > :not([data-air-server-panel]),[data-screen="notifications"] > :not([data-air-server-panel]),#metrics{display:none!important}
[data-air-server-panel]{width:100%;min-width:0}
#accountModule .account-tabs,#accountModule .account-content,#accountModule .account-edit{display:none!important}
[data-air-server-panel] label{display:grid;gap:6px;margin:10px 0}
[data-air-server-panel] h3{margin-block:6px 10px}
[data-air-server-panel] button{margin-block:3px}
@media(max-width:550px){[data-air-server-panel] .air-lab-actions{gap:8px}}
@media(prefers-reduced-motion:reduce){[data-air-server-panel] *{scroll-behavior:auto!important}}

[data-air-server-panel] .account-card{margin:12px 0}
[data-air-server-panel] .air-lab-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px}
[data-air-server-panel] .air-lab-actions a{display:inline-flex;align-items:center}
</style>';
$version=substr((string)hash_file('sha256',__DIR__.'/lab.js'),0,16);
$routes='<script id="air-lab-route-aliases">(()=>{const aliases={"#/admin":"#/staff","#/order":"#/new-order","#/wallet":"#/addfunds","#/support":"#/tickets","#/bulk":"#/massorder"};const normalize=()=>{if(aliases[location.hash])history.replaceState(history.state,"",aliases[location.hash]);};normalize();window.addEventListener("hashchange",normalize,true);window.addEventListener("popstate",normalize,true);})();</script>';
$html=str_replace('</head>',$css.$routes.'</head>',$html);
echo str_replace('</body>','<script src="/air-lab/lab.js?v='.$version.'" defer></script></body>',$html);

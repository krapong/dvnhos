<?php
declare(strict_types=1);
header('Cache-Control: no-store');
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if (!in_array($remote,['127.0.0.1','::1'],true) || !preg_match('/^(127\.0\.0\.1|localhost):8097$/D',$host)) {
    http_response_code(403); exit('Local access only');
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !in_array($origin,['http://127.0.0.1:8097','http://localhost:8097'],true)) {
    http_response_code(403); exit('Origin denied');
}
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') { http_response_code(403); exit('Cross-site request denied'); }
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
header('X-Content-Type-Options: nosniff');
// no-referrer can turn same-origin form POST Origins into "null" in browsers.
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
if (in_array($path,['/live-lab-sync.js','/auth-ui.js','/users.js','/workflow.js','/auth-ui.css'],true)) { header('Content-Type: '.(str_ends_with($path,'.css')?'text/css':'text/javascript').'; charset=utf-8'); readfile(__DIR__.$path); return true; }
if (!in_array($path,['/','/index.php','/login','/logout','/change-password','/api/labs','/api/deceased','/api/auth/me','/api/auth/touch','/api/users','/api/workflow','/api/workflow/history','/api/workflow/status','/api/workflow/sessions','/api/workflow/void-session','/api/workflow/plans'],true)&&!preg_match('~^/api/users/[1-9][0-9]*(/reset-password)?$~D',$path)) { http_response_code(404); exit('Not found'); }
require __DIR__.'/index.php';
return true;

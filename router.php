<?php
// Local dev router for `php -S` (the built-in server ignores .htaccess).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(data|inc|tools)(/|$)#', $path) || $path === '/router.php') {
    http_response_code(403);
    exit('Forbidden');
}
return false;

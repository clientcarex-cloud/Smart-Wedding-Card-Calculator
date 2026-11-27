<?php
// Local dev router for `php -S` (the built-in server ignores .htaccess). Mirrors .htaccess:
// private folders blocked, /page.php and /index redirect to clean URLs, /page serves page.php.
$uri  = $_SERVER['REQUEST_URI'];
$path = parse_url($uri, PHP_URL_PATH);
$qs   = parse_url($uri, PHP_URL_QUERY);
$qs   = $qs !== null && $qs !== '' ? "?$qs" : '';
if (preg_match('#^/(data|inc|tools)(/|$)#', $path) || $path === '/router.php') {
    http_response_code(403);
    exit('Forbidden');
}
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (preg_match('#^(/.+?)/+$#', $path, $m) && !is_dir(__DIR__ . $path)) { header("Location: {$m[1]}$qs", true, 301); exit; }
    if (preg_match('#^(.*/)index(\.php)?$#', $path, $m)) { header("Location: {$m[1]}$qs", true, 301); exit; }
    if (preg_match('#^(.+)\.php$#', $path, $m) && !in_array($m[1], ['/api', '/media'], true) && is_file(__DIR__ . $path)) {
        header("Location: {$m[1]}$qs", true, 301); exit;
    }
}
$file = __DIR__ . $path . '.php';
if ($path !== '/' && !str_contains($path, '..') && is_file($file)) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $path . '.php';
    $_SERVER['SCRIPT_FILENAME'] = $file;
    chdir(__DIR__);
    require $file;
    return true;
}
return false;

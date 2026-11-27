<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

/* Serves card images uploaded by admins (stored outside the app folder). */
$f = (string)($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $f, $m) || !is_file($path = upload_dir() . '/' . $f)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable');
header('Content-Length: ' . filesize($path));
readfile($path);

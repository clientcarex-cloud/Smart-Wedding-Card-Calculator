<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_SESSION['view_as_admin'])) redirect('admin.php?a=exit_view');   // leave "view as", stay admin
    $_SESSION = [];
    session_destroy();
}
redirect('index.php');

<?php
declare(strict_types=1);

function page_head(string $title, string $bodyClass = ''): void
{ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#7a1f3d">
  <title><?= e($title) ?></title>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>💌</text></svg>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=10">
</head>
<body class="<?= e($bodyClass) ?>">
<?php }

function page_foot(): void
{ ?>
<script src="assets/app.js?v=2"></script>
</body>
</html>
<?php }

function flash_html(): string
{
    $f = take_flash();
    if (!$f) return '';
    $icon = $f['type'] === 'ok' ? '✅' : '⚠️';
    return '<div class="toast toast-' . e($f['type']) . '" role="status"><span>' . $icon . '</span> ' . e($f['msg']) . '</div>';
}

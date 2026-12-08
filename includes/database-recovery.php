<?php
require_once __DIR__ . '/page-paths.php';
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$label = static fn(string $text): string => $escape(t($text));
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$assets = $escape(mypark_site_base() . 'assets/');
$failedPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$query = http_build_query($_GET);
$retryUrl = './' . rawurlencode(basename($script)) . ($query === '' ? '' : '?' . $query);
?>
<!doctype html>
<html lang="<?= $escape(current_language()) ?>" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $label('Service temporarily unavailable') ?> - MyPark</title>
  <link rel="stylesheet" href="<?= $assets ?>css/style.css">
  <link rel="stylesheet" href="<?= $assets ?>css/glass.css">
</head>
<body class="database-recovery">
  <main class="database-recovery-content">
    <p class="database-recovery-meta">
      <strong>MyPark Sabah</strong>
      <span><?= $label('Connection error') ?></span>
    </p>
    <h1><?= $label('Service temporarily unavailable') ?></h1>
    <p class="database-recovery-message"><?= $label('MyPark could not connect to its records. Please wait a moment, then try again.') ?></p>
    <?php if ($failedPost): ?>
      <p class="database-recovery-message"><?= $label('Return to the page and check your last action before submitting again.') ?></p>
    <?php endif; ?>
    <a class="btn" href="<?= $escape($retryUrl) ?>"><?= $label($failedPost ? 'Return to page' : 'Try again') ?></a>
    <?php if (!$failedPost && in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'], true)): ?>
      <p class="database-recovery-hint"><?= $label('Running MyPark locally? Check that MySQL is running in XAMPP.') ?></p>
    <?php endif; ?>
  </main>
</body>
</html>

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
<html lang="<?= $escape(current_language()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $label('MyPark is temporarily unavailable') ?></title>
  <script src="<?= $assets ?>js/theme.js"></script>
  <link rel="stylesheet" href="<?= $assets ?>css/style.css">
  <link rel="stylesheet" href="<?= $assets ?>css/glass.css">
</head>
<body class="database-recovery">
  <main class="card database-recovery-card">
    <p class="database-recovery-brand">MyPark Sabah</p>
    <p class="database-recovery-label"><?= $label('Connection error') ?></p>
    <h1><?= $label('MyPark is temporarily unavailable') ?></h1>
    <p><?= $escape($message) ?></p>
    <?php if ($failedPost): ?>
      <p><?= $label('Return to the page and check your last action before submitting again.') ?></p>
    <?php elseif (in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'], true)): ?>
      <p><?= $label('If you are running MyPark locally, check that its database is running.') ?></p>
    <?php endif; ?>
    <a class="btn" href="<?= $escape($retryUrl) ?>"><?= $label($failedPost ? 'Return to page' : 'Try again') ?></a>
  </main>
</body>
</html>

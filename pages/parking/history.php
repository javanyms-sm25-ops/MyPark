<?php
require_once dirname(__DIR__, 2) . '/includes/page-paths.php';

// Keep bookmarks and forms from the retired History page usable.
header('Location: ' . mypark_page_url('pages/payments/receipts.php?type=parking#parking-sessions'), true, 308);
exit;

<?php
require_once dirname(__DIR__, 2) . '/includes/page-paths.php';

// Keep old links and form submissions working after the filename change.
$query = http_build_query($_GET, '', '&', PHP_QUERY_RFC3986);
header('Location: ' . mypark_page_url('pages/parking/parking-details.php' . ($query === '' ? '' : '?' . $query)), true, 308);
exit;

<?php
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/receipt-data.php';
require_login();

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
if (me()['role'] === 'staff') {
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Location: profile.php', true, 303);
        exit;
    }
    http_response_code(403);
    exit(te('Personal receipts are unavailable to staff accounts.'));
}
$manageReceipts = in_array(me()['role'], ['admin', 'superadmin'], true);
if ($manageReceipts && !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit(te('Invalid request.'));
}
$pageTitle = $manageReceipts ? 'Receipt' : 'Digital receipts';

[$firstDay, $today] = receipt_window();
$minDate = $firstDay->format('Y-m-d');
$maxDate = $today->format('Y-m-d');
$startInput = $_GET['start'] ?? $minDate;
$endInput = $_GET['end'] ?? $maxDate;
$datesApplied = isset($_GET['start']) || isset($_GET['end']);
$start = is_string($startInput) ? receipt_date($startInput) : null;
$end = is_string($endInput) ? receipt_date($endInput) : null;
$category = $_GET['type'] ?? 'all';
$filterError = '';

if (!$start || !$end || $start < $firstDay || $end > $today || $start > $end) {
    $start = $firstDay;
    $end = $today;
    $filterError = 'Choose a start and end date within the past 30 days. The full 30-day range is shown below.';
}
if (!is_string($category) || !array_key_exists($category, ['all' => 'All receipts'] + RECEIPT_TYPES)) {
    $category = 'all';
}
$filters = ['type' => $category, 'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];
$dateQuery = $datesApplied ? ['start' => $filters['start'], 'end' => $filters['end']] : [];
$listUrl = 'receipts.php?' . http_build_query(['type' => $category] + $dateQuery);
$userId = me()['id'];
$driverNames = $manageReceipts ? array_column(array_filter(MyParkData::$records['users'],
    static fn(array $account): bool => $account['role'] === 'user'), 'name', 'id') : [];
$showDetails = isset($_GET['id']);
$showParking = !$manageReceipts && !$showDetails && $category === 'parking';
$showParkingActions = !$manageReceipts && !$showDetails && in_array($category, ['all', 'parking'], true);
$requestedPage = $manageReceipts ? max(1, (int)filter_var($_GET['page'] ?? null, FILTER_VALIDATE_INT)) : 1;
$parkingFilters = array_filter(ajax_table_query(), static fn(string $key): bool => str_starts_with($key, 'parking-sessions_'), ARRAY_FILTER_USE_KEY);
$parkingListUrl = $listUrl . ($category === 'parking' && $parkingFilters ? '&' . http_build_query($parkingFilters) : '');
$parkingUrl = $parkingListUrl . ($showParking ? '#parking-sessions' : '#receipt-results-title');
$bayError = '';
$from = $start->getTimestamp();
$until = $end->modify('+1 day')->getTimestamp();
if ($showParkingActions) require_once __DIR__ . '/includes/parking-booking.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if (!$showParkingActions || !in_array($action, ['cancel', 'change_parking_bay'], true)) {
        http_response_code(400);
        exit(te('Invalid request.'));
    }

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    try {
        if ($id === false) throw new RuntimeException('Booking not found.', 404);
        if ($action === 'cancel') {
            cancel_booking($id, $userId);
            flash(['message' => 'Booking cancelled.', 'type' => 'success']);
        } else {
            change_parking_bay(me(), $id, $_POST['bay_type'] ?? '');
            flash('Parking bay type updated.');
        }
        header('Location: ' . $parkingUrl, true, 303);
        exit;
    } catch (RuntimeException $error) {
        $bayError = $error->getMessage();
        http_response_code($error->getCode());
    }
}

receipt_sync();
$receipts = [];
$receipt = null;
$driverId = null;

if ($showDetails) {
    if ($manageReceipts) {
        $driverId = filter_var($_GET['driver'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($driverId !== false && isset($driverNames[$driverId])) $receipt = receipt_for_owner($driverId, $_GET['id']);
    } else {
        $receipt = receipt_for_owner($userId, $_GET['id']);
    }
    if (!$receipt) http_response_code(404);
} else {
    $matches = static fn(array $item): bool =>
        $item['at'] >= $from
        && $item['at'] < $until
        && ($category === 'all' || $item['type'] === $category);
    if ($manageReceipts) {
        foreach (array_keys($driverNames) as $ownerId) {
            foreach (MyParkData::$records['receipts'][$ownerId] ?? [] as $item) {
                if ($matches($item)) $receipts[] = $item + ['driver_id' => $ownerId];
            }
        }
    } else {
        $receipts = array_filter(MyParkData::$records['receipts'][$userId] ?? [], $matches);
    }
    usort($receipts, static fn($a, $b) => $b['at'] <=> $a['at']);
}
$receiptPage = $manageReceipts ? ajax_table_page($receipts, $requestedPage, 25) : null;
$receiptCount = $receiptPage['total'] ?? count($receipts);
$returnPage = $showDetails ? $requestedPage : ($receiptPage['page'] ?? 1);
if ($returnPage > 1) $parkingListUrl .= '&page=' . $returnPage;
$parkingRows = $showParking ? receipt_parking_rows($userId, $receipts, $datesApplied ? $from : null, $until) : [];
$bookingsByReceipt = $showParkingActions && !$showParking
    ? array_column(array_filter(MyParkData::$records['bookings'], static fn($booking) =>
        $booking['user_id'] === $userId && isset($booking['receipt_id'])), null, 'receipt_id')
    : [];
$pageFragment = $_SERVER['REQUEST_METHOD'] === 'GET' && ajax_table_fragment() === null
    && ($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') === 'receipts';
if ($pageFragment) header('X-MyPark-Page: receipts');
else head($pageTitle);
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/receipts.css?v=<?= filemtime(__DIR__ . '/assets/css/receipts.css') ?>">
<?php require __DIR__ . '/includes/page-navigation-status.php'; ?>
<?php endif; ?>
<div class="receipts-page" data-ajax-page="receipts">
  <?php if ($showParkingActions && isset($_GET['cancel_session']) && ajax_table_fragment() === null) {
      $cancelReturn = $parkingUrl;
      require __DIR__ . '/includes/parking-cancellation-review.php';
  } ?>
  <?php if (!$showDetails): ?>
    <div class="receipts-hero">
      <h1><?= te($pageTitle) ?></h1>
      <?php if ($manageReceipts): ?><p><?= te('View receipts from all drivers.') ?></p><?php endif; ?>
      <p><?= te('Receipts are available for the last {days} days, including today. Save a PDF if you need a copy for later.', [
          'days' => RECEIPT_WINDOW_DAYS,
      ]) ?></p>
    </div>

    <div data-table-filter-navigation>
      <nav class="receipts-categories" aria-label="Receipt categories">
        <?php foreach (['all' => 'All receipts'] + RECEIPT_TYPES as $key => $label): ?>
          <a data-table-filter-link href="receipts.php?<?= e(http_build_query(['type' => $key] + $dateQuery)) ?>" <?= $key === $category ? 'aria-current="page"' : '' ?>><?= te($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <p class="table-filter-status muted" data-table-filter-status role="status" hidden><?= te('Refreshing records…') ?></p>
    </div>

    <form class="card receipts-filter" method="get" action="receipts.php" aria-labelledby="receipts-filter-title" data-date-range data-table-filter-navigation>
      <h2 id="receipts-filter-title"><?= te('Filter by date') ?></h2>
      <p id="receipts-date-help"><?= te('Choose dates from {start} to {end} (Malaysia time).', [
          'start' => $firstDay->format('j M Y'), 'end' => $today->format('j M Y'),
      ]) ?></p>
      <input type="hidden" name="type" value="<?= e($category) ?>">
      <div class="receipts-filter-fields">
        <?php foreach (['start' => 'Start date', 'end' => 'End date'] as $field => $label): ?>
          <div>
            <label for="receipt-<?= e($field) ?>"><?= te($label) ?></label>
            <input type="date" id="receipt-<?= e($field) ?>" name="<?= e($field) ?>" min="<?= e($minDate) ?>" max="<?= e($maxDate) ?>"
              value="<?= e($filters[$field]) ?>" aria-describedby="receipts-date-help" data-date-range-<?= e($field) ?> required>
          </div>
        <?php endforeach; ?>
        <button type="submit" data-date-range-submit><?= te('Apply dates') ?></button>
        <a class="receipts-link" data-table-filter-link href="receipts.php?type=<?= e($category) ?>"><?= te('Reset dates') ?></a>
      </div>
      <p class="table-filter-status muted" data-table-filter-status role="status" hidden><?= te('Refreshing records…') ?></p>
      <?php if ($filterError): ?><p class="error" role="alert"><?= te($filterError) ?></p><?php endif; ?>
    </form>

    <?php if ($showParking): ?>
      <?php require __DIR__ . '/includes/parking-receipts.php'; ?>
    <?php else: ?>
      <section aria-labelledby="receipt-results-title"<?= $manageReceipts ? ' data-page-result' : '' ?>>
        <h2 id="receipt-results-title"><?= te($receiptCount === 1 ? '{count} receipt found' : '{count} receipts found', ['count' => $receiptCount]) ?></h2>
        <?php if ($bayError): ?>
          <p class="booking-error" role="alert">
            <?= te($bayError) ?>
            <?php if ($bayError === OKU_APPROVAL_REQUIRED): ?><a href="oku-verification.php"><?= te('OKU Parking Verification') ?></a><?php endif; ?>
          </p>
        <?php endif; ?>
        <?php if (!$receipts): ?>
          <div class="card">
            <h3><?= te('No receipts for these dates') ?></h3>
            <p><?= te('Try a different date range or choose All receipts to see every transaction type.') ?></p>
          </div>
        <?php endif; ?>

        <ul class="receipt-list">
          <?php foreach ($receiptPage['rows'] ?? $receipts as $item): ?>
            <?php
            $booking = $bookingsByReceipt[$item['id']] ?? null;
            $at = $item['at'];
            require __DIR__ . '/includes/receipt-card.php';
            ?>
          <?php endforeach; ?>
        </ul>
        <?php if ($receiptPage && $receiptPage['pages'] > 1) pagination_nav($receiptPage['page'], $receiptPage['pages'],
            static fn(int $page): string => $listUrl . '&page=' . $page . '#receipt-results-title'); ?>
      </section>
    <?php endif; ?>
  <?php elseif (!$receipt): ?>
    <section class="card">
      <h1><?= te('Receipt unavailable') ?></h1>
      <p><?= te($manageReceipts ? 'Only driver receipts from the past 30 days are available.'
          : 'Only receipts from your account and from the past 30 days are available.') ?></p>
      <a class="btn" href="<?= e($parkingListUrl) ?>"><?= te('Back to receipts') ?></a>
    </section>
  <?php else: ?>
    <a class="receipts-link receipt-back" href="<?= e($parkingListUrl) ?>"><?= te('Back to receipts') ?></a>
    <article class="card receipt-detail" aria-labelledby="receipt-title">
      <p class="receipt-brand">MyPark Sabah</p>
      <h1 id="receipt-title"><?= te(receipt_title($receipt)) ?></h1>
      <dl class="receipt-details">
        <?php if ($manageReceipts): ?><div><dt><?= te('Driver') ?></dt><dd><?= e($driverNames[$driverId]) ?></dd></div><?php endif; ?>
        <div><dt><?= te('Receipt number') ?></dt><dd><?= e($receipt['number']) ?></dd></div>
        <div><dt><?= te('Date (Malaysia time)') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $receipt['at'])) ?>"><?= e(receipt_time($receipt['at'])) ?></time></dd></div>
        <?php foreach ($receipt['details'] as $label => $value): ?>
          <?php if ($label === 'Payment method') $value = match ($value) {
              'MyPark demo wallet' => 'MyPark wallet',
              'Demo credit or debit card' => 'Simulated credit or debit card',
              default => $value,
          }; ?>
          <div><dt><?= te($label) ?></dt><dd><?= in_array($label, ['Payment method', 'Duration', 'Parking bay type'], true) ? te($value) : e($value) ?></dd></div>
        <?php endforeach; ?>
        <div class="receipt-total"><dt><?= te(receipt_amount_label($receipt)) ?></dt><dd><?= e(receipt_money($receipt['amount_cents'])) ?></dd></div>
      </dl>
      <p><?= te(receipt_payment_note($receipt)) ?></p>
      <div class="receipt-actions">
        <p><?= te('Available through {date} (Malaysia time).', [
            'date' => receipt_available_through($receipt['at'])->format('j M Y'),
        ]) ?></p>
        <button type="button" onclick="window.print()"><?= te('Print or save as PDF') ?></button>
      </div>
    </article>
  <?php endif; ?>
</div>
<?php if ($pageFragment) exit; ?>
<?php require __DIR__ . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/page-navigation.js?v=<?= filemtime(__DIR__ . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(false); ?>

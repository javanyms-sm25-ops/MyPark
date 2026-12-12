<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/receipt-data.php';
require_login();

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
if (me()['role'] === 'staff') {
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Location: ' . mypark_page_url('pages/account/profile.php'), true, 303);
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

$userId = me()['id'];
$driverNames = $manageReceipts ? array_column(array_filter(MyParkData::$records['users'],
    static fn(array $account): bool => $account['role'] === 'driver'), 'name', 'id') : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') check_csrf();
receipt_sync();
$today = new DateTimeImmutable('today');
$firstDay = receipt_history_start($today, $manageReceipts ? array_keys($driverNames) : [$userId]);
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
    $filterError = 'Choose a valid start and end date. The full available range is shown below.';
}
if (!is_string($category) || !array_key_exists($category, ['all' => 'All receipts'] + RECEIPT_TYPES)) {
    $category = 'all';
}
$filters = ['type' => $category, 'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];
$dateQuery = $datesApplied ? ['start' => $filters['start'], 'end' => $filters['end']] : [];
$listUrl = 'pages/payments/receipts.php?' . http_build_query(['type' => $category] + $dateQuery);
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
if ($showParkingActions) require_once dirname(__DIR__, 2) . '/includes/parking-booking.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!$showParkingActions || !in_array($action, ['cancel', 'change_parking_bay'], true)) {
        http_response_code(400);
        exit(te('Invalid request.'));
    }

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    try {
        if ($id === false) throw new RuntimeException('Booking not found.', 404);
        if ($action === 'cancel') {
            cancel_booking($id, $userId, $_POST['cancel_reason'] ?? '', $_POST['cancel_other_reason'] ?? '',
                confirmWithoutRefund: ($_POST['confirm_no_refund'] ?? '') === '1');
        } else {
            change_parking_bay(me(), $id, $_POST['bay_type'] ?? '');
            flash('Parking bay type updated.');
        }
        header('Location: ' . mypark_page_url($parkingUrl), true, 303);
        exit;
    } catch (RuntimeException $error) {
        $bayError = $error->getMessage();
        http_response_code($error->getCode());
    }
}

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
if ($receipt !== null && ($_GET['print'] ?? '') === '1') {
    require_once dirname(__DIR__, 2) . '/includes/receipt-print.php';
    $document = receipt_pdf_bytes($receipt, $manageReceipts ? $driverNames[$driverId] : null);
    $filename = 'mypark-receipt-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $receipt['number']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($document));
    header('X-Content-Type-Options: nosniff');
    echo $document;
    exit;
}
if ($pageFragment) header('X-MyPark-Page: receipts');
else head($pageTitle);
?>
<?php if (!$pageFragment): ?>
<link rel="stylesheet" href="assets/css/receipts.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/receipts.css') ?>">
<?php require dirname(__DIR__, 2) . '/includes/page-navigation-status.php'; ?>
<?php endif; ?>
<div class="receipts-page" data-ajax-page="receipts">
  <?php if ($showDetails && $receipt): ?>
    <style media="print">
      /* Chromium uses the default page margins for its automatic URL footer. */
      @page { size: A4; margin: 0; }
    </style>
  <?php endif; ?>
  <?php if ($showParkingActions && isset($_GET['cancel_session']) && ajax_table_fragment() === null) {
      $cancelReturn = $parkingUrl;
      require dirname(__DIR__, 2) . '/includes/parking-cancellation-review.php';
  } ?>
  <?php if (!$showDetails): ?>
    <div class="receipts-hero">
      <h1><?= te($pageTitle) ?></h1>
      <?php if ($manageReceipts): ?><p><?= te('View receipts from all drivers.') ?></p><?php endif; ?>
      <p><?= te('Browse your receipt history by date. You can print or save individual receipts as PDFs.') ?></p>
    </div>

    <div data-table-filter-navigation>
      <nav class="receipts-categories" aria-label="Receipt categories">
        <?php foreach (['all' => 'All receipts'] + RECEIPT_TYPES as $key => $label): ?>
          <a data-table-filter-link href="pages/payments/receipts.php?<?= e(http_build_query(['type' => $key] + $dateQuery)) ?>" <?= $key === $category ? 'aria-current="page"' : '' ?>><?= te($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <p class="table-filter-status muted" data-table-filter-status role="status" hidden><?= te('Refreshing records…') ?></p>
    </div>

    <form class="card receipts-filter" method="get" action="pages/payments/receipts.php" aria-labelledby="receipts-filter-title" data-date-range data-table-filter-navigation>
      <span class="receipts-filter-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/></svg></span>
      <h2 id="receipts-filter-title"><?= te('Filter by date') ?></h2>
      <p id="receipts-date-help"><?= te('Choose dates from {start} to {end} (Malaysia time).', [
          'start' => $firstDay->format('j M Y'), 'end' => $today->format('j M Y'),
      ]) ?></p>
      <input type="hidden" name="type" value="<?= e($category) ?>">
      <div class="receipts-filter-fields">
        <?php foreach (['start' => 'Start date', 'end' => 'End date'] as $field => $label): ?>
          <?php if ($field === 'end'): ?><span class="receipts-date-arrow" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-6-6 6 6-6 6"/></svg></span><?php endif; ?>
          <div>
            <label for="receipt-<?= e($field) ?>"><?= te($label) ?></label>
            <input type="date" id="receipt-<?= e($field) ?>" name="<?= e($field) ?>" min="<?= e($minDate) ?>" max="<?= e($maxDate) ?>"
              value="<?= e($filters[$field]) ?>" aria-describedby="receipts-date-help" data-date-range-<?= e($field) ?> required>
          </div>
        <?php endforeach; ?>
        <button type="submit" data-date-range-submit><?= te('Apply dates') ?></button>
        <a class="receipts-link receipts-reset" data-table-filter-link href="pages/payments/receipts.php?type=<?= e($category) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4v6h6M4 10a8 8 0 1 1 1 8"/></svg><?= te('Reset dates') ?></a>
      </div>
      <p class="table-filter-status muted" data-table-filter-status role="status" hidden><?= te('Refreshing records…') ?></p>
      <?php if ($filterError): ?><p class="error" role="alert"><?= te($filterError) ?></p><?php endif; ?>
    </form>

    <?php if ($showParking): ?>
      <?php require dirname(__DIR__, 2) . '/includes/parking-receipts.php'; ?>
    <?php else: ?>
      <section aria-labelledby="receipt-results-title"<?= $manageReceipts ? ' data-page-result' : '' ?>>
        <h2 id="receipt-results-title"><?= te($receiptCount === 1 ? '{count} receipt found' : '{count} receipts found', ['count' => $receiptCount]) ?></h2>
        <?php if ($bayError): ?>
          <p class="booking-error" role="alert">
            <?= te($bayError) ?>
            <?php if ($bayError === OKU_APPROVAL_REQUIRED): ?><a href="pages/account/oku-verification.php"><?= te('OKU Parking Verification') ?></a><?php endif; ?>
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
            require dirname(__DIR__, 2) . '/includes/receipt-card.php';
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
      <p><?= te($manageReceipts ? 'The selected driver’s receipt could not be found.'
          : 'Only receipts from your account are available.') ?></p>
      <a class="btn" href="<?= e($parkingListUrl) ?>"><?= te('Back to receipts') ?></a>
    </section>
  <?php else: ?>
    <?php $isTopupDetail = $receipt['type'] === 'topup'; $isParkingDetail = $receipt['type'] === 'parking'; ?>
    <a class="receipts-link receipt-back<?= $isParkingDetail ? ' receipt-back--parking' : '' ?>" href="<?= e($parkingListUrl) ?>"><?php if ($isParkingDetail): ?><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg><?php endif; ?><?= te('Back to receipts') ?></a>
    <article class="card receipt-detail<?= $isTopupDetail ? ' receipt-detail--topup' : '' ?><?= $isParkingDetail ? ' receipt-detail--parking' . (!isset($receipt['details']['Payment method']) ? ' receipt-detail--no-method' : '') : '' ?>" aria-labelledby="receipt-title">
      <p class="receipt-brand"<?php if ($isTopupDetail): ?> data-print-label="<?= te('Official receipt') ?>"<?php endif; ?>>MyPark</p>
      <?php if ($isParkingDetail && isset($receipt['details']['Payment method'])): ?><span class="receipt-parking-paid"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><?= te('Paid') ?></span><?php endif; ?>
      <?php if ($isTopupDetail): ?>
        <div class="receipt-topup-hero">
          <span class="receipt-success"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><?= te('Successful') ?></span>
          <span class="receipt-topup-mark" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 15V9a2 2 0 0 1 2-2l14-3v6M8 10h16a3 3 0 0 1 3 3v13H13M27 16h-5a3 3 0 0 0 0 6h5M3 21h11m-4-4 4 4-4 4"/></svg></span>
      <?php endif; ?>
      <h1 id="receipt-title"><?= te(receipt_title($receipt)) ?></h1>
      <?php if ($isParkingDetail): ?><p class="receipt-parking-reference"><?=
        isset($receipt['details']['Booking number'])
          ? te('Booking #{booking} · Receipt #{receipt}', ['booking' => ltrim((string)$receipt['details']['Booking number'], '#'), 'receipt' => $receipt['number']])
          : te('Receipt #{receipt}', ['receipt' => $receipt['number']])
      ?></p><?php endif; ?>
      <?php if ($isTopupDetail): ?><span class="receipt-print-status"><?= te('Completed') ?></span><p class="receipt-hero-amount" data-print-label="<?= te('Amount added') ?>"><?= e(receipt_money($receipt['amount_cents'])) ?></p></div><?php endif; ?>
      <dl class="receipt-details">
        <?php if ($manageReceipts): ?><div class="receipt-driver-row"><dt><?= te('Driver') ?></dt><dd><?= e($driverNames[$driverId]) ?></dd></div><?php endif; ?>
        <div class="receipt-number-row"><dt><?= te('Receipt number') ?></dt><dd><?= e($receipt['number']) ?></dd></div>
        <div class="receipt-date-row"><dt><?= te('Date (Malaysia time)') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $receipt['at'])) ?>"><?= e(receipt_time($receipt['at'])) ?></time></dd></div>
        <?php foreach ($receipt['details'] as $label => $value): ?>
          <div data-receipt-field="<?= e($label) ?>"><dt><?= te($label) ?></dt><dd><?= e(receipt_detail_value($label, $isParkingDetail && $label === 'Duration' && $value === '1 hours' ? '1 hour' : $value)) ?></dd></div>
        <?php endforeach; ?>
        <div class="receipt-total"><dt><?= te(receipt_amount_label($receipt)) ?></dt><dd><?= e(receipt_money($receipt['amount_cents'])) ?></dd></div>
      </dl>
      <p class="receipt-payment-note"><?php if ($isTopupDetail): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10h.01"/></svg><?php endif; ?><span><?= te(receipt_payment_note($receipt)) ?></span></p>
      <div class="receipt-actions">
        <button class="btn" type="button" onclick="window.print()"<?php if ($isTopupDetail): ?> aria-label="<?= te('Print or save as PDF') ?>"<?php endif; ?>><?php if ($isTopupDetail): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg><?= te('Download PDF') ?><?php else: ?><?php if ($isParkingDetail): ?><svg class="receipt-parking-print-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8V3h12v5M6 17H4V9h16v8h-2M6 14h12v7H6Z"/><path d="M17 11h.01"/></svg><?php endif; ?><?= te('Print or save as PDF') ?><?php endif; ?></button>
      </div>
    </article>
  <?php endif; ?>
</div>
<?php if ($pageFragment) exit; ?>
<?php require dirname(__DIR__, 2) . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/page-navigation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/page-navigation.js') ?>" defer></script>
<?php foot(false); ?>

<?php
require_once __DIR__ . '/oku-verification.php';

$overviewPath = 'admin/dashboard.php';
$overviewSections = $overviewPath;
if (str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/' . $overviewPath) && $_GET) {
    $overviewSections .= '?' . http_build_query($_GET);
}

$managementGroups = [
    'Parking' => [
        'parking-monitor.php' => 'Live parking',
        'admin/parking-locations.php' => 'Parking locations',
        'admin/reservations.php' => 'Parking sessions',
    ],
    'Staff & attendance' => [
        'admin/employee-attendance.php' => 'Attendance Overview',
        'admin/employee-attendance.php?tab=schedule' => 'Shift roster',
        'admin/employee-attendance.php?tab=records' => 'Attendance Records',
        'admin/attendance.php' => 'Leave requests',
    ],
    'Payments' => [
        'compound.php' => 'Compounds',
        'admin/parking-passes.php' => 'Parking passes',
    ],
    'Accounts & access' => [
        'admin/accounts.php' => 'Account Management',
        'admin/rewards.php' => 'Member rewards',
    ],
];
if (business_capabilities($user)) {
    $managementGroups['Payments']['admin/business.php'] = 'Pricing & rewards';
}
if ($user['role'] === 'superadmin') {
    $managementGroups['Payments'] = [$overviewSections . '#payment-summary' => 'Payment summary']
        + $managementGroups['Payments'];
}
$currentAccount = MyParkData::$records['users'][$_SESSION['mypark_account_key'] ?? ''] ?? null;
if ($currentAccount !== null && oku_can_review($currentAccount)) {
    $managementGroups['Accounts & access'][$overviewSections . '#oku-verification'] = 'OKU Verification';
}
$receiptCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'receipts.php' ? ' aria-current="page"' : '';
?>
<div class="management-nav" data-management-pages>
  <a class="management-nav__link" href="<?= e($overviewPath) ?>"><?= te('Overview') ?></a>
  <?php foreach ($managementGroups as $label => $links): ?>
    <details class="management-nav__group" name="management-sections">
      <summary class="management-nav__trigger"><?= te($label) ?></summary>
      <ul class="management-nav__links">
        <?php foreach ($links as $href => $linkLabel): ?>
          <li><a href="<?= e($href) ?>"><?= te($linkLabel) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </details>
  <?php endforeach; ?>
  <details class="management-nav__group nav-overflow" name="management-sections">
    <summary class="nav-overflow-trigger" aria-label="<?= te('Receipt') ?>">
      <span class="nav-overflow-icon" aria-hidden="true"><span class="nav-overflow-icon__middle"></span></span>
    </summary>
    <div class="nav-overflow-links">
      <a href="receipts.php"<?= $receiptCurrent ?>><?= te('Receipt') ?></a>
    </div>
  </details>
</div>

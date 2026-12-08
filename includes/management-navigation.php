<?php
require_once __DIR__ . '/oku-verification.php';

$portal = $user['role'] === 'superadmin' ? 'superadmin' : 'admin';
$overviewPath = mypark_portal_home($user['role']);

$managementGroups = [
    'Parking' => [
        'admin/parking-monitor.php' => 'Live parking',
        'admin/parking-locations.php' => 'Parking locations',
        'admin/reservations.php' => 'Parking sessions',
    ],
    'Staff & attendance' => [
        'admin/employee-attendance.php' => 'Attendance Overview',
        'admin/employee-attendance.php?tab=schedule' => 'Shift roster',
        'admin/employee-attendance.php?tab=records' => 'Attendance Records',
        'admin/attendance.php' => 'Leave requests',
        'admin/patrol.php' => 'Work patrols',
    ],
    'Payments' => [
        'pages/payments/compound.php' => 'Compounds',
        'admin/parking-passes.php' => 'Parking passes',
    ],
    'Accounts & access' => [
        'admin/accounts.php' => 'Account Management',
        'admin/rewards.php' => 'Member rewards',
    ],
];
if (array_diff(business_capabilities($user), ['global', ...BUSINESS_RETIRED_TABS])) {
    $managementGroups['Payments'][$portal . '/business.php'] = 'Pricing & rewards';
}
if ($user['role'] === 'superadmin') {
    $managementGroups['Payments'] = ['superadmin/payment-summary.php' => 'Payment summary']
        + $managementGroups['Payments'];
}
$currentAccount = MyParkData::$records['users'][$_SESSION['mypark_account_key'] ?? ''] ?? null;
if ($currentAccount !== null && oku_can_review($currentAccount)) {
    $managementGroups['Accounts & access']['admin/oku-verification.php'] = 'OKU Verification';
}
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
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
    <summary class="nav-overflow-trigger" aria-label="<?= te('More') ?>">
      <span class="management-nav__more-label"><?= te('More') ?></span>
      <span class="nav-overflow-icon" aria-hidden="true"><span class="nav-overflow-icon__middle"></span></span>
    </summary>
    <div class="nav-overflow-links">
      <a href="pages/payments/receipts.php"<?= $currentPage === 'receipts.php' ? ' aria-current="page"' : '' ?>><?= te('Receipt') ?></a>
      <a href="<?= e($portal . '/review.php') ?>"<?= $currentPage === 'review.php' ? ' aria-current="page"' : '' ?>><?= te('Review') ?></a>
      <a href="<?= e($portal . '/support-inbox.php') ?>"<?= $currentPage === 'support-inbox.php' ? ' aria-current="page"' : '' ?>><?= te('Support inbox') ?></a>
      <a href="<?= e($portal . '/faq-management.php') ?>"<?= $currentPage === 'faq-management.php' ? ' aria-current="page"' : '' ?>><?= te('FAQ management') ?></a>
      <a href="<?= e($portal . '/messages.php') ?>"<?= $currentPage === 'messages.php' ? ' aria-current="page"' : '' ?>><?= te('Messages') ?></a>
    </div>
  </details>
</div>

<?php
require_once __DIR__ . '/employee-attendance.php';

$profileShift = null;
$profileShiftUnavailable = false;
try {
    [$scope, $parameters] = attendance_visibility($profile);
    $profileShift = attendance_query(mypark_database(), "SELECT s.lot_name, s.shift_date
        FROM attendance_shifts s WHERE $scope AND s.ends_at > ?
        ORDER BY s.starts_at, s.id LIMIT 1", [...$parameters, time()])->fetch() ?: null;
} catch (PDOException $error) {
    $profileShiftUnavailable = true;
    error_log('MyPark could not load the staff profile shift location.');
}
?>
<section class="card profile-details-card" aria-labelledby="employee-details-title">
  <h2 id="employee-details-title"><?= te('Employee details') ?></h2>
  <dl class="profile-info">
    <div><dt><?= te('Employee ID') ?></dt><dd><?= e(attendance_staff_id($profile['id'])) ?></dd></div>
    <div><dt><?= te('Role') ?></dt><dd><?= te($profileRole) ?></dd></div>
    <div><dt><?= te('Phone') ?></dt><dd><?= $phone !== '' ? e($phone) : te('Not added') ?></dd></div>
    <div>
      <dt><?= te('Current or next shift location') ?></dt>
      <dd>
        <?php if ($profileShift): ?>
          <?= e($profileShift['lot_name']) ?>
          <small class="profile-shift-date"><time datetime="<?= e($profileShift['shift_date']) ?>"><?= e(date('j M Y', strtotime($profileShift['shift_date']))) ?></time></small>
        <?php else: ?>
          <?= te($profileShiftUnavailable ? 'Shift location is temporarily unavailable.' : 'No current or upcoming shift') ?>
        <?php endif; ?>
      </dd>
    </div>
  </dl>
</section>
<div class="profile-staff-tools">
  <section class="card" aria-labelledby="profile-security-title">
    <h2 id="profile-security-title"><?= te('Account security') ?></h2>
    <dl class="profile-info"><div><dt><?= te('Email') ?></dt><dd><?= e($profile['email']) ?></dd></div></dl>
    <a class="profile-account-link" href="pages/account/change-email.php"><?= te('Change email address') ?> <span aria-hidden="true">→</span></a>
    <a class="profile-account-link" href="pages/account/change-password.php"><?= te('Change password') ?> <span aria-hidden="true">→</span></a>
  </section>
  <section class="card" aria-labelledby="profile-preferences-title">
    <h2 id="profile-preferences-title"><?= te('Preferences') ?></h2>
    <div class="profile-preference"><span><?= te('Language') ?></span><?php language_switcher(); ?></div>
    <div class="profile-preference"><span><?= te('Appearance') ?></span><?php require __DIR__ . '/theme-toggle.php'; ?></div>
  </section>
</div>

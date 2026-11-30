<?php $publicHolidays = operational_holidays($db, $today, '9998-12-31'); ?>
<section class="ops-panel attendance-panel" aria-labelledby="public-holidays-title">
  <h2 id="public-holidays-title"><?= te('Public holidays') ?></h2>
  <p><?= te('On these dates, parking is free at every location in this workspace and staff are off. Dates follow Malaysia time.') ?></p>
  <form method="post" action="<?= e($page) ?>?tab=holidays" class="attendance-controls">
    <?= attendance_fields('save_public_holiday') ?>
    <div class="attendance-fields">
      <label><?= te('Holiday date') ?><input type="date" name="holiday_date" min="<?= e($today) ?>" required
        value="<?= e(($_POST['action'] ?? '') === 'save_public_holiday' ? ($_POST['holiday_date'] ?? '') : '') ?>"></label>
      <label><?= te('Holiday name') ?><input type="text" name="holiday_name" maxlength="100" required
        value="<?= e($_POST['holiday_name'] ?? '') ?>"></label>
    </div>
    <button class="btn"><?= te('Save holiday') ?></button>
  </form>
</section>
<section class="ops-panel attendance-panel" aria-labelledby="upcoming-holidays-title">
  <h2 id="upcoming-holidays-title"><?= te('Upcoming public holidays') ?></h2>
  <p><?= te('To rename a holiday, save the same date with a new name.') ?></p>
  <?php if (!$publicHolidays): ?><p><?= te('No upcoming public holidays have been set.') ?></p><?php endif; ?>
  <?php foreach ($publicHolidays as $date => $name): ?>
    <form method="post" action="<?= e($page) ?>?tab=holidays" class="attendance-grant">
      <?= attendance_fields('remove_public_holiday') ?>
      <input type="hidden" name="holiday_date" value="<?= e($date) ?>">
      <span><strong><?= e($name) ?></strong> · <time datetime="<?= e($date) ?>"><?= e(date('D, j M Y', strtotime($date))) ?></time></span>
      <button class="btn btn-secondary" aria-label="<?= te('Remove holiday: {name}', ['name' => $name]) ?>"><?= te('Remove holiday') ?></button>
    </form>
  <?php endforeach; ?>
</section>

<?php
$publicHolidays = operational_holidays($db, $today, '9998-12-31');
$holidayDraft = in_array($_POST['action'] ?? '', ['preview_public_holiday', 'save_public_holiday'], true)
    ? array_filter($_POST, 'is_string') : [];
?>
<section class="ops-panel attendance-panel" aria-labelledby="public-holidays-title">
  <h2 id="public-holidays-title"><?= te('Public holidays') ?></h2>
  <p><?= te('On these dates, parking is free at every location in this workspace and staff are off. Dates follow Malaysia time.') ?></p>
  <form method="post" action="<?= e($page) ?>?tab=holidays#holiday-impact" class="attendance-controls" data-date-range
    data-date-range-max-days="<?= ATTENDANCE_HOLIDAY_MAX_DAYS ?>"
    data-date-range-limit-message="<?= e('Choose a holiday period of up to 366 calendar days.') ?>">
    <?= attendance_fields('preview_public_holiday') ?>
    <div class="attendance-fields">
      <label><?= te('Start date') ?><input type="date" id="public-holiday-date" name="holiday_date" min="<?= e($today) ?>" max="9998-12-31" data-date-range-start required
        value="<?= e($holidayDraft['holiday_date'] ?? '') ?>"></label>
      <label><?= te('End date') ?><input type="date" id="public-holiday-end" name="holiday_end_date" min="<?= e($today) ?>" max="9998-12-31"
        data-date-range-end aria-describedby="public-holiday-date-help"
        value="<?= e($holidayDraft['holiday_end_date'] ?? '') ?>"></label>
      <label><?= te('Holiday name') ?><input type="text" name="holiday_name" maxlength="100" required
        value="<?= e($holidayDraft['holiday_name'] ?? '') ?>"></label>
    </div>
    <p class="muted" id="public-holiday-date-help"><?= te('Leave the end date blank for a single-day holiday.') ?></p>
    <button class="btn"><?= te('Preview holiday impact') ?></button>
  </form>
</section>
<?php if ($holidayPreview !== null): ?>
<?php $multipleDates = $holidayPreview['date'] !== $holidayPreview['end_date']; ?>
<section class="ops-panel attendance-panel" aria-labelledby="holiday-impact-title" id="holiday-impact">
  <h2 id="holiday-impact-title"><?= te($holidayPreview['remove'] ? 'Delete public holiday' : 'Holiday impact') ?></h2>
  <p><strong><?= e($holidayPreview['name']) ?></strong> · <?= e(date('D, j M Y', strtotime($holidayPreview['date']))) ?>
    <?php if ($multipleDates): ?>– <?= e(date('D, j M Y', strtotime($holidayPreview['end_date']))) ?><?php endif; ?> · MYT</p>
  <p><?= te($holidayPreview['remove'] ? 'New stays will use normal rates for this date. Existing payments stay recorded.'
      : ($multipleDates ? 'New stays are free on these dates at all locations. Existing payments stay recorded.'
      : ($holidayPreview['existing_dates'] ? 'This date is already free. Saving updates the holiday name.'
      : 'New stays are free during this date at all locations. Existing payments stay recorded.'))) ?></p>
  <?php if ($multipleDates && $holidayPreview['existing_dates']): ?>
    <p><?= te('Saving updates the names of these existing public holidays.') ?></p>
    <ul><?php foreach ($holidayPreview['existing_dates'] as $date => $name): ?>
      <li><time datetime="<?= e($date) ?>"><?= e(date('D, j M Y', strtotime($date))) ?></time> · <?= e($name) ?></li>
    <?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($holidayPreview['shifts']): ?>
    <p><?= te($holidayPreview['remove'] ? 'Check these overlapping shifts before restoring the normal roster.'
        : 'Overlapping shifts will be excused if staff have not checked in.') ?></p>
    <ul><?php foreach ($holidayPreview['shifts'] as $site): ?>
      <li><?= e($site['lot_name']) ?> · <?= te('{count} shifts', ['count' => $site['shift_count']]) ?></li>
    <?php endforeach; ?></ul>
  <?php else: ?><p><?= te($multipleDates ? 'No scheduled shifts overlap these dates.' : 'No scheduled shifts overlap this date.') ?></p><?php endif; ?>
  <form method="post" action="<?= e($page) ?>?tab=holidays" class="attendance-controls">
    <?= attendance_fields($holidayPreview['remove'] ? 'remove_public_holiday' : 'save_public_holiday') ?>
    <input type="hidden" name="holiday_date" value="<?= e($holidayPreview['date']) ?>">
    <input type="hidden" name="holiday_end_date" value="<?= e($holidayPreview['end_date']) ?>">
    <input type="hidden" name="holiday_name" value="<?= e($holidayPreview['name']) ?>">
    <div class="attendance-actions">
      <button class="btn<?= $holidayPreview['remove'] ? ' danger' : '' ?>"><?= te($holidayPreview['remove'] ? 'Confirm deletion' : 'Save holiday') ?></button>
      <a class="btn btn-secondary" href="<?= e($page) ?>?tab=holidays"><?= te('Cancel') ?></a>
    </div>
  </form>
</section>
<?php endif; ?>
<section class="ops-panel attendance-panel" aria-labelledby="upcoming-holidays-title">
  <h2 id="upcoming-holidays-title"><?= te('Upcoming public holidays') ?></h2>
  <p><?= te('To rename a holiday, save the same date with a new name.') ?></p>
  <?php if (!$publicHolidays): ?><p><?= te('No upcoming public holidays have been set.') ?></p><?php endif; ?>
  <?php foreach ($publicHolidays as $date => $name): ?>
    <form method="post" action="<?= e($page) ?>?tab=holidays#holiday-impact" class="attendance-grant">
      <?= attendance_fields('preview_remove_public_holiday') ?>
      <input type="hidden" name="holiday_date" value="<?= e($date) ?>">
      <span><strong><?= e($name) ?></strong> · <time datetime="<?= e($date) ?>"><?= e(date('D, j M Y', strtotime($date))) ?></time></span>
      <button type="submit" class="btn btn-secondary" aria-label="<?= te('Delete {name} on {date}', ['name' => $name, 'date' => date('j M Y', strtotime($date))]) ?>"><?= te('Delete public holiday') ?></button>
    </form>
  <?php endforeach; ?>
</section>

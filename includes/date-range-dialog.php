<link rel="stylesheet" href="assets/css/date-range.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/date-range.css') ?>">
<template id="date-range-trigger-template">
  <button type="button" class="date-range-trigger" aria-haspopup="dialog" aria-controls="date-range-picker">
    <span></span>
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" focusable="false">
      <rect x="3.5" y="5.5" width="17" height="15" rx="2"/><path d="M7.5 3v5m9-5v5M4 10.5h16"/>
    </svg>
  </button>
</template>
<dialog id="date-range-picker" class="date-range-picker" aria-labelledby="date-range-title" data-today="<?= e(date('Y-m-d')) ?>">
  <h2 id="date-range-title"><?= te('Choose date range') ?></h2>
  <div data-calendar-view>
    <p class="date-range-selection" data-range-selection hidden></p>
    <p class="date-range-instruction" data-range-instruction aria-live="polite"></p>
    <div class="date-range-navigation">
      <button type="button" data-calendar-prev aria-label="<?= te('Previous month') ?>"><span aria-hidden="true">‹</span></button>
      <div class="date-range-period">
        <div class="date-range-period-field">
          <button type="button" data-calendar-month data-picker-title="<?= te('Choose a month') ?>" aria-controls="date-range-period-picker" aria-expanded="false"></button>
          <div id="date-range-period-picker" class="date-range-wheel" hidden>
            <div class="date-range-period-options" data-period-choices role="group">
              <div class="date-range-period-track" data-period-track></div>
            </div>
          </div>
        </div>
        <div class="date-range-period-field">
          <button type="button" data-calendar-year data-picker-title="<?= te('Choose a year') ?>" aria-controls="date-range-period-picker" aria-expanded="false" aria-keyshortcuts="PageUp PageDown"></button>
        </div>
      </div>
      <button type="button" data-calendar-next aria-label="<?= te('Next month') ?>"><span aria-hidden="true">›</span></button>
    </div>
    <h3 id="date-range-month" class="validation-sr-only" aria-live="polite"></h3>
    <div class="date-range-week" data-calendar-week aria-hidden="true"></div>
    <div class="date-range-days" data-calendar-days role="group" aria-labelledby="date-range-month"></div>
    <?php if (!empty($dateRangeWithTime)): ?>
    <div class="date-range-time" data-calendar-time-field hidden>
      <label for="date-range-time-input"><?= te('Time (MYT)') ?></label>
      <div class="date-range-time-control">
        <input id="date-range-time-input" type="time" data-calendar-time>
        <span class="date-range-time-placeholder" aria-hidden="true"><?= te('Choose a time') ?></span>
        <button type="button" data-calendar-time-open aria-label="<?= te('Choose a time') ?>" hidden>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"
            stroke-linecap="round" aria-hidden="true" focusable="false">
            <circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12h3.5"/>
          </svg>
        </button>
      </div>
    </div>
    <?php endif; ?>
    <div class="date-range-actions">
      <button type="button" class="date-range-cancel" data-range-clear hidden><?= te('Clear dates') ?></button>
      <button type="button" class="date-range-cancel" data-range-cancel><?= te('Cancel') ?></button>
      <button type="button" data-range-apply><?= te('Apply dates') ?></button>
    </div>
  </div>
</dialog>
<script src="assets/js/date-range.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/date-range.js') ?>" defer></script>

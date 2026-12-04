<?php
$skippedReasons = ['Public holiday', 'Shift already started', 'Skipped by supervisor'];
$readyEntries = array_filter($shiftPlan['entries'], static fn($entry) => $entry['conflict'] === '');
$skipped = array_filter($shiftPlan['entries'], static fn($entry) => in_array($entry['conflict'], $skippedReasons, true));
$conflicts = array_diff_key($shiftPlan['entries'], $readyEntries, $skipped);
?>
<section class="ops-panel attendance-panel shift-plan-preview" id="shift-plan-preview" aria-labelledby="shift-plan-title">
  <div class="attendance-heading">
    <div>
      <h2 id="shift-plan-title" tabindex="-1"><?= te('Employee shift preview') ?></h2>
      <p><?= e($shiftPlan['lot_name']) ?> · MYT<?php if ($shiftPlan['copy']): ?> · <?= te('Copied from previous week') ?><?php endif; ?></p>
    </div>
    <a class="btn btn-secondary" href="<?= e($rosterUrl) ?>#weekly-roster"><?= te('Back to roster') ?></a>
  </div>
  <?php if ($error): ?><p class="attendance-notice" role="alert" tabindex="-1" data-preview-error><?= te($error) ?></p><?php endif; ?>
  <div class="roster-preview-summary" aria-label="<?= te('Employee shift preview') ?>">
    <span><?= te('{count} ready to schedule', ['count' => count($readyEntries)]) ?></span>
    <span><?= te('{count} need attention', ['count' => count($conflicts)]) ?></span>
    <span><?= te('{count} skipped', ['count' => count($skipped)]) ?></span>
  </div>
  <?php if ($conflicts): ?>
    <p><?= te('Resolve conflicts here, or save the shifts that are ready.') ?></p>
  <?php endif; ?>
  <?php foreach (['Needs attention' => $conflicts, 'Ready to schedule' => $readyEntries, 'Skipped shifts' => $skipped] as $label => $entries): ?>
    <?php if (!$entries) continue; ?>
    <details <?= $label === 'Needs attention' || (!$conflicts && count($entries) <= 8) ? 'open' : '' ?>>
      <summary><?= te($label) ?> (<?= count($entries) ?>)</summary>
      <ul class="roster-preview-list">
        <?php foreach ($entries as $key => $entry):
            $existing = $entry['existing'];
            $replaceable = isset($conflicts[$key]);
        ?>
          <li>
            <div>
              <strong><?= e($entry['staff_name']) ?></strong>
              <div><?= e(date('D, j M', $entry['starts_at']) . ' · ' . attendance_roster_hours($entry)) ?></div>
              <?php if ($entry['break_starts_at'] !== null): ?>
                <small><?= te('Lunch break') ?> · <?= e(date('H:i', $entry['break_starts_at']) . '–' . date('H:i', $entry['break_ends_at'])) ?></small>
              <?php endif; ?>
            </div>
            <?php if ($entry['conflict']): ?>
              <div>
                <strong><?= te($entry['conflict']) ?><?= $entry['holiday'] === null ? '' : ' · ' . e($entry['holiday']) ?></strong>
                <?php if ($existing): ?>
                  <div><?= e($existing['lot_name'] . ' · ' . date('D, j M', $existing['starts_at']) . ' · ' . attendance_roster_hours($existing)) ?></div>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($replaceable): ?>
              <div class="attendance-actions">
                <?php if ($existing): ?>
                  <a class="btn btn-secondary" href="<?= e($page) ?>?tab=records&amp;shift=<?= e($existing['id']) ?>#record"
                    target="_blank" rel="noopener"><?= te('View shift') ?></a>
                <?php endif; ?>
                <a class="btn btn-secondary" href="<?= e(mypark_page_anchor('shift-replacement')) ?>" data-replace-shift="<?= e($key) ?>"><?= te('Choose another employee') ?></a>
                <button type="submit" class="btn btn-secondary" form="shift-replacement" formnovalidate
                  name="skip_key" value="<?= e($key) ?>"><?= te('Skip this shift') ?></button>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </details>
  <?php endforeach; ?>
  <?php if ($conflicts): ?>
    <form method="post" action="<?= e($rosterUrl) ?>#shift-plan-preview" class="attendance-controls roster-filters" id="shift-replacement">
      <?= attendance_fields('adjust_shifts') ?>
      <input type="hidden" name="preview_token" value="<?= e($shiftPreviewToken) ?>">
      <label><?= te('Shift to reassign') ?>
        <select name="replace_key" required>
          <?php foreach ($conflicts as $key => $entry): ?>
            <option value="<?= e($key) ?>"><?= e($entry['staff_name'] . ' · ' . date('D, j M', $entry['starts_at'])) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= te('Replacement employee') ?>
        <select name="replacement" required>
          <option value=""><?= te('Choose an employee') ?></option>
          <?php foreach ($activeEmployees as $employee): ?>
            <option value="<?= e($employee['id']) ?>"><?= e($employee['name'] . ' · ' . attendance_staff_id($employee['id'])) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="btn btn-secondary"><?= te('Check replacement') ?></button>
    </form>
  <?php endif; ?>
  <?php if ($readyEntries): ?>
    <p class="attendance-notice" role="status" data-stale-preview hidden><?= te('Preview your shifts again before saving.') ?></p>
    <form method="post" action="<?= e($rosterUrl) ?>#shift-plan-preview" class="attendance-controls" data-confirm-shifts>
      <?= attendance_fields('confirm_shifts') ?>
      <input type="hidden" name="preview_token" value="<?= e($shiftPreviewToken) ?>">
      <button class="btn"><?= te('Save {count} shifts', ['count' => count($readyEntries)]) ?></button>
    </form>
  <?php endif; ?>
</section>

<details class="ops-panel attendance-panel" id="settings" <?= ($_POST['action'] ?? '') === 'save_settings' ? 'open' : '' ?>>
  <summary><?= te('Attendance Settings') ?></summary>
  <p><?= te('These settings apply to new attendance records. A lower GPS error limit requires more precise readings.') ?></p>
  <form method="post" action="<?= e($page) ?>?tab=settings#settings" class="attendance-controls">
    <?= attendance_fields('save_settings') ?>
    <div class="attendance-fields">
      <label><?= te('Allowed distance (m)') ?><input type="number" name="radius_m" min="25" max="5000" value="<?= $settings['radius_m'] ?>" required></label>
      <label><?= te('Maximum GPS error (m)') ?><input type="number" name="accuracy_m" min="5" max="1000" value="<?= $settings['accuracy_m'] ?>" required></label>
      <label><?= te('Late grace period (minutes)') ?><input type="number" name="grace_minutes" min="0" max="120" value="<?= $settings['grace_minutes'] ?>" required></label>
    </div>
    <button class="btn"><?= te('Save settings') ?></button>
  </form>
</details>

<details class="ops-panel attendance-panel" id="access" <?= in_array($_POST['action'] ?? '', ['grant_scope', 'revoke_scope'], true) ? 'open' : '' ?>>
  <summary><?= te('Admin Location Access') ?></summary>
  <p><?= te('These assignments control where Admins can schedule shifts, review evidence, and export attendance.') ?></p>
  <p><?= te('Admins can also monitor live parking and manage bay availability at these locations.') ?></p>
  <?php if ($admins && $locations): ?>
    <form method="post" action="<?= e($page) ?>?tab=settings#access" class="attendance-controls">
      <?= attendance_fields('grant_scope') ?>
      <div class="attendance-fields">
        <label><?= te('Operations Admin') ?><select name="admin_id" required><option value=""><?= te('Choose an Operations Admin') ?></option>
          <?php foreach ($admins as $account): ?><option value="<?= $account['id'] ?>"><?= e($account['name']) ?></option><?php endforeach; ?>
        </select></label>
        <label><?= te('Parking location') ?><select name="lot_id" required><option value=""><?= te('Choose a parking location') ?></option>
          <?php foreach ($locations as $lot): ?><option value="<?= $lot['id'] ?>"><?= e($lot['name']) ?></option><?php endforeach; ?>
        </select></label>
      </div>
      <button class="btn"><?= te('Grant access') ?></button>
    </form>
    <h3><?= te('Current assignments') ?></h3>
    <?php if (!$grants): ?><p><?= te('No Admin location assignments yet.') ?></p><?php endif; ?>
    <?php foreach ($grants as $grant): ?>
      <form method="post" action="<?= e($page) ?>?tab=settings#access" class="attendance-grant">
        <?= attendance_fields('revoke_scope') ?>
        <input type="hidden" name="admin_id" value="<?= $grant['admin_id'] ?>"><input type="hidden" name="lot_id" value="<?= $grant['lot_id'] ?>">
        <span><?= e(($accounts[$grant['admin_id']]['name'] ?? '#' . $grant['admin_id']) . ' · ' . ($locations[$grant['lot_id']]['name'] ?? '#' . $grant['lot_id'])) ?></span>
        <?php if (isset($admins[$grant['admin_id']], $locations[$grant['lot_id']])): ?><button class="btn attendance-secondary"><?= te('Remove access') ?></button><?php endif; ?>
      </form>
    <?php endforeach; ?>
  <?php else: ?><p><?= te('Add an active Operations Admin and a parking location to assign access.') ?></p><?php endif; ?>
</details>

<details class="ops-panel attendance-panel" id="audit">
  <summary><?= te('Attendance Audit Trail') ?></summary>
  <p><?= te('The 50 most recent administrative changes, newest first.') ?></p>
  <?php
  $view = ajax_table_view('attendance-audit', $audit, [
      'created_at' => 'Date and time', 'admin' => 'Operations Admin', 'action' => 'Action', 'shift_id' => 'Shift ID',
      'before_value' => 'Previous value', 'after_value' => 'Updated value', 'reason' => 'Reason',
  ], [
      'values' => static fn(array $change) => $change + ['admin' => ($accounts[$change['admin_id']]['name'] ?? '') . ' #' . $change['admin_id']],
      'order' => 'created_at:desc', 'empty' => 'No administrative changes recorded yet.',
  ]);
  ajax_table_begin($view);
  ?>
    <div class="attendance-table" tabindex="0" role="region" aria-label="<?= te('Attendance Audit Trail') ?>"><table>
      <?php ajax_table_head($view); ?>
      <tbody><?php foreach ($view['rows'] as $change): ?>
        <tr><td><?= e(attendance_clock($change['created_at'])) ?> MYT</td>
          <td><?= e(($accounts[$change['admin_id']]['name'] ?? '—') . ' · #' . $change['admin_id']) ?></td>
          <td><?= te($change['action']) ?></td>
          <td><?php if ($change['shift_id']): ?><a class="btn btn-secondary" href="admin/employee-attendance.php?shift=<?= $change['shift_id'] ?>#record">#<?= $change['shift_id'] ?></a><?php else: ?>—<?php endif; ?></td>
          <td><?= attendance_audit_values($change['before_value']) ?></td><td><?= attendance_audit_values($change['after_value']) ?></td><td><?= e($change['reason']) ?></td></tr>
      <?php endforeach; ajax_table_empty($view); ?></tbody>
    </table></div>
  <?php ajax_table_end($view); ?>
</details>

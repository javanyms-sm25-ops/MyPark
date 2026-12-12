<?php
$okuFilter = oku_queue_filter($_GET['oku_status'] ?? null);
$view = ajax_table_view('oku-reviews', oku_review_rows($actor, 'all'), [
    'name' => 'Member', 'submitted_at' => 'Submitted', 'status' => 'Status', 'actions' => 'Review',
], [
    'filter' => ['label' => 'Status', 'field' => 'status',
        'choices' => ['' => 'All statuses'] + array_diff_key(OKU_STATUS_LABELS, ['not_submitted' => true]),
        'default' => $okuFilter === 'all' ? '' : $okuFilter],
    'order' => $okuFilter === 'pending' ? 'submitted_at:asc' : 'submitted_at:desc',
    'numeric' => ['submitted_at'],
    'empty' => 'No OKU submissions match this filter.',
]);
$okuFilter = $view['selected'] === '' ? 'all' : $view['selected'];
$queueToday = new DateTimeImmutable('today');
$okuQueueAction = $okuQueuePage ?? mypark_portal_home($actor['role']);
$selectedOkuReview = null;
foreach ($view['rows'] as $review) {
    if ($review['status'] !== 'pending') continue;
    $selectedOkuReview = $review;
    break;
}
?>
<section class="ops-panel" id="oku-verification" aria-labelledby="oku-queue-heading">
  <div class="ops-panel-heading">
    <?php if (isset($okuQueuePage)): ?>
      <h1 id="oku-queue-heading"><?= te('OKU Verification') ?></h1>
    <?php else: ?>
      <h2 id="oku-queue-heading"><?= te('OKU Verification') ?></h2>
    <?php endif; ?>
  </div>
  <?php if ($actor['role'] === 'superadmin'): ?>
    <details class="ops-oku-access">
      <summary><?= te('Manage Admin review access') ?></summary>
      <?php foreach (MyParkData::$records['users'] as $account): ?>
        <?php if ($account['role'] !== 'admin') continue; ?>
        <?php $granted = ($account['can_review_oku'] ?? false) === true; ?>
        <form method="post" action="<?= e($okuQueueAction) ?>" class="ops-oku-access-row">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="oku_reviewer_access">
          <input type="hidden" name="admin_id" value="<?= e($account['id']) ?>">
          <input type="hidden" name="oku_status" value="<?= e($okuFilter) ?>">
          <div class="ops-oku-access-identity">
            <strong class="ops-oku-access-name"><?= e($account['name']) ?></strong>
            <span class="ops-oku-access-separator" aria-hidden="true">·</span>
            <span class="ops-oku-access-state" data-access="<?= $granted ? 'granted' : 'disabled' ?>">
              <?php if ($granted): ?>
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
              <?php endif; ?>
              <?= te($granted ? 'Review access granted' : 'Review access disabled') ?>
            </span>
          </div>
          <button type="submit" name="access" class="ops-button<?= $granted ? ' danger' : '' ?>" value="<?= $granted ? 'revoke' : 'grant' ?>"
            <?php if ($granted): ?>
              aria-haspopup="dialog" data-confirm-title="<?= te('Revoke review access') ?>"
              data-confirm="<?= te('Revoke review access for {name}? This admin will no longer be able to review OKU verification submissions.', ['name' => $account['name']]) ?>"
            <?php endif; ?>><?= te($granted ? 'Revoke review access' : 'Grant review access') ?></button>
        </form>
      <?php endforeach; ?>
    </details>
  <?php endif; ?>
  <p class="ops-caption"><?= te('Review proof for MyPark parking eligibility. Keep document numbers out of rejection reasons.') ?></p>
  <?php ajax_table_begin($view); ?>
    <div class="ops-table-scroll" role="region" aria-labelledby="oku-queue-heading" tabindex="0">
      <table class="ops-table ops-oku-table">
        <?php ajax_table_head($view); ?>
        <tbody>
          <?php foreach ($view['rows'] as $row): ?>
            <tr>
              <td><?= e($row['name']) ?></td>
              <td><time datetime="<?= e(date(DATE_ATOM, $row['submitted_at'])) ?>"><?= e(date('d M Y, H:i', $row['submitted_at'])) ?> MYT</time>
                <?php if ($row['status'] === 'pending'):
                    $submittedDay = $queueToday->setTimestamp($row['submitted_at'])->setTime(0, 0);
                    $days = max(0, (int)$submittedDay->diff($queueToday)->format('%r%a'));
                ?><br><small><?= te($days === 0 ? 'Submitted today' : ($days === 1 ? 'Waiting 1 day' : 'Waiting {count} days'), ['count' => $days]) ?></small>
                <?php endif; ?>
              </td>
              <td><?= te(OKU_STATUS_LABELS[$row['status']]) ?></td>
              <td>
                <?php if ($row['status'] === 'pending'): ?>
                  <form method="post" action="api/oku-proof.php" target="_blank" rel="noopener">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <input type="hidden" name="submission_id" value="<?= e($row['id']) ?>">
                    <button class="ops-button ops-oku-proof" type="submit" title="<?= te('Open proof in a new tab') ?>">
                      <?= te('View proof') ?> <span aria-hidden="true">↗</span>
                    </button>
                  </form>
                  <form method="post" action="<?= e($okuQueueAction) ?>" class="ops-oku-decision" data-oku-member="<?= e($row['name']) ?>">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <input type="hidden" name="action" value="oku_decide">
                    <input type="hidden" name="submission_id" value="<?= e($row['id']) ?>">
                    <input type="hidden" name="oku_status" value="<?= e($okuFilter) ?>">
                    <label class="ops-oku-inline-reason"><?= te('Rejection reason (required to reject)') ?><textarea name="reason" maxlength="500" rows="2"></textarea></label>
                    <div class="row">
                      <button type="submit" name="decision" value="approved" class="ops-button" data-confirm-title="<?= te('Approve OKU verification') ?>" data-confirm="<?= te('Approve this member for OKU parking in MyPark?') ?>">
                        <span class="ops-oku-decision-icon" aria-hidden="true">✓</span><?= te('Approve') ?>
                      </button>
                      <button type="submit" name="decision" value="rejected" class="ops-button" aria-controls="oku-rejection-panel"
                        <?= ($selectedOkuReview['id'] ?? null) === $row['id'] ? 'aria-current="true"' : '' ?>>
                        <span class="ops-oku-decision-icon" aria-hidden="true">×</span><?= te('Reject') ?>
                      </button>
                    </div>
                  </form>
                <?php else: ?>
                  <span><?= te('Reviewed by {name}', ['name' => $row['reviewer_name']]) ?></span><br>
                  <time datetime="<?= e(date(DATE_ATOM, $row['reviewed_at'])) ?>"><?= e(date('d M Y, H:i', $row['reviewed_at'])) ?> MYT</time>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php ajax_table_empty($view); ?>
        </tbody>
      </table>
    </div>
  <?php ajax_table_end($view); ?>
</section>

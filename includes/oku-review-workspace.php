<div class="operations-page ops-oku-page">
  <?php require __DIR__ . '/oku-queue.php'; ?>
  <aside class="ops-panel ops-oku-rejection" id="oku-rejection-panel" aria-labelledby="oku-rejection-heading">
    <div class="ops-panel-heading">
      <h2 id="oku-rejection-heading"><?= te('Reject application') ?></h2>
    </div>
    <form method="post" action="<?= e($okuQueueAction) ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="oku_decide">
      <input type="hidden" name="decision" value="rejected">
      <input type="hidden" name="submission_id" value="<?= e($selectedOkuReview['id'] ?? '') ?>">
      <input type="hidden" name="oku_status" value="<?= e($okuFilter) ?>">
      <p class="ops-oku-rejection-empty muted" data-oku-rejection-empty<?= $selectedOkuReview !== null ? ' hidden' : '' ?>><?= te('No pending applications in these results.') ?></p>
      <div class="ops-oku-rejection-fields"<?= $selectedOkuReview === null ? ' hidden' : '' ?>>
        <p class="ops-oku-rejection-member" data-oku-rejection-member<?= $selectedOkuReview === null ? ' hidden' : '' ?>><?= e($selectedOkuReview['name'] ?? '') ?></p>
        <label for="oku-rejection-reason"><?= te('Rejection reason (required)') ?></label>
        <select name="reason_code" id="oku-rejection-reason" required<?= $selectedOkuReview === null ? ' disabled' : '' ?>>
          <option value=""><?= te('Choose a rejection reason.') ?></option>
          <?php foreach (OKU_REJECTION_REASONS as $code => $label): ?>
            <option value="<?= e($code) ?>"><?= te($label) ?></option>
          <?php endforeach; ?>
        </select>
        <label for="oku-rejection-details">
          <span data-oku-details-optional><?= te('Additional details (optional)') ?></span>
          <span data-oku-details-required hidden><?= te('Additional details (required)') ?></span>
        </label>
        <textarea name="reason_details" id="oku-rejection-details" rows="3" maxlength="500"<?= $selectedOkuReview === null ? ' disabled' : '' ?>></textarea>
      </div>
      <div class="ops-oku-rejection-actions"<?= $selectedOkuReview === null ? ' hidden' : '' ?>>
        <button type="submit" class="ops-button ops-oku-rejection-confirm"<?= $selectedOkuReview === null ? ' disabled' : '' ?>><?= te('Confirm rejection') ?></button>
      </div>
    </form>
  </aside>
</div>
<script src="assets/js/oku-review.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/oku-review.js') ?>" defer></script>

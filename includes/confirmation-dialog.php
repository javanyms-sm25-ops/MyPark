<dialog id="mypark-confirmation" class="confirmation-dialog" aria-labelledby="confirmation-title" aria-describedby="confirmation-message">
  <div class="confirmation-dialog__heading">
    <span class="confirmation-dialog__warning" aria-hidden="true" hidden>!</span>
    <div>
      <h2 id="confirmation-title"></h2>
      <p id="confirmation-message" class="confirmation-dialog__message"></p>
    </div>
  </div>
  <form method="dialog" novalidate>
    <div class="confirmation-dialog__reason" hidden>
      <label for="confirmation-duration"><?= te('Block duration') ?></label>
      <select id="confirmation-duration" data-select-search="off" aria-describedby="confirmation-duration-error" disabled>
        <option value=""><?= te('Choose a block duration.') ?></option>
        <option value="1"><?= te('24 hours') ?></option>
        <option value="7"><?= te('7 days') ?></option>
        <option value="30"><?= te('30 days') ?></option>
        <option value="manual"><?= te('Until manually unblocked') ?></option>
      </select>
      <p id="confirmation-duration-error" class="field-feedback" role="alert" hidden><?= te('Choose a block duration.') ?></p>
      <label for="confirmation-reason"><?= te('Reason for blocking') ?></label>
      <textarea id="confirmation-reason" rows="3" maxlength="500"
        aria-describedby="confirmation-reason-hint confirmation-reason-error" disabled></textarea>
      <small id="confirmation-reason-hint"><?= te('The account holder will see this reason when they try to sign in.') ?></small>
      <p id="confirmation-reason-error" class="field-feedback" role="alert" hidden><?= te('Enter a reason of 1 to 500 characters.') ?></p>
    </div>
    <div class="confirmation-dialog__actions">
      <button class="btn btn-secondary" type="submit" value="cancel" autofocus><?= te('Cancel') ?></button>
      <button class="btn confirmation-dialog__confirm" type="submit" value="confirm"><?= te('Confirm') ?></button>
    </div>
  </form>
</dialog>
<script src="assets/js/confirmation-dialog.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/confirmation-dialog.js') ?>" defer></script>

<dialog id="mypark-confirmation" class="confirmation-dialog" aria-labelledby="confirmation-title" aria-describedby="confirmation-message">
  <h2 id="confirmation-title"></h2>
  <p id="confirmation-message" class="confirmation-dialog__message"></p>
  <form method="dialog" class="confirmation-dialog__actions">
    <button class="btn btn-secondary" type="submit" value="cancel" autofocus><?= te('Cancel') ?></button>
    <button class="btn confirmation-dialog__confirm" type="submit" value="confirm"><?= te('Confirm') ?></button>
  </form>
</dialog>
<script src="assets/js/confirmation-dialog.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/confirmation-dialog.js') ?>" defer></script>

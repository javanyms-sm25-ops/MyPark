<dialog class="account-photo-preview" id="account-photo-preview" aria-labelledby="account-photo-preview-heading">
  <div class="account-photo-preview__heading">
    <h2 id="account-photo-preview-heading"><?= te('Profile Picture Preview') ?></h2>
    <form method="dialog">
      <button type="submit" aria-label="<?= te('Close') ?>" autofocus>×</button>
    </form>
  </div>
  <p role="status" hidden><?= te('Profile picture could not be loaded.') ?></p>
</dialog>

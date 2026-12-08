<?php
const MYPARK_AUTH_PAGE = true;
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/account-password.php';

header('Cache-Control: private, no-store');
require_login();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        change_account_password($_POST['current_password'] ?? '', $_POST['password'] ?? '', $_POST['confirm'] ?? '');
        flash(['message' => 'Password updated.', 'type' => 'success']);
        header('Location: ' . mypark_page_url('pages/account/profile.php'), true, 303);
        exit;
    } catch (RuntimeException $failure) {
        http_response_code($failure->getCode());
        $error = $failure->getMessage();
    }
}

head('Change password');
?>
<section class="card narrow email-code-card" aria-labelledby="change-password-heading">
  <h2 id="change-password-heading"><?= te('Change password') ?></h2>
  <?php if ($error !== ''): ?><p class="registration-summary" role="alert"><?= te($error) ?></p><?php endif; ?>
  <form method="post" action="pages/account/change-password.php" data-password-validation="change">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <div class="email-code-field">
      <label for="change-current-password"><?= te('Current password') ?></label>
      <div class="password-field__control">
        <input id="change-current-password" name="current_password" type="password" autocomplete="current-password" required>
      </div>
    </div>
    <div class="email-code-field">
      <label for="change-new-password"><?= te('New password') ?></label>
      <div class="password-field__control">
        <input id="change-new-password" name="password" type="password" autocomplete="new-password"
               minlength="8" aria-describedby="change-password-requirements change-password-error"
               data-requirements-error="<?= te(PASSWORD_REQUIREMENTS_ERROR) ?>" required>
      </div>
      <?php render_password_requirements('change-password-requirements'); ?>
      <p class="field-feedback" id="change-password-error" hidden><span data-error-text></span></p>
    </div>
    <div class="email-code-field">
      <label for="change-confirm-password"><?= te('Confirm password') ?></label>
      <div class="password-field__control">
        <input id="change-confirm-password" name="confirm" type="password" autocomplete="new-password" minlength="8"
               aria-describedby="change-confirm-error change-password-match" required>
      </div>
      <p class="field-feedback" id="change-confirm-error" aria-live="polite" hidden><span data-error-text></span></p>
      <p class="password-match" id="change-password-match" role="status"></p>
    </div>
    <button type="submit" class="email-code-submit"><?= te('Change password') ?></button>
  </form>
  <p class="email-code-back"><a href="pages/account/profile.php"><?= te('Back to profile') ?></a></p>
</section>
<script src="assets/js/account-form-validation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/account-form-validation.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>

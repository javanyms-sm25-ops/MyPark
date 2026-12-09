<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require dirname(__DIR__, 2) . '/includes/password-reset.php';
require dirname(__DIR__, 2) . '/includes/registration-smtp.php';

header('Cache-Control: private, no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
}
if (me() !== null) {
    // Preserve the recovery challenge while leaving the previous account login.
    clear_account_login();
    session_regenerate_id(true);
}
$pending = $_SESSION['password_reset_pending'] ?? null;
$showReset = ($_GET['step'] ?? '') === 'reset' && $pending !== null;
$email = $showReset ? $pending['email'] : '';
$formError = '';
$emailError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'request';
    try {
        if ($action === 'request') {
            $showReset = false;
            $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Please enter a valid email address.', 422);
            }
            password_reset_issue_code($email, 'send_password_reset_code');
            header('Location: ' . mypark_page_url('pages/account/forgot.php?step=reset'), true, 303);
            exit;
        }
        if ($pending === null) throw new RuntimeException('Request a password reset code first.', 422);
        $showReset = true;
        $email = $pending['email'];
        if ($action === 'resend') {
            password_reset_issue_code($email, 'send_password_reset_code');
            header('Location: ' . mypark_page_url('pages/account/forgot.php?step=reset'), true, 303);
            exit;
        }
        if ($action === 'verify') {
            if (!password_reset_is_verified($pending)) {
                password_reset_verify_code(trim($_POST['code'] ?? ''));
                session_regenerate_id(true);
            }
            header('Location: ' . mypark_page_url('pages/account/forgot.php?step=reset'), true, 303);
            exit;
        }
        if ($action !== 'reset') throw new RuntimeException('Invalid request fields.', 400);
        password_reset_complete(
            $_POST['password'] ?? '',
            $_POST['confirm'] ?? ''
        );
        clear_account_login();
        session_regenerate_id(true);
        flash('Password updated. Sign in with your new password.');
        header('Location: ' . mypark_page_url('pages/login.php'), true, 303);
        exit;
    } catch (RuntimeException $error) {
        http_response_code($error->getCode());
        if ($error->getMessage() === PASSWORD_RESET_UNKNOWN_EMAIL || ($action === 'request' && $error->getCode() === 422)) {
            $emailError = $error->getMessage();
            $showReset = false;
        } else {
            $formError = $error->getMessage();
        }
    }
}

$pending = $_SESSION['password_reset_pending'] ?? null;
$showReset = $showReset && $pending !== null;
$showPassword = $showReset && password_reset_is_verified($pending);
$showCode = $showReset && !$showPassword;
$invalidCode = $showCode && ($_POST['action'] ?? '') === 'verify' && $formError !== '';
$unknownEmail = $emailError === PASSWORD_RESET_UNKNOWN_EMAIL;

head('Password recovery');
?>
<div<?= $showCode ? ' class="reset-code-layout"' : '' ?>>
<?php if (!$showReset): ?>
  <div class="password-reset-request-nav">
    <a class="btn btn-secondary" href="pages/login.php">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
      <?= te('Back to sign in') ?>
    </a>
  </div>
<?php endif; ?>
<section class="card narrow email-code-card password-reset-card<?= $showPassword ? ' password-reset-card--password' : '' ?><?= $showReset ? '' : ' password-reset-request' ?>" aria-labelledby="password-reset-heading">
  <h2 id="password-reset-heading"><?= te($showReset ? 'Reset your password' : 'Password Reset') ?></h2>
  <?php if ($formError !== ''): ?><p class="registration-summary" id="password-reset-error" role="alert"><?= te($formError) ?></p><?php endif; ?>
  <?php if ($showCode): ?>
    <p class="email-code-intro password-reset-intro" id="reset-code-intro">
      <?php if ($pending['expires_at'] <= time()): ?>
        <?= te('Your verification code has expired. Request a new code.') ?>
      <?php else: ?>
        <?= te('If this email is registered, we’ll send a six-digit code that expires in 10 minutes.') ?>
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <?php if ($showReset): ?>
    <p class="password-reset-email">
      <span id="password-reset-email-address"><?= $showPassword
          ? te('Resetting password for {email}', ['email' => $email])
          : e($email) ?></span>
    </p>
  <?php endif; ?>
  <?php if ($showCode): ?>
    <form method="post" action="pages/account/forgot.php?step=reset" id="reset-code-form">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="verify">
      <div class="email-code-field">
        <label for="reset-code"><?= te('Verification code') ?></label>
        <div class="reset-code-control" data-reset-code>
          <input class="email-code-input" id="reset-code" name="code" type="text" inputmode="numeric"
                 autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required
                 aria-describedby="reset-code-intro password-reset-email-address<?= $invalidCode ? ' password-reset-error' : '' ?>"
                 <?= $invalidCode ? 'aria-invalid="true"' : '' ?>>
          <div class="reset-code-slots" aria-hidden="true">
            <?php for ($slot = 0; $slot < 6; $slot++): ?><span></span><?php endfor; ?>
          </div>
        </div>
      </div>
    </form>
    <form method="post" action="pages/account/forgot.php?step=reset" id="reset-resend-form"
          class="password-reset-resend" data-resend-seconds="<?= email_delivery_wait('password_reset_delivery') ?>">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="resend">
      <span><?= te('Didn’t get a code?') ?></span>
      <button type="submit"><?= te('Resend code') ?></button>
      <span data-reset-countdown hidden></span>
    </form>
    <button type="submit" id="verify-reset-code" form="reset-code-form" class="email-code-submit">
      <span class="login-spinner" aria-hidden="true" hidden></span>
      <span data-verify-code-label><?= te('Verify email OTP') ?></span>
    </button>
    <span class="validation-sr-only" id="reset-code-status" role="status" aria-live="polite"></span>
  <?php elseif ($showPassword): ?>
    <form method="post" action="pages/account/forgot.php?step=reset" data-password-validation="reset" data-password-match-only>
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="reset">
      <div class="email-code-field">
        <label for="reset-password"><?= te('New password') ?></label>
        <div class="password-field__control">
          <input id="reset-password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        </div>
      </div>
      <div class="email-code-field">
        <label for="reset-password-confirm"><?= te('Confirm password') ?></label>
        <div class="password-field__control">
          <input id="reset-password-confirm" name="confirm" type="password" autocomplete="new-password" minlength="8"
                 aria-describedby="reset-confirm-error" required>
        </div>
        <p class="field-feedback" id="reset-confirm-error" aria-live="polite" hidden><span data-error-text></span></p>
      </div>
      <button type="submit" class="email-code-submit"><?= te('Reset password') ?></button>
    </form>
    <p class="email-code-back password-reset-back">
      <a class="password-reset-back-link" href="pages/login.php">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
        <?= te('Back to sign in') ?>
      </a>
    </p>
  <?php else: ?>
    <p class="email-code-intro" id="password-reset-request-intro"><?= te('Provide the email address associated with your account to recover your password.') ?></p>
    <form method="post" action="pages/account/forgot.php">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <input type="hidden" name="action" value="request">
      <div class="email-code-field">
        <label for="reset-email"><?= te('Email') ?> <span class="password-reset-required" aria-hidden="true">*</span></label>
        <input id="reset-email" type="email" name="email" autocomplete="email" placeholder="name@example.com"
               value="<?= e($email) ?>" aria-describedby="password-reset-request-intro<?= $emailError !== '' ? ' reset-email-error' : '' ?>"
               <?= $emailError !== '' ? 'aria-invalid="true"' : '' ?> required>
        <?php if ($emailError !== ''): ?>
          <p class="field-feedback" id="reset-email-error" role="alert"><?= te($emailError) ?></p>
        <?php endif; ?>
      </div>
      <?php if ($unknownEmail): ?>
        <p class="password-reset-try-email"><a href="pages/account/forgot.php#reset-email" data-reset-try-email><?= te('Try another email') ?></a></p>
      <?php endif; ?>
      <button type="submit" class="email-code-submit password-reset-send"><?= te('Send code') ?></button>
    </form>
    <?php if ($unknownEmail): ?>
      <p class="password-reset-create" data-reset-create-account><a href="pages/register.php"><?= te('Create an account') ?></a></p>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($showCode): ?>
    <p class="email-code-back password-reset-back">
      <a class="btn btn-secondary email-code-submit" href="pages/login.php"><?= te('Back to sign in') ?></a>
    </p>
  <?php endif; ?>
</section>
</div>
<?php if ($showCode || $unknownEmail): ?>
  <script src="assets/js/password-reset.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/password-reset.js') ?>" defer></script>
<?php elseif ($showPassword): ?>
  <script src="assets/js/account-form-validation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/account-form-validation.js') ?>" defer></script>
<?php endif; ?>
<?php foot(false); ?>

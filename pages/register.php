<?php
const MYPARK_AUTH_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/registration-verification.php';
require dirname(__DIR__) . '/includes/registration-smtp.php';
require_once dirname(__DIR__) . '/includes/password-requirements.php';

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['verify'])) {
    $token = $_GET['verify'];
    unset($_SESSION['registration_confirmation']);
    try {
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/', $token)) {
            throw new RuntimeException(REGISTRATION_LINK_INVALID, 422);
        }
        $tokenHash = hash('sha256', $token);
        registration_confirmation_request($tokenHash);
        $_SESSION['registration_confirmation'] = $tokenHash;
        $destination = 'register.php?step=confirm';
    } catch (RuntimeException $error) {
        $_SESSION['registration_link_error'] = $error->getMessage();
        $destination = isset($_SESSION['registration_pending']) ? 'register.php?step=verify' : 'register.php';
    }
    header('Location: ' . $destination, true, 303);
    exit;
}

$errors = [];
$formError = $_SESSION['registration_link_error'] ?? '';
unset($_SESSION['registration_link_error']);
$pending = $_SESSION['registration_pending'] ?? null;
$verifyScreen = ($_GET['step'] ?? '') === 'verify' && $pending !== null;
$confirmScreen = ($_GET['step'] ?? '') === 'confirm';
$verifiedScreen = $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['step'] ?? '') === 'verified'
    && !empty($_SESSION['registration_verified']);
$confirmation = null;
$action = $_POST['action'] ?? 'register';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
}
if ($confirmScreen || ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'confirm')) {
    $tokenHash = $_SESSION['registration_confirmation'] ?? '';
    try {
        $confirmation = registration_confirmation_request($tokenHash);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'confirm') {
            if (!hash_equals($tokenHash, $_POST['confirmation'] ?? '')) {
                throw new RuntimeException('Open your verification link again to confirm this registration.', 422);
            }
            registration_complete($tokenHash, $_POST['registration_password'] ?? '');
            $_SESSION['registration_verified'] = true;
            header('Location: register.php?step=verified', true, 303);
            exit;
        }
        $confirmationNeedsPassword = !registration_confirmation_is_local($tokenHash);
    } catch (RuntimeException $error) {
        $formError = $error->getMessage();
        http_response_code($error->getCode());
        if ($confirmation === null || $error->getCode() === 409) {
            unset($_SESSION['registration_confirmation']);
            $confirmation = null;
            $pending = $_SESSION['registration_pending'] ?? null;
            $verifyScreen = $pending !== null;
        } else {
            $confirmationNeedsPassword = !registration_confirmation_is_local($tokenHash);
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'register') {
    unset($_SESSION['registration_verified']);
    $verifyScreen = false;
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($name === '') $errors['name'] = 'Please enter your name.';
    elseif (preg_match_all('/./us', $name) < 2) $errors['name'] = 'Name must be at least 2 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter an email address like name@example.com.';
    $passwordError = new_password_requirements_error($password);
    if ($passwordError !== '') $errors['password'] = $passwordError;
    if (($_POST['confirm'] ?? '') === '') $errors['confirm'] = 'Please confirm your password.';
    elseif ($password !== ($_POST['confirm'] ?? '')) $errors['confirm'] = 'Passwords do not match.';

    if (registration_email_exists($email)) $errors['email'] = 'Email already registered.';

    [$profileFields, $profileErrors] = registration_profile_fields($_POST);
    $errors += $profileErrors;
    $profileImage = null;
    try {
        $profileImage = registration_profile_upload($_FILES['photo'] ?? null);
    } catch (RuntimeException $error) {
        $errors['photo'] = $error->getMessage();
    }

    if (!$errors) {
        $account = [];
        try {
            $account = [
                'name' => $name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
            ] + $profileFields;
            if ($profileImage !== null) $account['registration_photo'] = registration_stage_profile_photo($profileImage);
            $previousAccount = $_SESSION['registration_pending']['account'] ?? [];
            registration_issue_link($account, 'send_registration_link');
            if (($previousAccount['registration_photo'] ?? null) !== ($account['registration_photo'] ?? null)) {
                registration_cleanup_photo_after_commit($previousAccount);
            }
            header('Location: register.php?step=verify', true, 303);
            exit;
        } catch (RuntimeException $error) {
            registration_discard_profile_photo($account);
            http_response_code($error->getCode());
            $formError = $error->getMessage();
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($action !== 'resend') throw new RuntimeException('Invalid request fields.', 400);
        if ($pending === null) throw new RuntimeException('Start registration to request a verification link.', 422);
        if (registration_email_exists($pending['account']['email'])) {
            unset($_SESSION['registration_pending']);
            throw new RuntimeException('Email already registered.', 409);
        }
        $verifyScreen = true;
        $resendWait = registration_resend_wait($pending);
        if ($resendWait > 0) {
            header('Retry-After: ' . $resendWait);
            http_response_code(429);
        } else {
            registration_issue_link($pending['account'], 'send_registration_link');
            flash('A new verification link has been sent.');
            header('Location: register.php?step=verify', true, 303);
            exit;
        }
    } catch (RuntimeException $error) {
        http_response_code($error->getCode());
        $formError = $error->getMessage();
        $pending = $_SESSION['registration_pending'] ?? null;
        $verifyScreen = $pending !== null;
    }
}

$title = match (true) {
    $verifiedScreen => 'Email verified',
    $confirmation !== null => 'Verify your email',
    $verifyScreen => 'Check your inbox',
    default => 'Register',
};
$splitRegistration = !$verifiedScreen && $confirmation === null && !$verifyScreen;
head($title, 'register-page' . ($splitRegistration ? ' register-page--split' : ''));
?>
<?php if ($splitRegistration): ?>
  <link rel="stylesheet" href="assets/css/vehicle-select.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/vehicle-select.css') ?>">
  <link rel="stylesheet" href="assets/css/registration-split.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/registration-split.css') ?>">
<?php endif; ?>

<?php if ($verifiedScreen): ?>
  <section class="card narrow registration-verification registration-verification--success" aria-labelledby="verify-email-heading">
    <span class="registration-verification__icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>
    </span>
    <h1 id="verify-email-heading"><?= te($title) ?></h1>
    <p class="registration-verification__guidance"><?= te('Your account is ready. Sign in to start parking.') ?></p>
    <a class="btn registration-verification__signin" href="pages/login.php">
      <?= te('Sign in') ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
    </a>
    <p class="registration-verification__home"><a href="index.php"><?= te('Back to home') ?></a></p>
  </section>
<?php elseif ($confirmation !== null || $verifyScreen): ?>
  <?php if ($confirmation === null): ?>
    <div class="registration-verification-nav">
      <a class="btn btn-secondary" href="pages/register.php">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
        <?= te('Back') ?>
      </a>
    </div>
  <?php endif; ?>
  <section class="card narrow registration-verification<?= $confirmation === null ? ' registration-verification--inbox' : '' ?>" aria-labelledby="verify-email-heading">
    <div class="registration-verification__heading">
      <span class="registration-verification__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
      </span>
      <h1 id="verify-email-heading"><?= te($title) ?></h1>
    </div>
    <?php if ($confirmation !== null): ?>
      <p class="registration-verification__guidance"><?= te('Confirm your email address to create your account for {email}.',
          ['email' => $confirmation['account']['email']]) ?></p>
      <?php if ($formError !== ''): ?><p class="registration-summary" role="alert"><?= te($formError) ?></p><?php endif; ?>
      <form method="post" action="pages/register.php?step=confirm">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="confirm">
        <input type="hidden" name="confirmation" value="<?= e($tokenHash) ?>">
        <?php if ($confirmationNeedsPassword): ?>
          <div class="email-code-field">
            <label for="verification-password"><?= te('Password') ?></label>
            <div class="password-field__control">
              <input id="verification-password" name="registration_password" type="password" autocomplete="current-password"
                     aria-describedby="verification-password-hint" required>
            </div>
            <p class="hint" id="verification-password-hint"><?= te('Enter the password you chose when you registered.') ?></p>
          </div>
        <?php endif; ?>
        <button class="email-code-submit" type="submit"><?= te('Confirm registration') ?></button>
      </form>
    <?php else: $resendWait = registration_resend_wait($pending); ?>
      <?php if (registration_link_is_active($pending)): ?>
        <p class="registration-verification__recipient">
          <?= te('We sent a verification link to') ?>
          <strong><?= e($pending['account']['email']) ?></strong>
        </p>
        <p class="registration-verification__guidance"><?= te('The link expires in 10 minutes.') ?></p>
      <?php else: ?>
        <p class="registration-verification__guidance"><?= te('Request a new verification link to finish registering.') ?></p>
      <?php endif; ?>
      <?php if ($formError !== ''): ?><p class="registration-summary" role="alert"><?= te($formError) ?></p><?php endif; ?>
      <form id="registration-resend" method="post" action="pages/register.php?step=verify" class="registration-code-actions"
            data-resend-seconds="<?= $resendWait ?>">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="btn btn-secondary"><?= te('Resend verification link') ?></button>
        <?php if ($resendWait > 0): ?><noscript><?= te('You can resend the link in {seconds}s.', ['seconds' => $resendWait]) ?></noscript><?php endif; ?>
      </form>
    <?php endif; ?>
  </section>
<?php else: ?>
<div class="registration-split">
  <aside class="registration-split__welcome" aria-labelledby="registration-welcome-title">
    <a class="registration-split__brand" href="index.php" aria-label="MyPark">
      <img src="assets/images/brand/mypark-logo-dark.png" alt="MyPark" width="2240" height="736" decoding="async">
    </a>
    <div class="registration-split__intro">
      <h1 id="registration-welcome-title"><?= te('Welcome back') ?>!</h1>
      <p><?= te('To keep connected with us, please sign in with your personal info.') ?></p>
      <a class="btn registration-split__signin" href="pages/login.php"><?= te('Sign in') ?></a>
    </div>
  </aside>
  <section class="registration-split__form-panel" aria-labelledby="registration-form-title">
    <span id="registration-form-title" class="validation-sr-only"><?= te('Create member account') ?></span>
<form method="post" action="pages/register.php" enctype="multipart/form-data" class="card narrow registration-form" id="registration-form" data-password-validation="register" novalidate>
  <h2><?= te('Create member account') ?></h2>
  <?php if ($formError !== ''): ?><p class="registration-summary" role="alert"><?= te($formError) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= csrf() ?>">
  <div class="registration-field">
    <label for="register-name"><?= te('Full name') ?></label>
    <input id="register-name" name="name" placeholder="<?= te('Enter your full name') ?>" autocomplete="name" value="<?= e($_POST['name'] ?? '') ?>" aria-describedby="register-name-error" aria-invalid="<?= isset($errors['name']) ? 'true' : 'false' ?>" required>
    <p class="field-feedback" id="register-name-error" <?= !isset($errors['name']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['name'] ?? '') ?></span></p>
  </div>
  <div class="registration-field">
    <label for="register-email"><?= te('Email') ?></label>
    <input id="register-email" name="email" type="email" placeholder="<?= te('Enter your email address') ?>" autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>" aria-describedby="register-email-error" aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>" data-email-taken="<?= ($errors['email'] ?? '') === 'Email already registered.' ? 'true' : 'false' ?>" required>
    <p class="field-feedback" id="register-email-error" <?= !isset($errors['email']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['email'] ?? '') ?></span></p>
  </div>
  <div class="registration-optional-fields">
    <div class="registration-field">
      <label for="register-phone"><?= te('Phone number') ?> <?= te('(optional)') ?></label>
      <input id="register-phone" name="phone" type="tel" inputmode="numeric" placeholder="<?= te('Enter phone number') ?>" autocomplete="tel" maxlength="50" value="<?= e(is_string($_POST['phone'] ?? '') ? $_POST['phone'] ?? '' : '') ?>" aria-describedby="register-phone-error" aria-invalid="<?= isset($errors['phone']) ? 'true' : 'false' ?>">
      <p class="field-feedback" id="register-phone-error" <?= !isset($errors['phone']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['phone'] ?? '') ?></span></p>
    </div>
    <div class="registration-field">
      <?php $birthParts = registration_birth_date_parts($_POST);
      $birthDateMax = registration_birth_date_max();
      $birthMonths = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']; ?>
      <span class="registration-birth-date-label" id="register-birth-date-label"><?= te('Date of birth') ?> <?= te('(optional)') ?></span>
      <div class="registration-birth-date" role="group" aria-labelledby="register-birth-date-label" aria-describedby="register-birth_date-error">
        <select id="register-birth-month" name="birth_month" autocomplete="bday-month" aria-label="<?= te('Birth month') ?>" aria-describedby="register-birth_date-error" data-birth-part="month" data-select-search="off" aria-invalid="<?= isset($errors['birth_date']) ? 'true' : 'false' ?>">
          <option value=""><?= te('Month') ?></option>
          <?php foreach ($birthMonths as $index => $month): ?>
            <option value="<?= $index + 1 ?>" <?= (int)$birthParts['month'] === $index + 1 ? 'selected' : '' ?>><?= te($month) ?></option>
          <?php endforeach; ?>
        </select>
        <select id="register-birth-day" name="birth_day" autocomplete="bday-day" aria-label="<?= te('Birth day') ?>" aria-describedby="register-birth_date-error" data-birth-part="day" data-select-search="off" aria-invalid="<?= isset($errors['birth_date']) ? 'true' : 'false' ?>">
          <option value=""><?= te('Day') ?></option>
          <?php for ($day = 1; $day <= 31; $day++): ?>
            <option value="<?= $day ?>" <?= (int)$birthParts['day'] === $day ? 'selected' : '' ?>><?= $day ?></option>
          <?php endfor; ?>
        </select>
        <select id="register-birth-year" name="birth_year" autocomplete="bday-year" aria-label="<?= te('Birth year') ?>" aria-describedby="register-birth_date-error" data-birth-part="year" data-select-search="off" aria-invalid="<?= isset($errors['birth_date']) ? 'true' : 'false' ?>">
          <option value=""><?= te('Year') ?></option>
          <?php for ($year = (int)substr($birthDateMax, 0, 4); $year >= 1900; $year--): ?>
            <option value="<?= $year ?>" <?= $birthParts['year'] === (string)$year ? 'selected' : '' ?>><?= $year ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <input id="register-birth-date" name="birth_date" type="hidden" min="1900-01-01" max="<?= e($birthDateMax) ?>" value="<?= e(registration_birth_date_value($_POST) ?? '') ?>" aria-invalid="<?= isset($errors['birth_date']) ? 'true' : 'false' ?>">
      <p class="field-feedback" id="register-birth_date-error" <?= !isset($errors['birth_date']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['birth_date'] ?? '') ?></span></p>
    </div>
  </div>
  <div class="registration-field registration-photo" data-registration-photo>
    <label for="register-photo"><?= te('Profile picture') ?> <?= te('(optional)') ?></label>
    <div class="registration-photo__control" data-registration-dropzone>
      <span class="registration-photo__avatar" data-register-photo-initial aria-hidden="true">P</span>
      <img class="registration-photo__avatar" data-register-photo-preview alt="<?= te('Profile photo') ?>" width="48" height="48" hidden>
      <div class="registration-photo__selection">
        <input id="register-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="register-photo-hint register-photo-error" aria-invalid="<?= isset($errors['photo']) ? 'true' : 'false' ?>" data-size-error="<?= te('Photo must be under 2 MB.') ?>" data-type-error="<?= te('Use a valid JPG, PNG or WebP image.') ?>">
        <button class="btn btn-secondary registration-photo__remove" type="button" data-register-photo-remove hidden><?= te('Remove') ?></button>
        <p class="hint" id="register-photo-hint"><?= te('JPG, PNG or WebP, up to 2 MB.') ?> <span class="registration-photo__drop-hint"><?= te('You can also drag and drop a photo here.') ?></span></p>
      </div>
    </div>
    <p class="field-feedback" id="register-photo-error" <?= !isset($errors['photo']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['photo'] ?? '') ?></span></p>
  </div>
  <div class="password-field">
    <label for="register-password"><?= te('Create password') ?></label>
    <div class="password-field__control">
      <input id="register-password" type="password" name="password" minlength="8" placeholder="<?= te('Enter password') ?>" autocomplete="new-password" aria-describedby="register-password-requirements register-password-error" aria-invalid="<?= isset($errors['password']) ? 'true' : 'false' ?>"
             data-requirements-error="<?= te(PASSWORD_REQUIREMENTS_ERROR) ?>" required>
    </div>
    <?php render_password_requirements('register-password-requirements'); ?>
    <p class="field-feedback" id="register-password-error" <?= !isset($errors['password']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['password'] ?? '') ?></span></p>
  </div>
  <div class="password-field registration-confirm-field">
    <label for="register-confirm-password"><?= te('Confirm password') ?></label>
    <div class="password-field__control">
      <input id="register-confirm-password" type="password" name="confirm" placeholder="<?= te('Re-enter your password') ?>" autocomplete="new-password" aria-describedby="register-confirm-error register-password-match" aria-invalid="<?= isset($errors['confirm']) ? 'true' : 'false' ?>" required>
    </div>
    <p class="field-feedback" id="register-confirm-error" aria-live="polite" <?= !isset($errors['confirm']) ? 'hidden' : '' ?>><span data-error-text><?= te($errors['confirm'] ?? '') ?></span></p>
    <p class="password-match" id="register-password-match" role="status"></p>
  </div>
  <button type="submit"><?= te('Send verification link') ?></button>
</form>
  </section>
</div>

<?php endif; ?>
<?php if ($splitRegistration): ?>
<script src="assets/js/registration-profile.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/registration-profile.js') ?>" defer></script>
<script src="assets/js/vehicle-select.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/vehicle-select.js') ?>" defer></script>
<?php endif; ?>
<script src="assets/js/account-form-validation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/account-form-validation.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>

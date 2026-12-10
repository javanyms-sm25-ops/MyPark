<?php
const MYPARK_AUTH_PAGE = true;
const GOOGLE_SIGN_IN_CANCELLED = 'Google sign-in was cancelled. You can try again.';
require dirname(__DIR__) . '/includes/google-sign-in.php';

require_once dirname(__DIR__) . '/includes/demo-session.php';
$localPresentation = mypark_local_presentation();
$googleConfig = $localPresentation ? null : google_sign_in_config();
$googleCallback = !$localPresentation && $_SERVER['REQUEST_METHOD'] === 'GET'
    && (isset($_GET['state']) || isset($_GET['code']) || isset($_GET['error']));
$googleIdentity = null;
if ($googleCallback) {
    require_once dirname(__DIR__) . '/includes/demo-session.php';
    start_mypark_session();
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    // Perform the external exchange before taking the MyPark database lock.
    $googleIdentity = google_sign_in_callback($googleConfig, $_GET);
    if ($googleIdentity === null) {
        $_SESSION['google_sign_in_error'] = ($googleConfig !== null && ($_GET['error'] ?? '') === 'access_denied')
            ? GOOGLE_SIGN_IN_CANCELLED
            : GOOGLE_SIGN_IN_ERROR;
        header('Location: login.php', true, 303);
        exit;
    }
}

require dirname(__DIR__) . '/includes/bootstrap.php';

header('Cache-Control: private, no-store');
$signedInAccount = me();
if ($signedInAccount !== null) {
    header('Location: ' . mypark_page_url(mypark_portal_home($signedInAccount['role'])), true, 303);
    exit;
}

require dirname(__DIR__) . '/includes/login-recaptcha.php';
require_once dirname(__DIR__) . '/includes/login-attempts.php';

if ($googleCallback) {
    $result = google_sign_in_account(MyParkData::$records['users'], $googleIdentity);
    [$accountKey, $googleError] = $result;
    if ($accountKey !== null && sign_in_account(MyParkData::$records['users'][$accountKey], $accountKey, false)) exit;
    $_SESSION['google_sign_in_error'] = $googleError ?: GOOGLE_SIGN_IN_ERROR;
    $_SESSION['google_sign_in_error_params'] = $result[2] ?? [];
    header('Location: login.php', true, 303);
    exit;
}

$recaptchaPath = dirname(__DIR__) . '/config/recaptcha.local.php';
$recaptchaConfig = is_file($recaptchaPath) ? require $recaptchaPath : [];
$recaptchaSiteKey = $localPresentation ? '' : trim((string)($recaptchaConfig['site_key'] ?? ''));

$error = $_SESSION['google_sign_in_error'] ?? '';
$errorParams = $_SESSION['google_sign_in_error_params'] ?? [];
unset($_SESSION['google_sign_in_error'], $_SESSION['google_sign_in_error_params']);
$fieldErrors = [];
$email = '';
$rememberMe = ($_POST['remember_me'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'google-start') {
        if ($googleConfig !== null) google_sign_in_start($googleConfig);
        $_SESSION['google_sign_in_error'] = GOOGLE_SIGN_IN_ERROR;
        header('Location: login.php', true, 303);
        exit;
    }
    $error = '';
    $email = strtolower(trim($_POST['email'] ?? ''));
    if ($email === '') {
        $fieldErrors['email'] = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fieldErrors['email'] = 'Please enter a valid email address.';
    }
    if (($_POST['password'] ?? '') === '') {
        $fieldErrors['password'] = 'Please enter your password.';
    }

    if (!$fieldErrors && !$localPresentation) {
        $error = login_recaptcha_error($recaptchaConfig, $_POST['g-recaptcha-response'] ?? '');
    }

    if (!$fieldErrors && $error === '') {
        $attempt = password_login_attempt(MyParkData::$records['users'], $email, $_POST['password'], time());
        if (isset($attempt['account_key'])) {
            $key = $attempt['account_key'];
            if (sign_in_account(MyParkData::$records['users'][$key], $key, $rememberMe)) exit;
            $error = 'Sign in is temporarily unavailable. Please refresh the page and try again.';
        } elseif (isset($attempt['retry_after'])) {
            http_response_code(429);
            header('Retry-After: ' . $attempt['retry_after']);
            $error = 'Too many sign-in attempts. Try again in {minutes} min or reset your password.';
            $errorParams['minutes'] = (int)ceil($attempt['retry_after'] / 60);
        } else {
            $error = $attempt['error'];
            $errorParams = $attempt['error_params'] ?? [];
        }
    }
}

$blocked = in_array($error, [LOGIN_ACCOUNT_BLOCKED, LOGIN_ACCOUNT_BLOCKED_WITH_REASON, 'This account is blocked until {until} MYT. Reason: {reason}'], true);
$blockReason = trim((string)($errorParams['reason'] ?? ''));
$blockMessage = $blocked ? match (strtolower(str_replace('’', "'", rtrim($blockReason, '.')))) {
    "didn't pay compound after 1 year" => t('Your account has been blocked because a parking compound remains unpaid for over 1 year.'),
    '' => t('This account is blocked.'),
    default => t('Reason: {reason}', ['reason' => $blockReason]),
} : '';

head('Login', 'login-page');
?>

<form method="post" action="pages/login.php" class="card narrow login-form" id="login-form"
      data-recaptcha-required="<?= $localPresentation ? 'false' : 'true' ?>"
      data-recaptcha-site-key="<?= e($recaptchaSiteKey) ?>" novalidate>
  <h2><?= te('Welcome back') ?></h2>
  <p class="muted"><?= te('Find parking across Malaysia.') ?></p>
  <input type="hidden" name="csrf" value="<?= csrf() ?>">
  <div class="login-field">
    <label for="login-email"><?= te('Email address') ?></label>
    <input id="login-email" type="email" name="email" placeholder="<?= te('Enter your email address') ?>" autocomplete="username" value="<?= e($email) ?>" aria-describedby="login-email-error" aria-invalid="<?= isset($fieldErrors['email']) ? 'true' : 'false' ?>" required>
    <p class="field-feedback" id="login-email-error" aria-live="polite" <?= !isset($fieldErrors['email']) ? 'hidden' : '' ?>><span data-error-text><?= te($fieldErrors['email'] ?? '') ?></span></p>
  </div>
  <div class="password-field">
    <label for="login-password"><?= te('Password') ?></label>
    <div class="password-field__control">
      <input id="login-password" type="password" name="password" placeholder="<?= te('Enter your password') ?>" autocomplete="current-password" aria-describedby="login-password-error" aria-invalid="<?= isset($fieldErrors['password']) ? 'true' : 'false' ?>" required>
    </div>
    <p class="field-feedback" id="login-password-error" aria-live="polite" <?= !isset($fieldErrors['password']) ? 'hidden' : '' ?>><span data-error-text><?= te($fieldErrors['password'] ?? '') ?></span></p>
  </div>
  <div class="login-options">
    <label class="login-remember">
      <input type="checkbox" name="remember_me" value="1" <?= $rememberMe ? 'checked' : '' ?>>
      <span><?= te('Remember Me') ?></span>
    </label>
    <a class="login-forgot" href="pages/account/forgot.php"><?= te('Forgot password?') ?></a>
  </div>
  <p class="login-error<?= $error === GOOGLE_SIGN_IN_CANCELLED ? ' login-error--notice' : '' ?>" id="login-request-error" role="alert" tabindex="-1" <?= !$error || $blocked ? 'hidden' : '' ?>><span data-request-error><?= !$blocked ? te($error, $errorParams) : '' ?></span></p>
  <div class="login-blocked" id="login-blocked" tabindex="-1" aria-labelledby="login-blocked-title" aria-describedby="login-blocked-message" <?= !$blocked ? 'hidden' : '' ?>>
    <div class="login-blocked__notice" role="alert">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
           stroke-linecap="round" aria-hidden="true" focusable="false">
        <circle cx="12" cy="12" r="10"/><path d="M12 7v6m0 3.5h.01"/>
      </svg>
      <div>
        <strong id="login-blocked-title"><?= te('Account blocked') ?></strong>
        <p id="login-blocked-message"><?= e($blockMessage) ?></p>
      </div>
    </div>
    <p class="login-blocked__support"><a href="mailto:<?= e(mypark_support_email()) ?>"><?= te('Contact support') ?></a> <?= te('for help restoring access.') ?></p>
  </div>
  <button class="login-submit" type="submit"><span class="login-spinner" aria-hidden="true" hidden></span><span data-submit-label><?= te('Sign in') ?></span></button>
  <span class="validation-sr-only" id="login-status" role="status" aria-live="polite"></span>
  <p class="login-signup"><?= te('Don’t have an account?') ?> <a href="pages/register.php"><?= te('Sign up') ?></a></p>
  <?php if ($googleConfig !== null): ?>
    <div class="login-divider"><span><?= te('OR') ?></span></div>
    <button type="submit" form="google-login-form" class="login-google">
      <img src="assets/images/google-sign-in.png" width="20" height="20" alt="">
      <span><?= te('Continue with Google') ?></span>
    </button>
  <?php endif; ?>
  <details class="login-test-accounts">
    <summary><?= te('Test accounts') ?></summary>
    <dl class="login-test-account-list">
      <?php foreach ([
          MYPARK_ROLE_LABELS['superadmin'] => ['superadmin@park.com', 'super123'],
          MYPARK_ROLE_LABELS['admin'] => ['admin@park.com', 'admin123'],
          'Staff' => ['staff@park.com', 'staff123'],
          'Member' => ['user@park.com', 'user123'],
      ] as $testRole => [$testEmail, $testPassword]): ?>
        <div class="login-test-account">
          <dt><?= te($testRole) ?></dt>
          <dd>
            <span class="login-test-account__email"><?= e($testEmail) ?></span>
            <span class="login-test-account__password"><span><?= te('Password') ?>:</span><code><?= e($testPassword) ?></code></span>
          </dd>
        </div>
      <?php endforeach; ?>
    </dl>
  </details>

</form>
<?php if ($googleConfig !== null): ?>
  <form id="google-login-form" method="post" action="pages/login.php">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="google-start">
  </form>
<?php endif; ?>

<?php if ($recaptchaSiteKey !== ''): ?>
<script id="login-recaptcha-script" src="https://www.google.com/recaptcha/api.js?render=<?= rawurlencode($recaptchaSiteKey) ?>" async></script>
<?php endif; ?>
<script src="assets/js/login-validation.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/login-validation.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>

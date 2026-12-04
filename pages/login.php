<?php
const MYPARK_AUTH_PAGE = true;
const GOOGLE_SIGN_IN_CANCELLED = 'Google sign-in was cancelled. You can try again.';
require dirname(__DIR__) . '/includes/google-sign-in.php';

$googleConfig = google_sign_in_config();
$googleCallback = $_SERVER['REQUEST_METHOD'] === 'GET'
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
require dirname(__DIR__) . '/includes/login-recaptcha.php';

if ($googleCallback) {
    [$accountKey, $googleError] = google_sign_in_account(MyParkData::$records['users'], $googleIdentity);
    if ($accountKey !== null && sign_in_account(MyParkData::$records['users'][$accountKey], $accountKey, false)) exit;
    $_SESSION['google_sign_in_error'] = $googleError ?: GOOGLE_SIGN_IN_ERROR;
    header('Location: login.php', true, 303);
    exit;
}

$recaptchaPath = dirname(__DIR__) . '/config/recaptcha.local.php';
$recaptchaConfig = is_file($recaptchaPath) ? require $recaptchaPath : [];
$recaptchaSiteKey = trim((string)($recaptchaConfig['site_key'] ?? ''));

$error = $_SESSION['google_sign_in_error'] ?? '';
unset($_SESSION['google_sign_in_error']);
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

    if (!$fieldErrors) {
        $error = login_recaptcha_error($recaptchaConfig, $_POST['g-recaptcha-response'] ?? '');
    }

    if (!$fieldErrors && $error === '') {
        $user = null;
        $userIndex = null;

        foreach (MyParkData::$records['users'] as $index => $candidate) {
            if ($candidate['email'] === $email) {
                $user = $candidate;
                $userIndex = $index;
                break;
            }
        }

        if ($user && $user['blocked']) {
            $error = 'This account is blocked.';
        } elseif ($user && password_verify($_POST['password'] ?? '', $user['password'])) {
            if (sign_in_account($user, $userIndex, $rememberMe)) exit;
            $error = 'Sign in is temporarily unavailable. Please refresh the page and try again.';
        } else {
            $attempts = ($_SESSION['failures'][$email] ?? 0) + 1;
            $_SESSION['failures'][$email] = $attempts;

            if ($attempts >= 3 && $user) {
                MyParkData::$records['users'][$userIndex]['blocked'] = true;
                $error = 'Account blocked after 3 failed attempts. Ask an administrator to unblock it.';
            } else {
                $error = $attempts >= 3 ? 'Too many attempts. Try again later.' : 'Incorrect email or password.';
            }
        }
    }
}

head('Login');
?>

<form method="post" action="pages/login.php" class="card narrow login-form" id="login-form" data-recaptcha-site-key="<?= e($recaptchaSiteKey) ?>" novalidate>
  <h2><?= te('Welcome back') ?></h2>
  <p class="muted"><?= te('Find parking across Sabah.') ?></p>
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
  <p class="login-error<?= $error === GOOGLE_SIGN_IN_CANCELLED ? ' login-error--notice' : '' ?>" id="login-request-error" role="alert" tabindex="-1" <?= !$error ? 'hidden' : '' ?>><span data-request-error><?= te($error) ?></span></p>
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
  <details class="login-test-accounts"><summary><?= te('Test accounts') ?></summary><p class="hint">Superadmin: superadmin@park.com / super123<br>Admin: admin@park.com / admin123<br>Staff: staff@park.com / staff123<br>Member: user@park.com / user123</p></details>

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

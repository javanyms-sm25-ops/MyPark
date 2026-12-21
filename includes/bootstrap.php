<?php
require_once __DIR__ . '/page-paths.php';
require_once __DIR__ . '/demo-session.php';
if (session_status() !== PHP_SESSION_ACTIVE) start_mypark_session(!defined('MYPARK_DASHBOARD_BACKGROUND'));
require_once __DIR__ . '/localization.php';
require_once __DIR__ . '/parking-pricing.php';
require_once __DIR__ . '/parking-capacity.php';
require_once __DIR__ . '/parking-notifications.php';
require_once __DIR__ . '/ajax-table.php';
remember_selected_language();
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/database.php';
MyParkData::start();
require_once __DIR__ . '/business-rules.php';
require_once __DIR__ . '/wallet-rewards.php';
require_once __DIR__ . '/parking-refunds.php';
require_once __DIR__ . '/account-restrictions.php';
account_refresh_restrictions(time());
business_initialize();

// Create the initial accounts and locations once per workspace.
MyParkData::$records['users'] ??= mypark_initial_users();
foreach (MyParkData::$records['users'] as $key => $member) {
    if ($member['id'] === 4 && $member['email'] === 'user@park.com' && $member['name'] === 'Demo Member') {
        MyParkData::$records['users'][$key]['name'] = 'Jensen Huang';
        break;
    }
}
$tawauMarket = [
    'id' => 3,
    'name' => 'Tawau Tanjung Market',
    'city' => 'Tawau',
    'address' => 'Jalan Dunlop, Bandar Tawau, 91000',
    'lat' => 4.2434983,
    'lng' => 117.8847606,
];
MyParkData::$records['lots'] ??= [
 ['id'=>1,'name'=>'Kota Kinabalu Waterfront','city'=>'Kota Kinabalu','address'=>'Jalan Tun Fuad Stephens','rate'=>PARKING_HOURLY_CENTS / 100,'capacity'=>36,'oku_capacity'=>1,'lat'=>5.9804,'lng'=>116.0735],
 ['id'=>2,'name'=>'Sandakan Central Parking','city'=>'Sandakan','address'=>'Bandar Sandakan','rate'=>PARKING_HOURLY_CENTS / 100,'capacity'=>24,'lat'=>5.8402,'lng'=>118.1179],
 $tawauMarket + ['rate' => PARKING_HOURLY_CENTS / 100, 'capacity' => 30],
];
// Upgrade the old seed in place so existing sessions still reference the same location.
foreach (MyParkData::$records['lots'] as $key => $lot) {
    if ($lot['id'] === 3 && $lot['name'] === 'Tawau Town Centre'
        && !isset($lot['state']) && !isset($lot['deleted_at'])
        && ($lot['city'] ?? null) === 'Tawau' && ($lot['address'] ?? null) === 'Jalan Dunlop'
        && ($lot['lat'] ?? null) === 4.2498 && ($lot['lng'] ?? null) === 117.8871) {
        MyParkData::$records['lots'][$key] = array_replace($lot, $tawauMarket);
        break;
    }
}
MyParkData::$records['bookings'] ??= [];
complete_expired_bookings();
require_once __DIR__ . '/tar-umt-layout.php';
parking_install_tar_umt_layout(MyParkData::$records['lots'], MyParkData::$records['bookings']);
if (mypark_local_presentation() && mypark_database_name() === 'mypark_presentation'
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && ($_SESSION['mypark_workspace'] ?? 'shared') === 'shared') {
    require_once __DIR__ . '/presentation-data.php';
    presentation_seed();
}

if (isset($_SESSION['user'])) {
    $user = $_SESSION['user'];
    $account = MyParkData::$records['users'][$_SESSION['mypark_account_key'] ?? ''] ?? null;
    if (!$account || $account['id'] !== $user['id'] || $account['role'] !== $user['role'] || $account['blocked']
        || !account_login_matches_password($_SESSION, $account['password'])) {
        clear_account_login();
    }
    if (isset($_SESSION['user'])) {
        $_SESSION['user']['name'] = $account['name'];
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if (!defined('MYPARK_DASHBOARD_BACKGROUND') && ($method === 'POST'
            || ($method === 'GET' && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate') === 'navigate'
                && !str_starts_with(mypark_current_page(), 'api/')))) {
            record_account_activity($_SESSION['mypark_account_key']);
        }
        if (!empty($account['photo'])) {
            $_SESSION['user']['photo'] = $account['photo'];
        } else {
            unset($_SESSION['user']['photo']);
        }
    }
}

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function csrf(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function check_csrf(array $listFields = []): void {
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403); exit('Session expired. Refresh the page and try again.');
    }
    foreach ($_POST as $field => $value) {
        $values = is_array($value) && array_is_list($value) && in_array($field, $listFields, true) ? $value : [$value];
        foreach ($values as $item) {
            if (!is_string($item) || str_contains($item, "\0")) {
                http_response_code(400); exit('Invalid request fields.');
            }
        }
    }
}
function me(){return $_SESSION['user']??null;}

function record_account_activity(int|string $accountKey, bool $signedIn = false): void {
    $now = time();
    $last = MyParkData::$records['users'][$accountKey]['last_online_ts'] ?? 0;
    // Record sign-in immediately and avoid rewriting the account on every navigation.
    if ($now - $last >= ($signedIn ? 1 : 60)) {
        MyParkData::$records['users'][$accountKey]['last_online_ts'] = $now;
    }
}

function sign_in_account(array $user, int|string $accountKey, bool $remember): bool {
    if (!start_account_login($user['password'], $remember)) return false;

    unset(MyParkData::$records['users'][$accountKey]['login_attempts'], $_SESSION['failures'], $_SESSION['unknown_login_attempts']);
    $_SESSION['mypark_account_key'] = (string)$accountKey;
    $_SESSION['user'] = array_intersect_key($user, array_flip(['id', 'name', 'email', 'role', 'phone', 'photo']));
    record_account_activity($accountKey, signedIn: true);
    header('Location: ' . mypark_page_url(mypark_portal_home($user['role'])), true, 303);
    return true;
}

const CUSTOMER_WALLET_REQUIRED = 'Only customers can use the wallet or make payments.';

function can_use_customer_wallet(?array $account): bool {
    return ($account['role'] ?? null) === 'driver';
}

function &wallet(): array {
    if (!can_use_customer_wallet(me())) throw new RuntimeException(CUSTOMER_WALLET_REQUIRED, 403);
    $userId = me()['id'];
    MyParkData::$records['wallets'][$userId] ??= ['balance' => 30.00, 'transactions' => []];
    return MyParkData::$records['wallets'][$userId];
}
function require_login(){
    if (!me()) { header('Location: ' . mypark_page_url('pages/login.php')); exit; }
    foreach (MyParkData::$records['users'] as $key => $account) {
        if ($account['id'] === me()['id'] && !$account['blocked'] && $account['role'] === me()['role']) {
            $_SESSION['mypark_account_key'] = (string)$key;
            $_SESSION['user']['email'] = $account['email'];
            return;
        }
    }
    clear_account_login();
    http_response_code(403); exit('Your account is no longer available. Please sign in again.');
}
if (defined('MYPARK_SUPERADMIN_PAGE')) {
    require_login();
    if (me()['role'] !== 'superadmin') {
        http_response_code(403);
        exit('Forbidden');
    }
}
function require_customer_wallet(): void {
    require_login();
    if (!can_use_customer_wallet(me())) {
        http_response_code(403);
        exit(te(CUSTOMER_WALLET_REQUIRED));
    }
}
const PARKING_CANCELLATION_SECONDS = 180;
const PARKING_CANCELLATION_POLICY = 'Cancel within the first 3 minutes for a refund.';
const PARKING_SCHEDULED_CANCELLATION_POLICY = 'Cancel before parking starts or within the first 3 minutes for a refund.';
const PARKING_NO_REFUND_POLICY = 'Cancelling now will not issue a refund.';
const PARKING_REFUND_REVIEW_EXPIRED = 'The refund window has closed. Review the cancellation again to confirm without a refund.';

function booking_cancellation_deadline(array $booking): ?int {
    if (isset($booking['starts_at'])) {
        $start = booking_start($booking);
        return $start === null ? null : $start + PARKING_CANCELLATION_SECONDS;
    }
    $expiry = booking_expiry($booking);
    $hours = parking_duration_hours($booking['hours'] ?? null);
    if ($expiry === null || $hours === false) return null;
    $startedAt = $expiry - (int)($hours * 3600);
    return $startedAt + PARKING_CANCELLATION_SECONDS;
}

function complete_expired_bookings(): void {
    $now = time();
    $changed = false;
    foreach (MyParkData::$records['bookings'] as &$booking) {
        if (!in_array($booking['status'], ['active', 'scheduled'], true)) continue;
        $expiry = booking_expiry($booking);
        if ($expiry !== null && $expiry <= $now) {
            $booking['status'] = 'completed';
            business_settle_reward($booking);
            $changed = true;
        } elseif ($booking['status'] === 'scheduled' && parking_booking_is_live($booking, $now)) {
            $booking['status'] = 'active';
            $changed = true;
        }
    }
    unset($booking);
    if ($changed) MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
}
function cancel_booking(int $id, int $userId, string $reason = '', string $otherReason = '', bool $confirmWithoutRefund = false): void {
    $reason = $reason === '' ? 'Customer cancellation' : $reason;
    if ($reason !== 'Customer cancellation' && !in_array($reason, PARKING_CANCEL_REASONS, true)) {
        throw new RuntimeException('Choose a valid cancellation reason.', 422);
    }
    if ($reason === 'Other') {
        $otherReason = trim($otherReason);
        if (preg_match('/\A[\s\S]{0,500}\z/u', $otherReason) !== 1) {
            throw new RuntimeException('Keep your cancellation reason within 500 characters.', 422);
        }
        if ($otherReason !== '') $reason .= ': ' . $otherReason;
    }
    if (!can_cancel_own_parking()) throw new RuntimeException('Reservation status updates automatically.', 403);
    complete_expired_bookings();
    foreach (MyParkData::$records['bookings'] as &$booking) {
        if ($booking['id'] !== $id || $booking['user_id'] !== $userId) continue;
        if (!in_array($booking['status'], ['active', 'scheduled'], true)) {
            throw new RuntimeException('Only scheduled or active bookings can be cancelled.', 409);
        }
        $deadline = booking_cancellation_deadline($booking);
        $now = time();
        $refundOpen = $deadline !== null && $now < $deadline;
        if (!$refundOpen && !$confirmWithoutRefund) throw new RuntimeException(PARKING_REFUND_REVIEW_EXPIRED, 409);

        parking_add_notice($userId, [
            'type' => 'cancelled', 'location' => $booking['lot'], 'plate' => $booking['plate'],
        ]);
        $booking['status'] = 'cancelled';
        $booking['cancelled_at'] = $now;
        $booking['cancel_reason'] = $reason;
        if ($refundOpen && !$confirmWithoutRefund && parking_credit_refund($booking, $reason, $now)) {
            flash(['message' => 'Parking payment returned to your MyPark wallet.', 'type' => 'success']);
        }
        if ($refundOpen && !$confirmWithoutRefund && isset($booking['incentive'])) {
            $booking['incentive']['cost']=$booking['incentive']['discount'];
            $booking['incentive']['campaign_cost']=$booking['incentive']['discount'];
        }
        MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
        return;
    }
    throw new RuntimeException('Booking not found.', 404);
}
function can_cancel_own_parking(): bool {
    return can_use_customer_wallet(me());
}
function require_admin(){require_login();if(!in_array(me()['role'],['admin','superadmin'],true)){http_response_code(403);exit('Forbidden');}}
function flash(string|array|null $message = null): string|array|null {
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $message = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    return $message;
}
function profile_nav(array $account): void {
    $photo = $account['photo'] ?? '';
    $isDriver = $account['role'] === 'driver';
    $profilePage = $isDriver ? mypark_current_page() : '';
    $role = MYPARK_ROLE_LABELS[$account['role']] ?? ucfirst($account['role']);
    ?>
    <details class="profile-nav-menu" data-profile-nav-menu<?= $isDriver ? ' name="driver-header-panels"' : '' ?>>
      <summary class="profile-nav-trigger" aria-label="<?= te('Profile') ?>">
        <?php if ($photo): ?>
          <img class="profile-nav-avatar" src="<?= e($photo) ?>" alt="" width="32" height="32">
        <?php else:
            preg_match('/[\p{L}\p{N}]/u', $account['name'], $initial);
        ?>
          <span class="profile-nav-avatar profile-nav-initial" aria-hidden="true"><?= e(strtoupper($initial[0] ?? 'P')) ?></span>
        <?php endif; ?>
      </summary>
      <div class="profile-nav-options">
        <div class="profile-nav-account">
          <strong><?= e($account['name']) ?></strong>
          <small><?= te($role) ?></small>
        </div>
        <a href="pages/account/profile.php"<?= $profilePage === 'pages/account/profile.php' ? ' aria-current="page"' : '' ?>><?= te('Profile') ?></a>
        <?php if ($isDriver): ?>
          <a href="pages/account/oku-verification.php"<?= $profilePage === 'pages/account/oku-verification.php' ? ' aria-current="page"' : '' ?>><?= te('OKU Parking Verification') ?></a>
        <?php endif; ?>
        <a href="pages/account/logout.php"><?= te('Logout') ?></a>
      </div>
    </details>
    <?php
}

function head(string $title, string $bodyClass = '', bool $publicView = false): void {
    if (ajax_table_fragment() !== null) return;
    if ((me()['role'] ?? '') === 'staff') {
        require_once __DIR__ . '/staff-layout.php';
        staff_head($title);
        return;
    }
    $user = $publicView ? null : me();
    $isManagement = in_array($user['role'] ?? '', ['admin', 'superadmin'], true);
    $isDriver = ($user['role'] ?? '') === 'driver';
    $hasSkipLink = $isManagement || $isDriver;
    $message = flash();
    if ($isManagement) $bodyClass = trim($bodyClass . ' management-portal');
    if ($hasSkipLink) {
        $currentUrl = '/' . ltrim(str_replace('\\', '%5C', $_SERVER['REQUEST_URI'] ?? '/'), '/');
    } else {
        $links = $user
            ? ['pages/parking/dashboard.php' => 'Parking', 'pages/payments/receipts.php' => 'Receipts', 'pages/payments/compound.php' => 'Compounds']
            : [];
        if ($publicView && in_array(me()['role'] ?? '', ['admin', 'superadmin'], true)) {
            $links = [mypark_portal_home(me()['role']) => 'Back to dashboard'] + $links;
        }
    }
    header('Content-Language: ' . current_language());
    ?>
    <!doctype html>
    <html lang="<?= e(current_language()) ?>">
    <head>
      <meta charset="utf-8">
      <base href="<?= e(mypark_site_base()) ?>">
      <meta name="viewport" content="width=device-width,initial-scale=1">
      <title><?= $title === 'MyPark' ? 'MyPark' : te($title) . ' - MyPark' ?></title>
      <link rel="icon" type="image/png" sizes="1254x1254" href="assets/images/brand/favicon.png">
      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
      <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
      <script src="assets/js/loading.js"></script>
      <script src="assets/js/theme.js"></script>
      <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/style.css') ?>">
      <link rel="stylesheet" href="assets/css/glass.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/glass.css') ?>">
      <link rel="stylesheet" href="assets/css/ajax-tables.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/ajax-tables.css') ?>">
      <?php if ($isManagement): ?>
        <link rel="stylesheet" href="assets/css/management.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/management.css') ?>">
      <?php elseif ($isDriver): ?>
        <link rel="stylesheet" href="assets/css/customer.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/customer.css') ?>">
        <link rel="stylesheet" href="assets/css/customer-onboarding.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/customer-onboarding.css') ?>">
      <?php endif; ?>
    </head>
    <body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
      <?php if ($hasSkipLink): ?>
        <a class="<?= $isDriver ? 'driver-skip-link' : 'management-skip-link' ?>"
           href="<?= e($currentUrl . '#main-content') ?>"><?= te('Skip to content') ?></a>
      <?php endif; ?>
      <?php if ($isDriver): ?>
        <?php require __DIR__ . '/driver-navigation.php'; ?>
      <?php else: ?>
        <header class="site-header<?= $isManagement ? ' management-header' : '' ?>">
          <?php if ($isManagement): ?>
          <a class="logo management-brand" href="index.php">
            <span class="management-brand__mark" aria-hidden="true"></span>
            <span class="management-brand__text">
              <strong>MyPark</strong>
              <small><?= te($user['role'] === 'superadmin' ? 'Management Portal' : 'Operations Admin Portal') ?></small>
            </span>
          </a>
          <?php else: ?>
          <a class="logo" href="index.php" aria-label="MyPark"></a>
          <?php endif; ?>
          <nav class="site-nav" id="site-navigation" aria-label="<?= te('Main menu') ?>">
            <?php if ($isManagement): ?>
              <?php require __DIR__ . '/management-navigation.php'; ?>
            <?php elseif ($links): ?>
              <div class="nav-pages">
                <?php foreach ($links as $href => $label): ?><a href="<?= e($href) ?>"><?= te($label) ?></a><?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if ($isManagement): ?><div class="management-nav-controls"><?php endif; ?>
              <?php if ($user && !$isManagement): ?>
                <div class="nav-account">
                  <?php profile_nav($user); ?>
                </div>
              <?php endif; ?>
              <div class="nav-preferences">
                <?php if ($user): ?>
                  <?php language_switcher(); ?>
                  <?php require __DIR__ . '/theme-toggle.php'; ?>
                <?php else: ?>
                  <div class="nav-theme-sign-in">
                    <?php require __DIR__ . '/theme-toggle.php'; ?>
                    <?php language_switcher(); ?>
                    <a href="pages/login.php"><?= te('Sign In') ?></a>
                  </div>
                <?php endif; ?>
              </div>
            <?php if ($isManagement): ?></div><?php endif; ?>
          </nav>
          <?php if ($isManagement): ?>
            <div class="management-header-actions">
              <?php require __DIR__ . '/notification-menu.php'; ?>
              <?php profile_nav($user); ?>
            </div>
          <?php elseif ($user): ?>
            <?php require __DIR__ . '/notification-menu.php'; ?>
          <?php endif; ?>
        </header>
      <?php endif; ?>
      <main<?= $hasSkipLink ? ' id="main-content" tabindex="-1"' : '' ?>>
      <?php localized_flash($message ?? ''); ?>
      <?php if (($user['role'] ?? null) === 'driver') require __DIR__ . '/account-restriction-notice.php'; ?>
    <?php
}

function mypark_support_email(): string {
    return filter_var(getenv('MYPARK_SUPPORT_EMAIL'), FILTER_VALIDATE_EMAIL) ?: 'support@gmail.com';
}

function foot(bool $showChatbot = true, array $vehicleState = []): void {
    if (ajax_table_fragment() !== null) {
        ob_clean();
        if (http_response_code() < 400) http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        exit(t('Table unavailable.'));
    }
    if ((me()['role'] ?? '') === 'staff') {
        require_once __DIR__ . '/staff-layout.php';
        staff_foot($showChatbot);
        return;
    }
    ?>
      </main>
      <footer>
        <section><b>MyPark</b><p><?= te('Simple parking.') ?></p></section>
        <section>
          <b><?= te('Contact') ?></b>
          <?php $supportEmail = mypark_support_email(); ?>
          <p>+60 88 000 000<br>
            <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a></p>
        </section>
        <section>
          <b><?= te('Help') ?></b>
          <p><a href="pages/support/support.php?view=faq"><?= te('FAQ') ?></a><br>
            <a href="pages/support/support.php"><?= te('Customer support') ?></a><br>
            <a href="pages/account/profile.php"><?= te('My profile') ?></a></p>
        </section>
      </footer>
      <div id="toast-stack" class="pe-toast-stack" role="region" aria-label="<?= te('Notifications') ?>"></div>
      <div id="toast-status" class="pe-toast-announcer" role="status" aria-live="polite" aria-atomic="true"></div>
      <div id="toast-alert" class="pe-toast-announcer" role="alert" aria-live="assertive" aria-atomic="true"></div>
      <?php require __DIR__ . '/confirmation-dialog.php'; ?>
      <?php locale_client_scripts(); ?>
      <script src="assets/js/payment.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/payment.js') ?>"></script>
      <script src="assets/js/ajax-tables.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/ajax-tables.js') ?>"></script>
      <script src="assets/js/toasts.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/toasts.js') ?>"></script>
      <script src="assets/js/app.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/app.js') ?>"></script>
      <script src="assets/js/select-search.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/select-search.js') ?>" defer></script>
      <?php if ((me()['role'] ?? '') === 'driver'): ?>
        <script src="assets/js/wallet-pin-field.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/wallet-pin-field.js') ?>"></script>
      <?php endif; ?>
      <?php if (me()): ?><script src="assets/js/notifications.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/notifications.js') ?>"></script><?php endif; ?>
      <?php if ($showChatbot && in_array(me()['role'] ?? 'guest', ['guest', 'driver'], true)) require __DIR__ . '/parking-chat.php'; ?>
      <?php if ((me()['role'] ?? '') === 'driver') require __DIR__ . '/customer-onboarding-overlay.php'; ?>
    </body>
    </html>
    <?php
}

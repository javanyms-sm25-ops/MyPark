<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require dirname(__DIR__, 2) . '/includes/parking-booking.php';
require_once dirname(__DIR__, 2) . '/includes/oku-verification.php';
require_once dirname(__DIR__, 2) . '/includes/wallet-pin.php';
require_once dirname(__DIR__, 2) . '/includes/registration-profile.php';

// Older open Profile forms still submit their proof to the dedicated page.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['oku_action'])) {
    require __DIR__ . '/oku-verification.php';
    return;
}

$fromParking = ($_GET['from'] ?? '') === 'parking';
$bookingContext = ($_GET['from'] ?? '') === 'booking' ? ['from' => 'booking'] + parking_resume_fields($_GET) : ($fromParking ? ['from' => 'parking'] : []);
$profilePage = 'pages/account/profile.php' . ($bookingContext ? '?' . http_build_query($bookingContext) : '');
$editProfilePage = 'pages/account/profile.php?' . http_build_query($bookingContext + ['edit' => '1']);
$editingProfile = ($_GET['edit'] ?? '') === '1';
$isStaff = me()['role'] === 'staff';
$canManageWallet = can_use_customer_wallet(me());
$pinContext = wallet_pin_payment_context($_GET);
$pinError = '';
$profileError = '';
$phoneError = '';
$removePhoto = false;
$rewardProfileError = '';
$name = me()['name'];
$phone = me()['phone'] ?? '';
$editor = is_string($_GET['vehicle_edit'] ?? null) ? $_GET['vehicle_edit'] : '';
$vehicleError = '';
$vehicleFormInput = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_reward_profile') {
    require_customer_wallet();
    try {
        save_member_reward_profile(MyParkData::$records['users'][$_SESSION['mypark_account_key']],
            $_POST['birth_date'] ?? '', trim($_POST['mykad'] ?? ''), $_POST['current_password'] ?? '');
        flash('Personal details saved.');
        header('Location: ' . mypark_page_url('pages/account/profile.php#reward-profile'), true, 303);
        exit;
    } catch (RuntimeException $error) {
        $rewardProfileError = $error->getMessage();
        http_response_code(422);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_wallet_pin') {
    require_customer_wallet();
    $account = MyParkData::$records['users'][$_SESSION['mypark_account_key']];
    $wallet =& wallet();
    try {
        wallet_pin_save($wallet, $_POST['wallet_pin'] ?? '', $_POST['confirm_pin'] ?? '', $_POST['current_password'] ?? '', $account['password']);
        flash(['message' => 'Wallet PIN saved.', 'type' => 'success']);
        header('Location: ' . mypark_page_url((wallet_pin_payment_url($pinContext) ?? 'pages/account/profile.php#wallet-pin')), true, 303);
        exit;
    } catch (WalletPinException $error) {
        $editingProfile = false;
        $pinError = $error->getMessage();
        http_response_code($error->getCode());
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vehicle_action'])) {
    if (me()['role'] !== 'driver') {
        http_response_code(403);
        exit('Vehicle management is available to customers.');
    }
    try {
        $updated = change_saved_vehicle(me()['id'], $_POST);
        if ($fromParking && $_POST['vehicle_action'] === 'add') {
            change_saved_vehicle(me()['id'], ['vehicle_action' => 'select', 'vehicle_id' => $updated['id']]);
            flash($updated['message']);
            header('Location: ' . mypark_page_url('pages/parking/dashboard.php#selected-vehicle'), true, 303);
            exit;
        }
        flash($updated['message']);
        header('Location: ' . mypark_page_url($profilePage . '#my-vehicles'), true, 303);
        exit;
    } catch (InvalidArgumentException | RuntimeException $error) {
        $vehicleError = $error->getMessage();
        $vehicleFormInput = ['plate' => $_POST['plate'] ?? '', 'name' => $_POST['vehicle_name'] ?? ''];
        $editor = match ($_POST['vehicle_action']) {
            'add' => 'new',
            'edit' => $_POST['vehicle_id'] ?? '',
            default => '',
        };
        http_response_code($error->getCode() ?: 422);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $isStaff ? me()['name'] : (is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '');
    $phoneInput = $_POST['phone'] ?? '';
    $phone = is_string($phoneInput) ? $phoneInput : '';
    [, $phoneErrors] = registration_profile_fields(['phone' => $phoneInput]);
    $phoneError = $phoneErrors['phone'] ?? '';
    $error = $phoneError;
    $photo = null;
    if ($error === '' && !$isStaff && (strlen($name) < 2 || strlen($name) > 100)) {
        $error = 'Enter a name of 2–100 characters and a phone number of up to 50 characters.';
    }
    $accountKey = (string)$_SESSION['mypark_account_key'];
    $upload = $_FILES['photo'] ?? [];
    $uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    $removePhoto = $uploadError === UPLOAD_ERR_NO_FILE && ($_POST['remove_photo'] ?? '') === '1';
    if ($error === '' && $uploadError !== UPLOAD_ERR_NO_FILE) {
        try {
            $path = $upload['tmp_name'] ?? null;
            if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new RuntimeException('Photo must be under 2 MB.');
            }
            if ($uploadError !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
                throw new RuntimeException('Photo upload failed. Please choose the file again.');
            }
            $bytes = @file_get_contents($path, false, null, 0, 2_000_001);
            if ($bytes === false) throw new RuntimeException('Photo upload failed. Please choose the file again.');
            if (strlen($bytes) > 2_000_000) throw new RuntimeException('Photo must be under 2 MB.');
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
                || (@getimagesizefromstring($bytes)['mime'] ?? null) !== $mime) {
                throw new RuntimeException('Use a valid JPG, PNG or WebP image.');
            }
            $photo = MyParkData::setProfilePhoto($accountKey, $mime, $bytes);
        } catch (RuntimeException $uploadFailure) {
            $error = $uploadFailure->getMessage();
        }
    }
    if ($error) {
        $profileError = $error;
        $editingProfile = true;
        http_response_code(422);
    } else {
        $_SESSION['user']['name'] = $name;
        $_SESSION['user']['phone'] = $phone;
        if ($removePhoto) {
            MyParkData::removeProfilePhoto($accountKey);
            unset($_SESSION['user']['photo']);
        } elseif ($photo !== null) {
            $_SESSION['user']['photo'] = $photo;
        }
        MyParkData::$records['users'][$accountKey]['name'] = $name;
        MyParkData::$records['users'][$accountKey]['phone'] = $phone;
        MyParkData::$records['ops_revision'] = (MyParkData::$records['ops_revision'] ?? 0) + 1;
        flash('Profile updated.');
        header('Location: ' . mypark_page_url($profilePage), true, 303);
        exit;
    }
}
$vehicles = [];
$defaultVehicle = null;
header('Cache-Control: private, no-store');
if (me()['role'] === 'driver' && !$editingProfile) {
    try {
        $vehicleState = saved_vehicle_state(me()['id']);
        $vehicles = $vehicleState['vehicles'];
        $defaultVehicle = $vehicleState['default_id'];
    } catch (RuntimeException $error) {
        $vehicleError = $error->getMessage();
        http_response_code(503);
    }
}
$profile = me();
$memberOverview = !$editingProfile && $profile['role'] === 'driver';
$profilePhoto = $profile['photo'] ?? '';
$editingPhoto = $removePhoto ? '' : $profilePhoto;
$profileRole = MYPARK_ROLE_LABELS[$profile['role']] ?? ucfirst($profile['role']);
preg_match('/[\p{L}\p{N}]/u', $profile['name'], $profileInitial);
head($editingProfile ? 'Edit profile' : 'Profile');
?>
<link rel="stylesheet" href="assets/css/profile.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/profile.css') ?>">
<div class="profile-page<?= $memberOverview ? ' profile-page--member-overview' : '' ?>">
<?php if ($editingProfile): ?>
<h1 class="profile-page-title"><?= te('Edit profile') ?></h1>
<form method="post" action="<?= e($editProfilePage) ?>" enctype="multipart/form-data" class="card profile-editor">
  <input type="hidden" name="csrf" value="<?= csrf() ?>">
  <?php if ($profileError !== '' && $phoneError === ''): ?>
    <p class="profile-editor-error" role="alert"><?= te($profileError) ?></p>
  <?php endif; ?>
  <section class="profile-photo-editor" data-profile-photo-editor aria-labelledby="profile-photo-title">
      <div class="profile-avatar-frame">
        <img class="profile-avatar" data-photo-preview alt="<?= te('Profile photo') ?>" width="80" height="80"
          <?php if ($editingPhoto): ?>src="<?= e($editingPhoto) ?>"<?php else: ?>hidden<?php endif; ?>>
        <span class="profile-avatar-initial" data-photo-initial aria-hidden="true" <?= $editingPhoto ? 'hidden' : '' ?>><?= e(strtoupper($profileInitial[0] ?? 'P')) ?></span>
        <button type="button" class="profile-crop-trigger" data-open-photo-crop aria-haspopup="dialog"
          aria-label="<?= te('Profile Picture Preview') ?>" hidden></button>
      </div>
      <div class="profile-photo-content">
        <h2 id="profile-photo-title"><?= te('Profile photo') ?></h2>
        <div class="profile-photo-controls">
          <input type="hidden" name="remove_photo" value="<?= $removePhoto ? '1' : '0' ?>">
          <input class="validation-sr-only" id="profilePhoto" type="file" name="photo" accept="image/jpeg,image/png,image/webp"
            aria-describedby="profilePhotoHint profilePhotoFeedback">
          <label for="profilePhoto" class="btn btn-secondary profile-photo-action" data-choose-profile-photo><?= te('Choose photo') ?></label>
          <button type="button" class="btn btn-secondary profile-photo-action" data-edit-profile-photo aria-haspopup="dialog" hidden><?= te('Edit photo') ?></button>
          <button type="button" class="btn btn-secondary profile-photo-action profile-photo-remove" data-remove-profile-photo
            aria-label="<?= te('Remove profile photo') ?>" hidden><?= te('Remove') ?></button>
        </div>
        <p class="profile-photo-hint" id="profilePhotoHint"><?= te('JPG, PNG or WebP, up to 2 MB.') ?> <span class="profile-drop-hint"><?= te('You can also drag and drop a photo here.') ?></span></p>
        <p class="profile-photo-filename" data-photo-filename role="status"><?= $removePhoto ? te('Profile photo will be removed when you save.') : '' ?></p>
        <p class="field-feedback" id="profilePhotoFeedback" aria-live="polite" aria-atomic="true"></p>
      </div>
  </section>
  <section class="profile-edit-details" aria-labelledby="profile-details-title">
    <h2 id="profile-details-title"><?= te('Account details') ?></h2>
    <div class="profile-fields">
      <?php if (!$isStaff): ?>
        <div class="profile-field">
          <label for="profile-name"><?= te('Full name') ?></label>
          <input id="profile-name" name="name" value="<?= e($name) ?>" autocomplete="name" minlength="2" maxlength="100" required>
        </div>
      <?php endif; ?>
      <div class="profile-field">
        <label for="profile-phone"><?= te('Mobile number (optional)') ?></label>
        <input id="profile-phone" type="tel" name="phone" value="<?= e($phone) ?>" placeholder="<?= te('Enter phone number') ?>" inputmode="numeric" autocomplete="tel" maxlength="50" aria-describedby="profile-phone-error" aria-invalid="<?= $phoneError !== '' ? 'true' : 'false' ?>">
        <p id="profile-phone-error" class="profile-phone-error" role="alert"<?= $phoneError === '' ? ' hidden' : '' ?>><?= te($phoneError) ?></p>
      </div>
    </div>
  </section>
  <div class="profile-save">
    <a class="btn btn-secondary" href="<?= e($profilePage) ?>"><?= te('Cancel') ?></a>
    <button type="submit"><?= te('Save profile') ?></button>
  </div>
</form>
<dialog class="profile-crop-dialog" aria-labelledby="profile-crop-title">
  <header class="profile-crop-header">
    <button type="button" data-crop-close aria-label="<?= te('Close') ?>"><span aria-hidden="true">←</span></button>
    <h2 id="profile-crop-title" tabindex="-1" autofocus><?= te('Profile Picture Preview') ?></h2>
  </header>
  <div class="profile-crop-stage" data-crop-stage tabindex="0" aria-describedby="profile-crop-hint">
    <span class="validation-sr-only" id="profile-crop-hint"><?= te('Drag the photo or use the arrow keys to adjust the crop.') ?></span>
    <div class="profile-crop-photo" data-crop-photo aria-hidden="true"></div>
    <div class="profile-crop-ring" data-crop-ring aria-hidden="true"></div>
    <div class="profile-crop-tools">
      <button type="button" data-crop-out aria-label="<?= te('Zoom out') ?>">−</button>
      <button type="button" data-crop-in aria-label="<?= te('Zoom in') ?>">+</button>
      <button type="button" data-crop-rotate aria-label="<?= te('Rotate photo') ?>" title="<?= te('Rotate photo') ?>">↻</button>
      <button type="button" data-crop-reset><?= te('Reset crop') ?></button>
    </div>
  </div>
  <p class="field-feedback" data-crop-feedback role="alert"></p>
  <div class="profile-crop-actions">
    <input type="file" accept="image/jpeg,image/png,image/webp" data-crop-replacement hidden>
    <button type="button" class="btn btn-secondary" data-crop-reselect><?= te('Choose another photo') ?></button>
    <button type="button" data-crop-confirm><?= te('Confirm profile picture') ?></button>
  </div>
</dialog>
<script src="assets/js/profile-photo-crop.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/profile-photo-crop.js') ?>" defer></script>
<script src="assets/js/profile-phone-validation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/profile-phone-validation.js') ?>" defer></script>
<?php else: ?>
<?php if ($memberOverview): ?>
<nav class="profile-breadcrumb" aria-label="<?= te('Breadcrumb') ?>">
  <a href="<?= e(mypark_page_url('pages/parking/dashboard.php')) ?>"><?= te('Home') ?></a>
  <span aria-hidden="true">/</span>
  <h1 aria-current="page"><?= te('My profile') ?></h1>
</nav>
<?php else: ?>
<h1 class="profile-page-title"><?= te('My profile') ?></h1>
<?php endif; ?>
<section class="profile-hero" aria-labelledby="profile-identity">
  <?php if ($profilePhoto): ?>
    <button type="button" class="profile-avatar-frame profile-avatar-trigger" aria-haspopup="dialog"
        aria-controls="account-photo-preview" aria-label="<?= te('Preview profile picture for {name}', ['name' => $profile['name']]) ?>"
        data-account-photo-preview="<?= te('Profile picture of {name}', ['name' => $profile['name']]) ?>">
      <img class="profile-avatar" src="<?= e($profilePhoto) ?>" width="96" height="96" alt="">
    </button>
  <?php else: ?>
    <div class="profile-avatar-frame">
      <span class="profile-avatar-initial" aria-hidden="true"><?= e(strtoupper($profileInitial[0] ?? 'P')) ?></span>
    </div>
  <?php endif; ?>
  <div class="profile-identity">
    <h2 id="profile-identity"><?= e($profile['name']) ?></h2>
    <span class="profile-role"><?= te($profileRole) ?></span>
  </div>
  <a class="btn profile-edit-link" href="<?= e($editProfilePage) ?>"><?= te('Edit profile') ?></a>
</section>
<div class="profile-overview<?= $profile['role'] === 'driver' ? ' profile-overview--member' : ($isStaff ? ' profile-overview--staff' : '') ?>">
<?php if ($isStaff): ?>
  <?php require dirname(__DIR__, 2) . '/includes/staff-profile.php'; ?>
<?php else: ?>
  <section class="card profile-details-card" aria-labelledby="profile-details-title">
    <h2 id="profile-details-title"><?= te('Account details') ?></h2>
    <dl class="profile-info">
      <div><dt><?= te('Name') ?></dt><dd><?= e($profile['name']) ?></dd></div>
      <div><dt><?= te('Phone') ?></dt><dd><?= $phone !== '' ? e($phone) : te('Not added') ?></dd></div>
      <div>
        <dt><?= te('Email') ?></dt>
        <dd><?= e($profile['email']) ?></dd>
      </div>
    </dl>
    <?php if ($canManageWallet) require dirname(__DIR__, 2) . '/includes/member-reward-profile-view.php'; ?>
    <?php if ($canManageWallet): ?><h3 class="profile-security-title"><?= te('Account security') ?></h3><?php endif; ?>
    <a class="profile-account-link" href="pages/account/change-email.php"><?= te('Change email address') ?> <span aria-hidden="true">→</span></a>
    <a class="profile-account-link" href="pages/account/change-password.php"><?= te('Change password') ?> <span aria-hidden="true">→</span></a>
    <?php if ($canManageWallet): ?>
      <?php
        $hasWalletPin = wallet_pin_is_set(wallet());
        $pinReturnUrl = wallet_pin_payment_url($pinContext);
      ?>
      <details class="profile-wallet-pin" id="wallet-pin" <?= $pinError !== '' || ($_GET['pin'] ?? '') === '1' ? 'open' : '' ?>>
        <summary class="profile-account-link">
          <?= te($hasWalletPin ? 'Manage wallet PIN' : 'Set up wallet PIN') ?>
          <svg class="profile-wallet-pin__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </summary>
        <form class="profile-wallet-pin__form wallet-pin-settings__form" method="post" action="<?= e(wallet_pin_settings_url($pinContext)) ?>">
          <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
          <input type="hidden" name="action" value="save_wallet_pin">
          <p class="wallet-pin-settings__description"><?= te('Use a 6-digit PIN for wallet payments.') ?></p>
          <?php if ($pinError !== ''): ?><p class="field-feedback" role="alert"><?= te($pinError) ?></p><?php endif; ?>
          <div class="wallet-pin-fields">
            <label><?= te('Current password') ?>
              <input name="current_password" type="password" autocomplete="current-password" required>
            </label>
            <label class="wallet-pin-field"><?= te($hasWalletPin ? 'New wallet PIN' : '6-digit wallet PIN') ?>
              <input data-wallet-pin name="wallet_pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required>
            </label>
            <label class="wallet-pin-field"><?= te('Confirm wallet PIN') ?>
              <input data-wallet-pin name="confirm_pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{6}" maxlength="6" required>
            </label>
          </div>
          <div class="wallet-pin-settings__actions">
            <?php if ($pinReturnUrl !== null): ?>
              <a class="btn btn-secondary" href="<?= e($pinReturnUrl) ?>"><?= te('Back to payment') ?></a>
            <?php endif; ?>
            <button type="submit"><?= te('Save wallet PIN') ?></button>
          </div>
        </form>
      </details>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php if ($profile['role'] === 'driver'): ?>
  <div class="profile-member-tools">
  <?php require dirname(__DIR__, 2) . '/includes/customer-onboarding-profile.php'; ?>
  <?php
    $editVehicle = $vehicles[$editor] ?? null;
    $editing = $editor === 'new' || $editVehicle !== null;
    $initialVehicle = $vehicleFormInput ?? $editVehicle ?? ['plate' => '', 'name' => ''];
    $editorUrl = 'pages/account/profile.php?' . http_build_query($bookingContext + ['vehicle_edit' => $editor]) . '#vehicle-editor';
  ?>
  <section class="card profile-vehicles-card" id="my-vehicles" aria-labelledby="my-vehicles-title">
    <div class="vehicle-toolbar">
      <h2 id="my-vehicles-title"><?= te('My vehicles') ?></h2>
      <?php if (!$editing): ?>
        <a class="btn" href="<?= e('pages/account/profile.php?' . http_build_query($bookingContext + ['vehicle_edit' => 'new']) . '#vehicle-editor') ?>"><?= te('Add vehicle') ?></a>
      <?php endif; ?>
    </div>
    <?php if ($vehicleError): ?><p class="booking-error" role="alert"><?= te($vehicleError) ?></p><?php endif; ?>
    <?php if ($editing): ?>
      <form class="vehicle-editor" method="post" action="<?= e($editorUrl) ?>" id="vehicle-editor" aria-labelledby="vehicle-editor-title">
        <h3 id="vehicle-editor-title"><?= te($editVehicle === null ? 'Add vehicle' : 'Edit vehicle') ?></h3>
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="vehicle_action" value="<?= $editVehicle === null ? 'add' : 'edit' ?>">
        <?php if ($editVehicle !== null): ?><input type="hidden" name="vehicle_id" value="<?= e($editor) ?>"><?php endif; ?>
        <label for="profile-vehicle-plate"><?= te('Vehicle plate') ?></label>
        <input id="profile-vehicle-plate" name="plate" value="<?= e($initialVehicle['plate']) ?>" placeholder="SAB 1234" maxlength="<?= VEHICLE_PLATE_MAX_LENGTH ?>" autocapitalize="characters" required>
        <label for="profile-vehicle-name"><?= te('Vehicle name (optional)') ?></label>
        <input id="profile-vehicle-name" name="vehicle_name" value="<?= e($initialVehicle['name']) ?>" placeholder="<?= te('e.g., My Myvi, Family SUV') ?>" maxlength="40">
        <div class="parking-actions vehicle-editor__actions">
          <a class="btn btn-secondary vehicle-editor__cancel" href="<?= e($profilePage . '#my-vehicles') ?>"><?= te('Cancel') ?></a>
          <button><?= te('Save') ?></button>
        </div>
      </form>
    <?php endif; ?>
    <?php if (!$vehicles): ?><p class="profile-empty-state"><?= te('No saved vehicles yet.') ?></p><?php endif; ?>
    <?php if ($vehicles): ?>
      <ul class="vehicle-list">
        <?php foreach ($vehicles as $vehicleId => $vehicle): ?>
          <?php $isDefault = (string)$vehicleId === $defaultVehicle; ?>
          <li class="vehicle-list-item">
            <div class="profile-vehicle-identity">
              <strong><?= e($vehicle['plate']) ?></strong>
              <?php if ($isDefault): ?><span class="tag active"><?= te('Default') ?></span><?php endif; ?>
              <?php if ($vehicle['name'] !== ''): ?><div class="muted"><?= e($vehicle['name']) ?></div><?php endif; ?>
            </div>
            <div class="parking-actions profile-vehicle-actions">
              <a class="btn btn-secondary vehicle-secondary-link profile-vehicle-edit" href="<?= e('pages/account/profile.php?' . http_build_query($bookingContext + ['vehicle_edit' => $vehicleId]) . '#vehicle-editor') ?>" aria-label="<?= te('Edit {plate}', ['plate' => $vehicle['plate']]) ?>"><?= te('Edit') ?></a>
              <form method="post" action="<?= e($profilePage . '#my-vehicles') ?>" class="parking-actions">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="vehicle_id" value="<?= e($vehicleId) ?>">
                <?php if (!$isDefault): ?>
                  <button class="ghost" name="vehicle_action" value="default" aria-label="<?= te('Set {plate} as default', ['plate' => $vehicle['plate']]) ?>"><?= te('Set as default') ?></button>
                <?php endif; ?>
                <button class="danger" name="vehicle_action" value="delete" aria-label="<?= te('Remove {plate}', ['plate' => $vehicle['plate']]) ?>" data-confirm-title="<?= te('Remove vehicle') ?>" data-confirm="<?= te('Remove {plate} from your saved vehicles?', ['plate' => $vehicle['plate']]) ?>"><?= te('Remove') ?></button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <?php require dirname(__DIR__, 2) . '/includes/oku-profile.php'; ?>
  </div>
<?php endif; ?>
</div>
<?php endif; ?>
</div>
<?php if (!$editingProfile && $profilePhoto) require dirname(__DIR__, 2) . '/includes/account-photo-preview.php'; ?>
<?php if (!$editingProfile && $canManageWallet) require dirname(__DIR__, 2) . '/includes/date-range-dialog.php'; ?>
<script src="assets/js/vehicles.js" defer></script>
<?php foot(showChatbot: me()['role'] !== 'driver'); ?>

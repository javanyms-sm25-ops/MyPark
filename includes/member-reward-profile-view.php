<?php
$rewardProfile = MyParkData::$records['users'][$_SESSION['mypark_account_key']];
$rewardProfileDraft = $rewardProfileError !== '' && ($_POST['action'] ?? '') === 'save_reward_profile' ? $_POST : [];
$rewardBirthDate = is_string($rewardProfileDraft['birth_date'] ?? null) ? $rewardProfileDraft['birth_date'] : '';
$rewardMyKad = is_string($rewardProfileDraft['mykad'] ?? null) ? $rewardProfileDraft['mykad'] : '';
?>
<details class="profile-reward-details" id="reward-profile" aria-labelledby="reward-profile-title"<?= $rewardProfileError !== '' || isset($_GET['birthday']) ? ' open' : '' ?>>
  <summary id="reward-profile-title">
    <span class="profile-reward-details__label">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false">
        <circle cx="12" cy="7" r="3"/><path d="M5 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2"/>
      </svg>
      <?= te('Birthday and identity details') ?>
    </span>
    <svg class="profile-reward-details__chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
  </summary>
  <form class="profile-reward-details__form" method="post" action="pages/account/profile.php#reward-profile" novalidate>
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="save_reward_profile">
    <?php // Identify the reauthentication account so MyKad is not mistaken for a login username. ?>
    <input type="email" id="reward-profile-username" name="username" value="<?= e($rewardProfile['email'] ?? '') ?>" autocomplete="username" hidden>
    <p class="profile-reward-details__description"><?= te('Add your birthday for annual rewards. MyKad is optional and is stored as a protected fingerprint. It is not used to verify your identity or determine reward eligibility.') ?></p>
    <?php if ($rewardProfileError !== ''): ?><p class="profile-reward-details__error" role="alert"><?= te($rewardProfileError) ?></p><?php endif; ?>
    <div class="wallet-pin-fields profile-reward-details__fields">
      <label class="wallet-pin-field"><?= te('Date of birth') ?>
        <?php if (!empty($rewardProfile['birth_date'])): ?>
          <span><?= e($rewardProfile['birth_date']) ?></span>
        <?php else: ?>
          <input type="date" id="member-birth-date" name="birth_date" value="<?= e($rewardBirthDate) ?>" min="1900-01-01" max="<?= e(registration_birth_date_max()) ?>" autocomplete="bday" data-single-date>
        <?php endif; ?>
      </label>
      <label class="wallet-pin-field"><?= te('MyKad number (optional)') ?>
        <input type="text" name="mykad" value="<?= e($rewardMyKad) ?>" placeholder="<?= te('Enter MyKad number') ?>" inputmode="numeric" maxlength="14" autocomplete="off" spellcheck="false" aria-describedby="member-mykad-hint">
        <small id="member-mykad-hint"<?= empty($rewardProfile['mykad_digest']) ? ' class="profile-mykad-format-hint"' : '' ?>><?= empty($rewardProfile['mykad_digest']) ? te('12 digits, with or without hyphens.') : te('Protected fingerprint saved. Leave blank to keep it.') ?></small>
      </label>
      <label class="wallet-pin-field"><?= te('Current password') ?>
        <div class="password-field__control">
          <input type="password" name="current_password" id="reward-current-password" placeholder="<?= te('Enter your current password') ?>" autocomplete="current-password" required>
        </div>
      </label>
    </div>
    <button class="btn" type="submit"><?= te('Save personal details') ?></button>
  </form>
</details>

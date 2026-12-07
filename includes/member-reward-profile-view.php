<?php $rewardProfile = MyParkData::$records['users'][$_SESSION['mypark_account_key']]; ?>
<details class="profile-wallet-pin" id="reward-profile" <?= $rewardProfileError !== '' || isset($_GET['birthday']) ? 'open' : '' ?>>
  <summary class="profile-account-link"><?= te('Birthday and identity details') ?></summary>
  <form class="profile-wallet-pin__form" method="post" action="pages/account/profile.php#reward-profile">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="save_reward_profile">
    <p class="muted"><?= te('Add your birthday for annual rewards. MyKad is optional and is stored as a protected fingerprint. It is not used to verify your identity or determine reward eligibility.') ?></p>
    <?php if ($rewardProfileError !== ''): ?><p role="alert"><?= te($rewardProfileError) ?></p><?php endif; ?>
    <div class="wallet-pin-fields">
      <label class="wallet-pin-field"><?= te('Date of birth') ?>
        <?php if (isset($rewardProfile['birth_date'])): ?>
          <span><?= e($rewardProfile['birth_date']) ?></span>
        <?php else: ?>
          <input type="date" id="member-birth-date" name="birth_date" min="1900-01-01" max="<?= e(date('Y-m-d')) ?>" autocomplete="bday" data-single-date>
        <?php endif; ?>
      </label>
      <label class="wallet-pin-field"><?= te('MyKad number (optional)') ?>
        <input type="password" name="mykad" inputmode="numeric" maxlength="14" autocomplete="off">
        <small><?= empty($rewardProfile['mykad_digest']) ? te('12 digits, with or without hyphens.') : te('Protected fingerprint saved. Leave blank to keep it.') ?></small>
      </label>
      <label class="wallet-pin-field"><?= te('Current password') ?>
        <input type="password" name="current_password" autocomplete="current-password" required>
      </label>
    </div>
    <button class="btn" type="submit"><?= te('Save personal details') ?></button>
  </form>
</details>

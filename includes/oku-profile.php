<?php
$submission = oku_current_submission(me()['id']);
$okuStatus = $submission['status'] ?? 'not_submitted';
$okuBadge = match ($okuStatus) {
    'pending' => 'pending',
    'approved' => 'available',
    'rejected' => 'cancelled',
    default => '',
};
$okuUrl = 'pages/account/oku-verification.php' . ($bookingContext ? '?' . http_build_query($bookingContext) : '');
?>
<section class="card profile-oku-card" id="oku-parking-verification" aria-labelledby="oku-profile-heading">
  <div class="profile-oku-heading">
    <img class="profile-oku-icon" src="assets/images/oku-parking.png" width="64" height="64" alt="">
    <div class="profile-oku-heading__text">
      <h2 id="oku-profile-heading"><?= te('OKU Parking Verification') ?></h2>
      <p><?= te('Verify eligibility to book designated OKU bays') ?></p>
    </div>
  </div>
  <p class="profile-oku-status"><?= te('Status') ?> <span class="tag <?= e($okuBadge) ?>"><?= te(OKU_STATUS_LABELS[$okuStatus]) ?></span></p>
  <a class="btn btn-secondary profile-oku-link" href="<?= e($okuUrl) ?>"><?= te('Open verification page') ?><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 12h16m-6-6 6 6-6 6"/></svg></a>
</section>

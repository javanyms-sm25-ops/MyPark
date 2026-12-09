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
    <span class="profile-oku-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="10" cy="4" r="2" fill="currentColor" stroke="none"/><path d="M10 7v7h6l4 6 2-1M10 10h5M7 11a6 6 0 1 0 8 8"/></svg>
    </span>
    <div class="profile-oku-heading__text">
      <h2 id="oku-profile-heading"><?= te('OKU Parking Verification') ?></h2>
      <p><?= te('Verify eligibility to book designated OKU bays') ?></p>
    </div>
  </div>
  <p class="profile-oku-status"><?= te('Status') ?> <span class="tag <?= e($okuBadge) ?>"><?= te(OKU_STATUS_LABELS[$okuStatus]) ?></span></p>
  <a class="btn btn-secondary profile-oku-link" href="<?= e($okuUrl) ?>"><?= te('Open verification page') ?><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 12h16m-6-6 6 6-6 6"/></svg></a>
</section>

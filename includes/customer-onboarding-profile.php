<?php
require_once __DIR__ . '/customer-onboarding.php';
$onboarding = customer_onboarding_state();
$tourResume = ($onboarding['tour_status'] ?? '') === 'in_progress';
$tourStep = $tourResume ? (int)($onboarding['tour_step'] ?? 1) : 1;
$tourStops = customer_tour_stops();
?>
<section class="card" id="getting-started-help" aria-labelledby="getting-started-help-title">
  <h2 id="getting-started-help-title"><?= te('Getting Started') ?></h2>
  <p><em><?= te('Learn how to use MyPark quickly and easily.') ?></em></p>
  <div class="profile-actions">
    <a class="btn btn-secondary" href="pages/parking/dashboard.php?guide=1"><?= te('View Guide') ?></a>
    <a class="btn btn-secondary" href="<?= e(customer_tour_url($tourStops, $tourStep)) ?>"><?= te('Take a Tour') ?></a>
  </div>
</section>


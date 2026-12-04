<?php
require_once __DIR__ . '/customer-onboarding.php';
$onboarding = customer_onboarding_state();
$tourResume = ($onboarding['tour_status'] ?? '') === 'in_progress';
$tourStep = $tourResume ? (int)($onboarding['tour_step'] ?? 1) : 1;
$tourStops = customer_tour_stops();
?>
<section class="card" id="getting-started-help" aria-labelledby="getting-started-help-title">
  <h2 id="getting-started-help-title"><?= te('Getting started') ?></h2>
  <div class="profile-actions">
    <a class="btn btn-secondary" href="pages/parking/dashboard.php?guide=1"><?= te(customer_onboarding_guide_label($onboarding)) ?></a>
    <a class="btn btn-secondary" href="<?= e(customer_tour_url($tourStops, $tourStep)) ?>"><?= te($tourResume ? 'Resume product tour' : 'Take a tour') ?></a>
  </div>
</section>


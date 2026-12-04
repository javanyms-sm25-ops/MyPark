<?php
require_once __DIR__ . '/customer-onboarding.php';
$onboarding = customer_onboarding_state();
$onboardingPage = mypark_current_page();
$guideManual = ($_GET['guide'] ?? '') === '1';
$guideOpen = $onboardingPage === 'pages/parking/dashboard.php' && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !isset($_GET['tour']) && !isset($_GET['cancel_session'])
    && ($guideManual || (!empty($onboarding['new_customer']) && ($onboarding['status'] ?? '') === 'pending'));
$stepKey = ($onboarding['status'] ?? '') === 'completed' ? 'replay_step' : 'step';
$guideStep = max(1, min(CUSTOMER_ONBOARDING_STEPS, (int)($onboarding[$stepKey] ?? 1)));
$tourStops = isset($_GET['tour']) ? customer_tour_stops() : [];
$tourStop = customer_tour_step($tourStops);
if (!$guideOpen && !$tourStop && ($onboardingPage !== 'pages/parking/dashboard.php' || empty($onboarding['new_customer']))) return;
?>
<div data-onboarding-config data-csrf="<?= e(csrf()) ?>" data-endpoint="api/customer-onboarding.php"
     data-step-text="<?= te('Step {step} of {total}') ?>"></div>
<?php if ($guideOpen): ?>
  <dialog class="welcome-guide" aria-labelledby="guide-title-<?= $guideStep ?>" data-guide data-start="<?= $guideStep ?>">
    <div class="welcome-guide__banner">
      <span class="logo" role="img" aria-label="MyPark"></span>
    </div>
    <div class="welcome-guide__body">
      <p class="validation-sr-only" data-guide-progress aria-live="polite" aria-atomic="true"><?= te('Step {step} of {total}', ['step' => $guideStep, 'total' => CUSTOMER_ONBOARDING_STEPS]) ?></p>
      <div data-guide-content>
        <ol class="welcome-guide__progress" role="list" aria-label="<?= te('Welcome guide progress') ?>">
          <?php foreach (['Welcome', 'Add vehicle', 'Find parking', 'Wallet', 'Ready to park'] as $index => $label):
              $number = $index + 1;
          ?>
            <li data-guide-milestone<?= $guideStep === $number ? ' aria-current="step"' : '' ?>>
              <span class="welcome-guide__step-marker" aria-hidden="true"><span><?= $number ?></span></span>
              <span class="welcome-guide__step-label"><?= te($label) ?></span>
            </li>
          <?php endforeach; ?>
        </ol>
        <section data-guide-step="1" hidden>
          <h2 tabindex="-1" id="guide-title-1"><?= te('Welcome to MyPark Sabah, {name}', ['name' => me()['name']]) ?></h2>
          <p><?= te('Find a place to park, reserve a space and manage your parking from one account.') ?></p>
        </section>
        <section data-guide-step="2" hidden>
          <h2 tabindex="-1" id="guide-title-2"><?= te('Add your first vehicle') ?></h2>
          <?php if (!empty($vehicleState['vehicles'])): ?>
            <p><?= te('You already have a saved vehicle. You can choose it when you book or add another plate in My vehicles.') ?></p>
          <?php else: ?>
            <p><?= te('Save one or more number plates in your profile. At checkout, choose the vehicle you will park.') ?></p>
            <a class="btn btn-secondary" href="pages/account/profile.php?vehicle_edit=new#vehicle-editor" data-guide-vehicle><?= te('Add vehicle') ?></a>
          <?php endif; ?>
        </section>
        <section data-guide-step="3" hidden>
          <h2 tabindex="-1" id="guide-title-3"><?= te('Find and reserve parking') ?></h2>
          <ol class="welcome-guide__steps">
            <li><?= te('Pick a location, then choose when to park and for how long.') ?></li>
            <li><?= te('Check availability. Where there is a bay map, choose a numbered space on the map or from the list.') ?></li>
            <li><?= te('Choose your vehicle, check the plate and total, then confirm your reservation.') ?></li>
          </ol>
        </section>
        <section data-guide-step="4" hidden>
          <h2 tabindex="-1" id="guide-title-4"><?= te('Wallet and rewards') ?></h2>
          <p><?= te('Check your balance and top up when needed. Use your wallet to pay for parking and check wallet activity for top-ups, payments and reward credits.') ?></p>
          <p><?= te('Earn points on eligible completed parking and redeem them for parking credit. View the current terms in your wallet.') ?></p>
        </section>
        <section data-guide-step="5" hidden>
          <h2 tabindex="-1" id="guide-title-5"><?= te('Ready to park') ?></h2>
          <p><?= te('Choose a location to get started. If you need an accessible bay, you can apply for OKU parking verification from My Profile.') ?></p>
          <a class="btn btn-secondary" href="pages/account/profile.php#my-vehicles" data-guide-finish><?= te('Manage my vehicles') ?></a>
          <a class="btn btn-secondary" href="pages/parking/dashboard.php" data-guide-finish><?= te('Explore my dashboard') ?></a>
        </section>
      </div>
      <p data-onboarding-error role="alert" hidden><?= te('We couldn’t save your progress. Try again.') ?></p>
      <button type="button" class="btn btn-secondary" data-onboarding-close hidden><?= te('Close for now') ?></button>
      <div class="onboarding-actions">
        <button type="button" class="btn btn-secondary" data-guide-skip><?= te('Skip guide') ?></button>
        <div>
          <button type="button" class="btn btn-secondary" data-guide-back><?= te('Back') ?></button>
          <button type="button" class="btn" data-guide-next data-start="<?= te('Get started') ?>" data-next="<?= te('Next') ?>"
            data-skip="<?= te(empty($vehicleState['vehicles']) ? 'Skip for now' : 'Next') ?>" data-finish="<?= te('Find parking') ?>"></button>
        </div>
      </div>
    </div>
  </dialog>
<?php endif; ?>
<?php if ($tourStop): [$page, $selector, $title, $description] = $tourStops[$tourStop]; ?>
  <section class="product-tour card" role="dialog" aria-labelledby="tour-title" data-product-tour hidden
    data-selector="<?= e($selector) ?>" data-step="<?= $tourStop ?>">
    <p class="onboarding-meta"><?= te('Step {step} of {total}', ['step' => $tourStop, 'total' => count($tourStops)]) ?></p>
    <h2 id="tour-title" tabindex="-1"><?= te($title) ?></h2>
    <p><?= te($description) ?></p>
    <p data-tour-missing hidden><?= te('This feature is not shown on this page right now. You can continue the tour.') ?></p>
    <p data-onboarding-error role="alert" hidden><?= te('We couldn’t save your progress. Try again.') ?></p>
      <button type="button" class="btn btn-secondary" data-onboarding-close hidden><?= te('Close for now') ?></button>
    <div class="onboarding-actions">
      <button type="button" class="btn btn-secondary" data-tour-close="skip"><?= te('Skip tour') ?></button>
      <div>
        <?php if ($tourStop > 1): ?>
          <a class="btn btn-secondary" href="<?= e(customer_tour_url($tourStops, $tourStop - 1)) ?>" data-tour-next="<?= $tourStop - 1 ?>"><?= te('Back') ?></a>
        <?php endif; ?>
        <?php if ($tourStop < count($tourStops)): ?>
          <a class="btn" href="<?= e(customer_tour_url($tourStops, $tourStop + 1)) ?>" data-tour-next="<?= $tourStop + 1 ?>"><?= te('Next') ?></a>
        <?php else: ?>
          <button type="button" class="btn" data-tour-close="finish"><?= te('Finish') ?></button>
        <?php endif; ?>
      </div>
    </div>
  </section>
<?php endif; ?>
<script src="assets/js/customer-onboarding.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/customer-onboarding.js') ?>" defer></script>


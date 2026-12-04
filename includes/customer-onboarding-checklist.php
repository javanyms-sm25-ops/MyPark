<?php
$onboarding = customer_onboarding_state();
if (!empty($onboarding['new_customer']) && empty($onboarding['checklist_hidden'])):
    $checklist = [
        ['Complete account registration', true, null],
        ['Add your first vehicle', $vehicleState['vehicles'] !== [], 'pages/account/profile.php?vehicle_edit=new#vehicle-editor'],
        ['Explore parking locations', !empty($onboarding['explored_parking']), 'pages/parking/find_parking.php'],
        ['Make your first reservation', (bool)array_filter($bookings,
            static fn(array $booking): bool => in_array($booking['status'], ['active', 'scheduled', 'completed'], true)), 'pages/parking/find_parking.php'],
    ];
    $done = count(array_filter(array_column($checklist, 1)));
?>
<section class="card getting-started" aria-labelledby="getting-started-title" data-onboarding-checklist>
  <div class="getting-started__header">
    <h2 id="getting-started-title"><?= te('Getting started') ?></h2>
    <button type="button" class="btn btn-secondary" data-checklist-hide><?= te('Hide checklist') ?></button>
  </div>
  <p id="getting-started-progress"><?= te('{done} of {total} complete', ['done' => $done, 'total' => count($checklist)]) ?></p>
  <progress max="<?= count($checklist) ?>" value="<?= $done ?>" aria-labelledby="getting-started-progress"></progress>
  <ul>
    <?php foreach ($checklist as [$label, $checked, $url]): ?>
      <li><span class="getting-started__mark" data-done="<?= $checked ? 'true' : 'false' ?>" aria-hidden="true"><?= $checked ? '✓' : '○' ?></span>
        <?php if ($checked): ?><span class="validation-sr-only"><?= te('Complete') ?></span><?php endif; ?>
        <?php if ($url && !$checked): ?><a href="<?= e($url) ?>"><?= te($label) ?></a><?php else: ?><?= te($label) ?><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <a class="btn btn-secondary" href="pages/parking/dashboard.php?guide=1"><?= te(customer_onboarding_guide_label($onboarding)) ?></a>
  <p data-onboarding-error role="alert" hidden><?= te('We couldn’t save your progress. Try again.') ?></p>
</section>
<?php endif; ?>


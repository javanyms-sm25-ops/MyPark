
<section class="card active-parking" aria-labelledby="active-parking-title" data-active-parking
    <?= !$parkingCount && empty($managementError) ? 'data-parking-idle' : '' ?>
    data-server-time="<?= e($parkingNow) ?>" data-reminder-seconds="<?= e(PARKING_REMINDER_SECONDS) ?>">
  <div class="active-parking__heading">
    <span class="active-parking__icon dashboard-card-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" focusable="false">
        <path d="M5 17v2m14-2v2M4 11l1.5-4A2 2 0 0 1 7.4 5h9.2a2 2 0 0 1 1.9 2l1.5 4M7 14h.01M17 14h.01"/>
        <rect x="3" y="10" width="18" height="7" rx="2"/>
      </svg>
    </span>
    <h2 id="active-parking-title" tabindex="-1"><?= te('Active parking') ?></h2>
  </div>
  <?php if (!empty($managementError) && $focusSession === false): ?>
    <p class="active-parking__error" role="alert" tabindex="-1" data-parking-action-error><?= te($managementMessage) ?></p>
  <?php endif; ?>
  <?php foreach ($parkingSessions as $index => ['booking' => $session, 'end' => $end, 'duration' => $duration]): ?>
    <?php
      $remaining = $end === null ? null : $end - $parkingNow;
      $endingSoon = $remaining !== null && $remaining <= PARKING_REMINDER_SECONDS;
      $endDate = $end === null || date('Y-m-d', $end) === date('Y-m-d', $parkingNow) ? '' : date('Y-m-d', $end);
      $showActionError = !empty($managementError) && $openSessionId === $session['id'];
      $deadline = booking_cancellation_deadline($session);
      $canCancel = $deadline !== null && $parkingNow < $deadline;
      $deadlineLabel = $deadline === null ? '' : date(
          date('Y-m-d', $deadline) === date('Y-m-d', $parkingNow) ? 'g:i:s A' : 'j M, g:i:s A',
          $deadline
      ) . ' MYT';
      $cancelHintId = 'dashboard-cancellation-' . $session['id'];
      $bayType = parking_booking_bay_type($session);
      $destination = parking_switch_destination($session);
      $needsApproval = $destination === 'oku' && !oku_is_approved($userId);
    ?>
    <div class="active-parking__session" data-dashboard-parking-session data-expires="<?= e($end ?? '') ?>"
        <?= $endingSoon ? 'data-ending-soon' : '' ?> <?= $index > 0 ? 'hidden' : '' ?>>
      <div class="active-parking__clock">
        <?php if ($end !== null): ?>
          <p class="active-parking__label" data-parking-time-label><?= te($endingSoon ? 'Parking ends soon' : 'Time remaining') ?></p>
          <p class="active-parking__countdown" data-parking-countdown hidden></p>
          <?php if ($duration !== null): ?>
            <progress class="active-parking__progress" value="<?= e(min($duration, $remaining)) ?>"
                max="<?= e($duration) ?>" aria-label="<?= te('Time remaining') ?>"></progress>
          <?php endif; ?>
          <p class="active-parking__end">
            <span><?= te('Ends at') ?></span>
            <time datetime="<?= e(date(DATE_ATOM, $end)) ?>"><?= e(date('g:i A', $end)) ?> MYT<?= $endDate !== '' ? ' · ' . e($endDate) : '' ?></time>
          </p>
        <?php else: ?>
          <p class="active-parking__label"><?= te('End time unavailable') ?></p>
        <?php endif; ?>
        <p id="<?= e($cancelHintId) ?>" class="active-parking__deadline" data-cancellation-policy aria-live="polite">
          <?php if ($canCancel): ?>
            <?= te('You can cancel until {time}.', ['time' => $deadlineLabel]) ?>
          <?php else: ?>
            <?= te($deadline === null ? 'Cancellation deadline unavailable.' : PARKING_CANCELLATION_CLOSED) ?>
          <?php endif; ?>
        </p>
      </div>
      <div class="active-parking__details">
        <h3><?= e($session['lot']) ?></h3>
        <p>
          <span class="active-parking__plate"><span class="validation-sr-only"><?= te('Vehicle plate') ?> </span><?= e($session['plate']) ?></span>
          <span class="muted"><?= te(PARKING_BAY_TYPES[$bayType]) ?></span>
          <?php if (isset($session['space_id'])): ?>
            <span class="muted">· <?= te('Bay {bay}', ['bay' => $session['space_id']]) ?></span>
          <?php endif; ?>
        </p>
        <p class="muted"><?= te('Parking fee') ?> · RM <?= e(number_format((float)$session['fee'], 2)) ?></p>
      </div>
      <div class="active-parking__actions">
        <a class="btn" href="pages/support/ticket.php?id=<?= e($session['id']) ?>"><?= te('View ticket') ?> <span aria-hidden="true">→</span></a>
        <details class="active-parking__manage" <?= $showActionError ? 'open' : '' ?>>
          <summary class="btn btn-secondary"><?= te('Manage session') ?><span class="active-parking__chevron" aria-hidden="true"></span></summary>
          <div class="active-parking__controls">
            <?php if ($showActionError): ?>
              <p class="active-parking__error" role="alert" tabindex="-1" data-parking-action-error><?= te($managementMessage) ?></p>
            <?php endif; ?>
            <div class="active-parking__control-row">
              <?php if ($canCancel): ?>
                <a class="btn btn-secondary active-parking__cancel" href="pages/parking/dashboard.php?cancel_session=<?= e($session['id']) ?>#cancel-parking"
                   data-cancel-deadline="<?= e($deadline) ?>" aria-describedby="<?= e($cancelHintId) ?>"><?= te('Cancel session') ?></a>
              <?php endif; ?>
              <?php if ($end !== null && !$needsApproval && !parking_requires_new_booking($session, $destination)): ?>
                <form method="post" action="pages/parking/dashboard.php#active-parking-title">
                  <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                  <input type="hidden" name="manage_session" value="1">
                  <input type="hidden" name="id" value="<?= e($session['id']) ?>">
                  <input type="hidden" name="bay_type" value="<?= e($destination) ?>">
                  <button type="submit" name="action" value="change_parking_bay" class="btn btn-secondary"><?= te('Switch to {bay}', ['bay' => t(PARKING_BAY_TYPES[$destination])]) ?></button>
                </form>
              <?php endif; ?>
            </div>
            <?php if ($end !== null && $needsApproval): ?>
              <p class="active-parking__deadline"><?= te('Approval is required to book OKU parking.') ?>
                <a href="pages/account/oku-verification.php"><?= te('OKU Parking Verification') ?></a>
              </p>
            <?php elseif ($end !== null && parking_requires_new_booking($session, $destination)): ?>
              <p class="active-parking__deadline"><?= te(PARKING_PAID_NEW_BOOKING) ?></p>
            <?php endif; ?>
          </div>
        </details>
      </div>
    </div>
  <?php endforeach; ?>
  <div class="active-parking__empty" data-parking-empty <?= $parkingCount ? 'hidden' : '' ?>>
    <p><?= te('No active parking') ?></p>
    <a class="btn" href="pages/parking/find_parking.php">
      <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <path d="M20 10c0 5-8 11-8 11s-8-6-8-11a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.4"/>
      </svg>
      <?= te('Find parking') ?>
    </a>
  </div>
  <div class="active-parking__more" data-parking-session-list <?= $parkingCount < 2 ? 'hidden' : '' ?>>
    <p class="muted" data-parking-session-count><?= te('{count} active sessions', ['count' => $parkingCount]) ?></p>
    <a class="btn btn-secondary" href="pages/payments/receipts.php?type=parking#parking-sessions"><?= te('View parking sessions') ?></a>
  </div>
  <p class="validation-sr-only" data-parking-announcement role="status"></p>
</section>

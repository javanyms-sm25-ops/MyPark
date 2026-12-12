<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_customer_wallet();

require_once dirname(__DIR__, 2) . '/includes/parking-booking.php';
require_once dirname(__DIR__, 2) . '/includes/parking-topup.php';
require_once dirname(__DIR__, 2) . '/includes/receipt-data.php';

$userId = me()['id'];
$customer = me()['role'] === 'driver';
$vehicleStorageError = '';
$vehicleState = ['vehicles' => [], 'default_id' => null, 'selected_id' => null];
if ($customer) {
    try {
        $vehicleState = saved_vehicle_state($userId);
    } catch (RuntimeException $error) {
        $vehicleStorageError = $error->getMessage();
        http_response_code(503);
    }
}
$vehicles = $vehicleState['vehicles'];
$defaultVehicle = $vehicleState['default_id'];
$selectedVehicle = $vehicleState['selected_id'];
$resume = parking_resume_fields($_GET);
$requestedVehicle = $_GET['vehicle_id'] ?? '';
$draft = [
    'lot_id' => (string)($resume['lot_id'] ?? ''),
    'bay_type' => $resume['bay_type'] ?? 'regular',
    'space_id' => $resume['space_id'] ?? '',
    'hours' => (string)($resume['hours'] ?? 1),
    'start_mode' => $resume['start_mode'] ?? 'now',
    'parking_date' => $resume['parking_date'] ?? '',
    'parking_time' => $resume['parking_time'] ?? '',
    'vehicle_id' => $customer ? ($selectedVehicle ?? '') : 'manual',
    'plate' => '',
    'save_vehicle' => false,
];
if (is_string($requestedVehicle) && isset($vehicles[$requestedVehicle])) {
    $draft['vehicle_id'] = $requestedVehicle;
}
header('Cache-Control: private, no-store');

$errors = [];
$bookingError = $vehicleStorageError;
$walletPinError = '';
$review = null;
$addVehicleError = '';
$pending = $_SESSION['parking_reviews'][$userId] ?? null;
$pendingReview = $pending['review'] ?? null;
// Old sessions stored the review metadata directly beside the draft.
$confirmation = $pendingReview ?? $pending;
$checkout = $_SESSION['paypal_checkout'] ?? null;
$step = $_GET['step'] ?? '';
$topupReference = $step === 'resume' ? ($_GET['parking'] ?? null) : ($pending['topup'] ?? null);
$topupCredited = is_string($topupReference) && ($checkout['user_id'] ?? null) === $userId
    && ($checkout['parking'] ?? null) === $topupReference && !empty($checkout['credited']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        if ($vehicleStorageError !== '') throw new RuntimeException($vehicleStorageError, 503);
        $action = $_POST['action'] ?? '';

        if ($action === 'add_booking_vehicle') {
            if (!$customer) {
                http_response_code(403);
                exit('Vehicle management is available to customers.');
            }
            $resume = parking_resume_fields($_POST);
            foreach ($resume as $key => $value) $draft[$key] = (string)$value;
            try {
                $added = change_saved_vehicle($userId, ['vehicle_action' => 'add'] + $_POST);
                change_saved_vehicle($userId, ['vehicle_action' => 'select', 'vehicle_id' => $added['id']]);
                flash($added['message']);
                header('Location: ' . mypark_page_url('pages/parking/parking-details.php?' . http_build_query($resume + ['vehicle_id' => $added['id']])), true, 303);
                exit;
            } catch (InvalidArgumentException | RuntimeException $error) {
                $addVehicleError = $error->getMessage();
                http_response_code($error->getCode() ?: 422);
            }
        } elseif ($action === 'review_parking') {
            parking_release_review($confirmation, $userId);
            unset($_SESSION['parking_reviews'][$userId]);
            $draft = parking_draft_from_post($_POST);
            $checked = validate_parking_draft(me(), $draft);
            $errors = $checked['errors'];
            if ($errors) {
                http_response_code(422);
            } else {
                if ($customer) change_saved_vehicle($userId, ['vehicle_action' => 'select', 'vehicle_id' => $draft['vehicle_id']]);
                $newReview = parking_create_review(me(), $draft, $checked['details']);
                $_SESSION['parking_reviews'][$userId] = ['draft' => $draft, 'review' => $newReview];
                header('Location: ' . mypark_page_url('pages/parking/parking-details.php?step=review#parkingReview'), true, 303);
                exit;
            }
        } elseif ($action === 'top_up_parking') {
            if (!isset($pendingReview['token']) || !is_string($_POST['review_token'] ?? null)
                || !hash_equals($pendingReview['token'], $_POST['review_token'])) {
                throw new RuntimeException('This review is no longer valid. Check your parking details again.', 409);
            }
            $draft = $pending['draft'];
            $checked = validate_parking_draft(me(), $draft);
            $errors = $checked['errors'];
            if ($errors) {
                http_response_code(409);
            } elseif (!parking_review_hold_valid($pendingReview, $userId, time())) {
                throw new RuntimeException(PARKING_HOLD_EXPIRED, 409);
            } elseif (!parking_review_matches($checked['details'], $pendingReview)) {
                throw new RuntimeException(PARKING_REVIEW_CHANGED, 409);
            } else {
                $pending['topup'] ??= bin2hex(random_bytes(16));
                $_SESSION['parking_reviews'][$userId] = $pending;
                $wallet = wallet();
                $returnTo = parking_wallet_shortfall($checked['details']['fee'], $wallet['balance']) > 0
                    ? parking_topup_wallet_url($pending['topup'])
                    : 'pages/parking/parking-details.php?step=review#parkingReview';
                header('Location: ' . mypark_page_url($returnTo), true, 303);
                exit;
            }
        } elseif ($action === 'start_parking' || $action === 'edit_parking') {
            if (!isset($confirmation['token']) || !is_string($_POST['review_token'] ?? null)
                || !hash_equals($confirmation['token'], $_POST['review_token'])) {
                http_response_code(409);
                $bookingError = 'This review is no longer valid. Check your parking details again.';
            } else {
                // PHP holds the session lock here, so a second submission cannot use the same review.
                unset($_SESSION['parking_reviews'][$userId]);
                $draft = $pending['draft'];
                if ((isset($_POST['bay_type']) && $_POST['bay_type'] !== ($draft['bay_type'] ?? 'regular'))
                    || (isset($_POST['vehicle_id']) && $_POST['vehicle_id'] !== $draft['vehicle_id'])) {
                    http_response_code(422);
                    $bookingError = 'Review your changes before starting parking.';
                } elseif ($action === 'edit_parking') {
                    parking_release_review($confirmation, $userId);
                    $_SESSION['parking_reviews'][$userId] = ['draft' => $draft];
                    header('Location: ' . mypark_page_url('pages/parking/parking-details.php?step=edit#bookingPanel'), true, 303);
                    exit;
                } elseif (($_POST['payment_method'] ?? '') !== 'wallet') {
                    http_response_code(409);
                    $bookingError = 'Review the parking fee before confirming payment.';
                } else {
                    if (!parking_review_hold_valid($confirmation, $userId, time())) {
                        $bookingError = PARKING_HOLD_EXPIRED;
                    } elseif (time() - $confirmation['reviewed_at'] >= 600) {
                        $bookingError = 'This review has expired. Review your parking details again.';
                    } else {
                        $checked = validate_parking_draft(me(), $draft);
                        $errors = $checked['errors'];
                        $details = $checked['details'];
                        if (!$errors) {
                            if (!parking_review_matches($details, $confirmation)) {
                                $bookingError = PARKING_REVIEW_CHANGED;
                            } else {
                                try {
                                    $pin = $_POST['wallet_pin'] ?? '';
                                    $bookingId = start_parking(me(), $details + $confirmation, is_string($pin) ? $pin : '');
                                    if ($details['scheduled']) flash('Parking reservation confirmed. Your e-ticket is ready.');
                                    elseif ($details['fee'] <= 0) flash('Parking session created. Your e-ticket is ready.');
                                    header('Location: ' . mypark_page_url('pages/support/ticket.php?id=' . $bookingId), true, 303);
                                    exit;
                                } catch (WalletPinException $error) {
                                    // Keep this review available for a PIN retry without starting a session.
                                    $review = $confirmation;
                                    $pending['review'] = $review;
                                    $_SESSION['parking_reviews'][$userId] = $pending;
                                    $walletPinError = $error->getMessage();
                                    http_response_code($error->getCode());
                                } catch (RuntimeException $error) {
                                    if ($error->getMessage() === PARKING_WALLET_INSUFFICIENT) {
                                        $_SESSION['parking_reviews'][$userId] = $pending;
                                        header('Location: ' . mypark_page_url('pages/parking/parking-details.php?step=review#parkingReview'), true, 303);
                                        exit;
                                    }
                                    $bookingError = $error->getMessage();
                                }
                            }
                        }
                    }
                    if ($walletPinError === '') http_response_code(409);
                }
                if ($review === null) parking_release_review($confirmation, $userId);
            }
        } else {
            http_response_code(400);
            $bookingError = 'Review your parking details before starting.';
        }
    } catch (InvalidArgumentException | RuntimeException $error) {
        $bookingError = $error->getMessage();
        http_response_code($error->getCode() ?: 503);
    }
} elseif ($step === 'resume' && $vehicleStorageError === '') {
    $saved = parking_topup_context($userId, $_GET['parking'] ?? null);
    if ($saved === null) {
        http_response_code(409);
        $bookingError = 'This booking is no longer saved. Choose your parking details again.';
    } else {
        $draft = $saved['draft'];
        $checked = validate_parking_draft(me(), $draft);
        $errors = $checked['errors'];
        if ($errors) {
            http_response_code(409);
            $bookingError = 'Your saved booking needs attention. Check the highlighted details.';
        } else {
            // A top-up can outlast the old quote. Use a fresh review and confirmation token.
            try {
                $saved['review'] = parking_create_review(me(), $draft, $checked['details']);
                $saved['draft'] = $draft;
                $_SESSION['parking_reviews'][$userId] = $saved;
                header('Location: ' . mypark_page_url('pages/parking/parking-details.php?step=review#parkingReview'), true, 303);
                exit;
            } catch (InvalidArgumentException | RuntimeException $error) {
                http_response_code(409);
                $errors['space'] = $error->getMessage();
            }
        }
    }
} elseif ($step === 'edit' && isset($pending['draft']) && !isset($confirmation['token'])) {
    $draft = $pending['draft'];
} elseif ($step === 'review' && $vehicleStorageError === '') {
    if ($pendingReview === null) {
        http_response_code(409);
        $bookingError = 'This review is no longer valid. Check your parking details again.';
    } elseif (time() - $pendingReview['reviewed_at'] >= 600 || !parking_review_hold_valid($pendingReview, $userId, time())) {
        parking_release_review($pendingReview, $userId);
        unset($_SESSION['parking_reviews'][$userId]);
        http_response_code(409);
        $draft = $pending['draft'];
        $bookingError = isset($pendingReview['space_id']) ? PARKING_HOLD_EXPIRED : 'This review has expired. Review your parking details again.';
    } else {
        $draft = $pending['draft'];
        $checked = validate_parking_draft(me(), $draft);
        $errors = $checked['errors'];
        if ($errors || !parking_review_matches($checked['details'], $pendingReview)) {
            parking_release_review($pendingReview, $userId);
            unset($_SESSION['parking_reviews'][$userId]);
            http_response_code(409);
            $bookingError = PARKING_REVIEW_CHANGED;
        } else {
            $review = $pendingReview;
        }
    }
}

$preferPassVehicle = $customer && $_SERVER['REQUEST_METHOD'] === 'GET' && $requestedVehicle === ''
    && in_array($step, ['', 'details'], true);
$topupReceiptUrl = $topupCredited ? receipt_checkout_url($userId, $checkout) : null;
$lots = bookable_parking_locations();
head('Parking details', 'parking-details-page');
?>

<?php require dirname(__DIR__, 2) . '/includes/booking-panel.php'; ?>
<?php require dirname(__DIR__, 2) . '/includes/date-range-dialog.php'; ?>

<?php foot(); ?>

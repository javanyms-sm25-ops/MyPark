<?php

require_once __DIR__ . '/support-feedback.php';

function parking_feedback_offer(array $actor, int $bookingId, int $paidCents): void {
    if ($actor['role'] !== 'driver' || $paidCents <= 0) return;
    foreach (MyParkData::$records['bookings'] as $booking) {
        if ($booking['user_id'] === $actor['id'] && $booking['id'] !== $bookingId
            && ($booking['paid_amount_cents'] ?? round((float)($booking['fee'] ?? 0) * 100)) > 0) return;
    }
    foreach (MyParkData::$records['users'] as &$account) {
        if ($account['id'] !== $actor['id']) continue;
        $account['parking_feedback'] ??= ['booking_id' => $bookingId];
        break;
    }
    unset($account);
}

function parking_feedback_show(array $actor, int $bookingId): bool {
    if ($actor['role'] !== 'driver' || !MyParkData::reviewsAvailable()) return false;
    foreach (MyParkData::$records['users'] as &$account) {
        if ($account['id'] !== $actor['id']) continue;
        $feedback = $account['parking_feedback'] ?? [];
        if (($feedback['booking_id'] ?? null) !== $bookingId || isset($feedback['shown_at'])) return false;
        $account['parking_feedback']['shown_at'] = time();
        return true;
    }
    return false;
}

function parking_feedback_submit(array $actor, int $bookingId, array $fields): void {
    if ($actor['role'] !== 'driver') throw new RuntimeException('Only drivers can submit this review.', 403);
    if (!MyParkData::reviewsAvailable()) throw new RuntimeException('Parking reviews are temporarily unavailable.', 503);
    $rating = support_rating($fields['rating'] ?? null);
    $review = support_input($fields['review'] ?? '', allowBlank: true);
    if ($rating === null || $review === null) {
        throw new RuntimeException('Choose a star rating and keep feedback to 2,000 characters or fewer.', 422);
    }
    foreach (MyParkData::$records['users'] as &$account) {
        if ($account['id'] !== $actor['id']) continue;
        $feedback = $account['parking_feedback'] ?? [];
        if (($feedback['booking_id'] ?? null) !== $bookingId || !isset($feedback['shown_at'])) {
            throw new RuntimeException('This feedback request is unavailable.', 409);
        }
        if (isset($feedback['submitted_at'])) return;
        $now = time();
        MyParkData::$records['reviews'][] = [
            'user_id' => $actor['id'], 'rating' => $rating, 'review' => $review,
            'at' => date('Y-m-d H:i', $now), 'submitted_at' => $now, 'from_customer' => true,
        ];
        $account['parking_feedback']['submitted_at'] = $now;
        unset($account);
        support_notify_managers('review');
        return;
    }
    throw new RuntimeException('This feedback request is unavailable.', 409);
}

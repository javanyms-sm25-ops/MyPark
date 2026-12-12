<?php

require_once __DIR__ . '/reward-credit.php';
require_once __DIR__ . '/registration-profile.php';

const BIRTHDAY_CREDIT_CENTS = 500;
const BIRTHDAY_REWARD_TERMS = 'Complete a paid parking session within the previous 90 days. Claim once per birthday year, from your birthday through the next six days (Malaysia time). A 29 February birthday is observed on 28 February in non-leap years.';
const BIRTHDAY_CREDIT_TERMS = 'RM5 is added to your parking credit and applied automatically at any MyPark location with paid parking. New birthday credit expires 30 days after claiming. The reward costs no points and cannot pay for passes or compounds.';

function member_identity_key(): string {
    $key = getenv('MYPARK_IDENTITY_KEY');
    if (is_string($key) && strlen($key) >= 32) return $key;
    $path = dirname(__DIR__) . '/config/identity.local.php';
    $key = is_file($path) ? require $path : '';
    return is_string($key) && strlen($key) >= 32 ? $key : '';
}

function save_member_reward_profile(array &$member, string $birthDate, string $mykad, string $password): void {
    if ($member['role'] !== 'driver' || !password_verify($password, $member['password'])) {
        throw new RuntimeException('Enter your current password to save these details.', 422);
    }
    $changes = [];
    if ($birthDate !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate, new DateTimeZone('Asia/Kuala_Lumpur'));
        if (!$date || $date->format('Y-m-d') !== $birthDate || $birthDate < '1900-01-01' || $date->getTimestamp() > time()) {
            throw new RuntimeException('Enter a valid date of birth.', 422);
        }
        if (!empty($member['birth_date']) && $member['birth_date'] !== $birthDate) {
            throw new RuntimeException('Contact support to correct your saved date of birth.', 422);
        }
        if ($birthDate > registration_birth_date_max()) {
            throw new RuntimeException('You must be at least 18 years old.', 422);
        }
        $changes['birth_date'] = $birthDate;
    }
    if ($mykad !== '') {
        if (!preg_match('/\A(?:[0-9]{12}|[0-9]{6}-[0-9]{2}-[0-9]{4})\z/', $mykad)) {
            throw new RuntimeException('Enter 12 digits, with or without the printed hyphens.', 422);
        }
        $key = member_identity_key();
        if ($key === '') throw new RuntimeException('MyKad storage is currently unavailable.', 422);
        $changes['mykad_digest'] = hash_hmac('sha256', "mypark-mykad:" . str_replace('-', '', $mykad), $key);
    }
    $member = array_replace($member, $changes);
}

function birthday_reward_status(array $member, array $wallet, array $bookings, int $now): array {
    if (empty($member['birth_date'])) return ['state' => 'profile'];
    $today = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))->setTime(0, 0);
    $year = (int)$today->format('Y');
    $month = (int)substr($member['birth_date'], 5, 2);
    $day = (int)substr($member['birth_date'], 8, 2);
    $anniversary = static fn(int $y): DateTimeImmutable => $today->setDate($y, $month,
        $month === 2 && $day === 29 && !checkdate(2, 29, $y) ? 28 : $day);
    $birthday = $anniversary($year);
    if ($birthday > $today) $birthday = $anniversary(--$year);
    $through = $birthday->modify('+6 days');
    if ($today > $through) return ['state' => 'outside', 'next' => $anniversary($year + 1)->format('j M Y')];
    if (isset($wallet['birthday_claims'][$year])) return ['state' => 'claimed'];
    foreach ($bookings as $booking) {
        if ($booking['user_id'] !== $member['id'] || $booking['status'] !== 'completed'
            || ($booking['paid_amount_cents'] ?? 0) <= ($booking['refunded_cents'] ?? 0) + ($booking['incentive']['legacy_credit'] ?? 0)) continue;
        $end = booking_expiry($booking);
        if ($end !== null && $end <= $now && $end >= $now - 90 * 86400) {
            return ['state' => 'ready', 'year' => $year, 'through' => $through->format('j M Y')];
        }
    }
    return ['state' => 'inactive', 'through' => $through->format('j M Y')];
}

function claim_birthday_reward(array &$wallet, array $member, array $bookings, int $now): void {
    require_new_parking_access($member['id']);
    $offer = birthday_reward_status($member, $wallet, $bookings, $now);
    if ($offer['state'] !== 'ready') throw new RuntimeException('This birthday reward is not available to claim.', 422);
    // Wallet and claim are saved together under the existing workspace transaction lock.
    $wallet['birthday_claims'][$offer['year']] = [
        'type' => 'birthday', 'created_at' => date('Y-m-d H:i', $now), 'amount_cents' => BIRTHDAY_CREDIT_CENTS,
        'reward_kind' => 'parking_credit', 'change' => 0,
    ] + reward_credit_issue($wallet, BIRTHDAY_CREDIT_CENTS, $now, BIRTHDAY_REWARD_USE_DAYS);
}

function reward_claim_label(array $claim): string {
    return match ($claim['reward_kind'] ?? '') {
        'wallet_credit' => t('Wallet credit'),
        'parking_credit' => t('Parking credit'),
        default => t('Reward details unavailable'),
    };
}

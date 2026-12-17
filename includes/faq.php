<?php

require_once __DIR__ . '/faq-management.php';

$questions = faq_catalog();
$faqCategoryFor = static function (string $key, string $question): string {
    $key = strtolower($key);
    $parkingKeys = ['parkingguide', 'rates', 'cancel', 'oku', 'availability', 'duration', 'reservation', 'pass', 'holiday', 'hours'];
    $paymentKeys = ['wallet', 'receipts', 'topup', 'payment', 'walletpin', 'compounds', 'refunds', 'rewards', 'rewardexpiry', 'birthdayrewards'];
    $accountKeys = ['vehicles', 'profile', 'emailverification', 'passwordreset'];
    if (in_array($key, $parkingKeys, true)) return 'parking';
    if (in_array($key, $paymentKeys, true)) return 'payment';
    if (in_array($key, $accountKeys, true)) return 'account';
    $text = strtolower($question . ' ' . $key);
    if (preg_match('/parking|park|bay|vehicle|location|cancel|duration|availability|reserve|pass|hour|oku/', $text)) return 'parking';
    if (preg_match('/pay|payment|wallet|receipt|top.?up|fee|price|refund|reward|compound|pin/', $text)) return 'payment';
    if (preg_match('/account|profile|email|password|sign.?in|login|register|vehicle/', $text)) return 'account';
    return 'other';
};
$commonSearches = [
    'rates' => 'Parking rates',
    'cancel' => 'Cancel parking',
    'wallet' => 'Wallet',
    'receipts' => 'Receipts',
    'oku' => 'OKU parking',
];

head('FAQ', !me() || me()['role'] === 'driver' ? 'faq-motion' : '');
?>
<section class="faq-page" aria-labelledby="faq-title">
  <div class="faq-hero">
    <img class="faq-banner" src="assets/images/help/faq-parking.webp" alt="" width="1400" height="788" decoding="async">
    <div class="faq-hero__content">
      <h1 id="faq-title"><?= te('Frequently asked questions') ?></h1>
      <h2 class="faq-help-title"><?= te('How can we help?') ?></h2>
      <form class="faq-search" role="search" aria-label="<?= te('Search FAQs') ?>" hidden
        data-no-results="<?= te('No matching questions. Try another keyword.') ?>"
        data-result-count="<?= te('Matching questions: {count}') ?>">
        <div class="faq-search__field">
          <svg class="faq-search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4 4" stroke-linecap="round"/>
          </svg>
          <label class="validation-sr-only" for="faq-query"><?= te('Search questions and answers') ?></label>
          <input type="search" id="faq-query" autocomplete="off" aria-controls="faq-questions"
            placeholder="<?= te('Search questions and answers') ?>">
          <button class="faq-search__clear" type="button" aria-label="<?= te('Clear search') ?>" hidden>&times;</button>
        </div>
        <div class="faq-search__suggestions" role="group" aria-labelledby="faq-common-searches">
          <span id="faq-common-searches"><?= te('Common searches') ?></span>
          <?php foreach (array_intersect_key($commonSearches, $questions) as $term): ?>
            <button type="button" class="faq-search__suggestion" data-faq-search aria-pressed="false"><?= te($term) ?></button>
          <?php endforeach; ?>
        </div>
      </form>
    </div>
  </div>
  <div class="faq-content">
    <div class="faq-categories" role="group" aria-label="<?= te('Filter questions by category') ?>">
      <?php foreach (['all' => 'All Questions', 'parking' => 'Parking', 'payment' => 'Payment', 'account' => 'Account', 'other' => 'Other'] as $category => $label): ?>
        <button type="button" class="faq-category" data-faq-category="<?= e($category) ?>" aria-pressed="<?= $category === 'all' ? 'true' : 'false' ?>"><?= te($label) ?></button>
      <?php endforeach; ?>
    </div>
    <p class="faq-status" role="status"></p>
    <div class="faq-list" id="faq-questions">
      <?php if (!$questions): ?><p class="muted"><?= te('No FAQs have been published yet.') ?></p><?php endif; ?>
      <?php foreach ($questions as $key => [$question, $answers]):
          $searchLabel = $commonSearches[$key] ?? null;
          $category = $faqCategoryFor((string)$key, $question);
      ?>
        <details class="faq-item" data-faq-category="<?= e($category) ?>"<?= $searchLabel ? ' data-search-term="' . te($searchLabel) . '"' : '' ?>>
          <summary>
            <span><?= e($question) ?></span>
            <span class="faq-item__chevron" aria-hidden="true"></span>
          </summary>
          <div class="faq-answer">
            <?php foreach ($answers as $answer): ?><p><?= e($answer) ?></p><?php endforeach; ?>
          </div>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<script src="assets/js/faq.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/faq.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>

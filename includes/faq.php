<?php

$questions = [
    'How do I start a parking session?' => [
        t('Open Find parking, select a location, then choose your vehicle and parking duration. Review the fee before confirming.'),
    ],
    'How much does parking cost?' => [
        t(PARKING_BAY_TYPES['regular']) . ' — ' . parking_rate_label('regular'),
        t(PARKING_BAY_TYPES['zone_b']) . ' — ' . parking_rate_label('zone_b'),
        t(PARKING_BAY_TYPES['oku']) . ' — ' . parking_rate_label('oku'),
    ],
    'Can I cancel my parking session?' => [
        t(PARKING_CANCELLATION_POLICY),
    ],
    'How do I use my wallet?' => [
        t('Open Wallet to top up and set a 6-digit PIN. You will use the PIN to confirm parking and compound payments from your wallet.'),
    ],
    'Where can I find my receipts?' => [
        t('Open Receipts and choose Parking, Compounds or Wallet top-ups.'),
        t('Only receipts from your account and from the past 30 days are available.'),
    ],
    'How do I use OKU parking?' => [
        t('Open OKU Parking Verification from your profile menu and submit your parking proof for review. Once approved, you can choose an available OKU bay.'),
    ],
];

$commonSearches = [
    'How much does parking cost?' => 'Parking rates',
    'Can I cancel my parking session?' => 'Cancel parking',
    'How do I use my wallet?' => 'Wallet',
    'Where can I find my receipts?' => 'Receipts',
    'How do I use OKU parking?' => 'OKU parking',
];

head('FAQ');
?>
<section class="faq-page" aria-labelledby="faq-title">
  <div class="faq-hero">
    <img class="faq-banner" src="assets/images/faq-parking.webp" alt="" width="1400" height="788" decoding="async">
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
          <?php foreach ($commonSearches as $term): ?>
            <button type="button" class="faq-search__suggestion" data-faq-search aria-pressed="false"><?= te($term) ?></button>
          <?php endforeach; ?>
        </div>
      </form>
    </div>
  </div>
  <div class="faq-content">
    <p class="faq-status" role="status"></p>
    <div class="faq-list" id="faq-questions">
      <?php foreach ($questions as $question => $answers): ?>
        <details class="faq-item"<?= isset($commonSearches[$question]) ? ' data-search-term="' . te($commonSearches[$question]) . '"' : '' ?>>
          <summary>
            <span><?= te($question) ?></span>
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

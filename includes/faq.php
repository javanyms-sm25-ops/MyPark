<?php

require_once __DIR__ . '/faq-management.php';

$portal = match (me()['role'] ?? '') { 'admin' => 'admin', 'superadmin' => 'superadmin', default => null };
$questions = faq_catalog();
$commonSearches = [
    'rates' => 'Parking rates',
    'cancel' => 'Cancel parking',
    'wallet' => 'Wallet',
    'receipts' => 'Receipts',
    'oku' => 'OKU parking',
];

head('FAQ');
?>
<section class="faq-page" aria-labelledby="faq-title">
  <div class="faq-hero">
    <img class="faq-banner" src="assets/images/faq-parking.webp" alt="" width="1400" height="788" decoding="async">
    <div class="faq-hero__content">
      <h1 id="faq-title"><?= te('Frequently asked questions') ?></h1>
      <h2 class="faq-help-title"><?= te('How can we help?') ?></h2>
      <?php if ($portal): ?><a class="btn btn-secondary" href="<?= e($portal . '/faq-management.php') ?>"><?= te('Manage FAQs') ?></a><?php endif; ?>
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
    <p class="faq-status" role="status"></p>
    <div class="faq-list" id="faq-questions">
      <?php if (!$questions): ?><p class="muted"><?= te('No FAQs have been published yet.') ?></p><?php endif; ?>
      <?php foreach ($questions as $key => [$question, $answers]):
          $searchLabel = $commonSearches[$key] ?? null;
      ?>
        <details class="faq-item"<?= $searchLabel ? ' data-search-term="' . te($searchLabel) . '"' : '' ?>>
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

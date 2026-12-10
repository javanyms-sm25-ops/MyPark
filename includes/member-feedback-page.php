<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/support-feedback.php';

header('Cache-Control: private, no-store');
require_login();
require_admin();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$portal = me()['role'] === 'superadmin' ? 'superadmin' : 'admin';
$reviewUrl = mypark_page_url($portal . '/review.php');
if ($feedbackKind === 'message') {
    $legacyReviews = ($_GET['support-inbox_filter'] ?? '') === 'review';
    $query = ajax_table_query();
    unset($query['support-inbox_filter']);
    foreach (['q', 'order', 'sort', 'page', 'size'] as $option) {
        $previous = 'support-inbox_' . $option;
        if (!isset($query[$previous])) continue;
        if ($legacyReviews) {
            $query['review_' . $option] = $query[$previous];
            unset($query[$previous]);
        }
    }
    unset($query['view']);
    if (!$legacyReviews) $query['view'] = 'messages';
    header('Location: ' . $reviewUrl . ($query ? '?' . http_build_query($query) : ''), true, 302);
    exit;
}

$reviewPage = ($_GET['view'] ?? '') !== 'messages';
$feedbackKind = $reviewPage ? 'review' : 'message';
$title = 'Reviews & support';
$columns = [
    'submitted_at' => 'Date',
    'member' => 'Member name',
    'email' => 'Email address',
] + ($reviewPage ? ['rating' => 'Rating'] : []) + [
    'text' => 'Character count',
];
$defaultOrder = 'submitted_at:desc';
$characterCount = static fn(array $row): int => mb_strlen((string)$row['text'], 'UTF-8');
$feedback = support_inbox_rows($feedbackKind);
$showReviewSummary = $reviewPage && MyParkData::reviewsAvailable();
$ratingTotal = 0;
$ratingCount = 0;
if ($showReviewSummary) {
    foreach ($feedback as $row) {
        $rating = support_rating($row['rating']);
        if ($rating === null) continue;
        $ratingTotal += $rating;
        $ratingCount++;
    }
}
$averageTenths = $ratingCount > 0 ? (int)round(10 * $ratingTotal / $ratingCount) : 0;
$view = ajax_table_view($reviewPage ? 'review' : 'support-inbox', $feedback, $columns, [
    'order' => $defaultOrder,
    'unsortable' => ['email'],
    'sort_values' => ['text' => $characterCount],
    'search_label' => 'Search member name, email or feedback',
    'empty' => $reviewPage ? 'No customer reviews yet.' : 'No support messages yet.',
]);
$view['order'] = $view['order'] ?: $defaultOrder;
$view['order_picker_below'] = true;
$view['order_search_inline'] = true;
$view['search_placeholder'] = 'Enter member name, email or feedback...';
$view['search_button_icon'] = true;
$view['order_options'] = [];
foreach (array_diff_key($columns, array_flip($view['unsortable'])) as $field => $label) {
    foreach (['desc' => 'descending', 'asc' => 'ascending'] as $direction => $directionLabel) {
        $view['order_options']["$field:$direction"] = t('Sort by {label}, {direction}', [
            'label' => t($label), 'direction' => t($directionLabel),
        ]);
    }
}

$now = new DateTimeImmutable();
$nowTimestamp = $now->getTimestamp();
$todayStart = $now->setTime(0, 0)->getTimestamp();
$newReviewSince = $now->modify('-1 week')->getTimestamp();
head($title);
?>
<section class="card support-inbox" aria-labelledby="support-inbox-title">
  <h1 id="support-inbox-title"><?= te($title) ?></h1>
  <nav class="support-inbox__views" aria-label="<?= te($title) ?>">
    <a class="btn btn-secondary" href="<?= e($reviewUrl) ?>"<?= $reviewPage ? ' aria-current="page"' : '' ?>><?= te('Reviews') ?></a>
    <a class="btn btn-secondary" href="<?= e($reviewUrl . '?view=messages') ?>"<?= !$reviewPage ? ' aria-current="page"' : '' ?>><?= te('Support messages') ?></a>
  </nav>
<?php if ($showReviewSummary): ?>
  <section class="support-inbox__overview" aria-labelledby="support-inbox-overview-title">
    <h2 id="support-inbox-overview-title"><?= te('Review summary') ?></h2>
    <dl class="support-inbox__summary">
      <div>
        <dt><?= te('Total reviews') ?></dt>
        <dd class="support-inbox__review-total"><?= e(number_format(count($feedback))) ?></dd>
      </div>
      <div>
        <dt><?= te('Average rating') ?></dt>
        <?php if ($ratingCount > 0): ?>
          <dd class="support-inbox__average">
            <span class="support-inbox__average-value">
              <strong><?= e(number_format($averageTenths / 10, 1)) ?></strong><span class="muted">/ 5</span>
            </span>
            <span class="support-inbox__average-stars" aria-hidden="true">
              <?php for ($star = 0; $star < 5; $star++): ?>
                <?php $fill = min(100, max(0, ($averageTenths - 10 * $star) * 10)); ?>
                <span class="support-inbox__average-star" style="--star-fill: <?= $fill ?>%">★</span>
              <?php endfor; ?>
            </span>
          </dd>
          <dd class="muted"><?= te($ratingCount === 1 ? '1 rating' : '{count} ratings', ['count' => $ratingCount]) ?></dd>
        <?php else: ?>
          <dd class="muted"><?= te('No ratings yet') ?></dd>
        <?php endif; ?>
      </div>
    </dl>
  </section>
<?php endif; ?>
  <?php if ($reviewPage && !$showReviewSummary): ?>
    <p class="muted" role="status"><?= te('Parking reviews are temporarily unavailable.') ?></p>
  <?php endif; ?>
  <?php ajax_table_begin($view); ?>
  <?php if (!$view['rows']): ?>
    <p class="support-inbox__empty muted"><?= te($view['empty']) ?></p>
  <?php else: ?>
    <ul class="support-inbox__cards" role="list" data-table-card-list>
      <?php foreach ($view['rows'] as $row):
          preg_match('/[\p{L}\p{N}]/u', $row['member'], $initial);
          $rating = support_rating($row['rating']);
          $count = $characterCount($row);
          $submittedAt = $row['submitted_at'];
          $isNewReview = $reviewPage && $submittedAt !== null
              && $submittedAt >= $newReviewSince && $submittedAt <= $nowTimestamp;
      ?>
        <li class="support-inbox__entry">
          <header class="support-inbox__entry-header">
            <span class="support-inbox__avatar" aria-hidden="true">
              <?= e(mb_strtoupper($initial[0] ?? 'P', 'UTF-8')) ?>
              <?php if ($row['avatar_url'] !== null): ?>
                <img src="<?= e($row['avatar_url']) ?>" width="48" height="48" alt="" loading="lazy" decoding="async">
              <?php endif; ?>
            </span>
            <div>
              <h2><?= e($row['member']) ?></h2>
              <p class="support-inbox__meta muted">
                <?php if ($row['email'] !== ''): ?>
                  <span><?= e($row['email']) ?></span>
                <?php endif; ?>
                <span><?= te($reviewPage ? 'Review' : 'Message') ?><?php if ($isNewReview): ?> <span class="support-inbox__new"><?= te('New') ?></span><?php endif; ?></span>
                <?php if ($submittedAt !== null): ?>
                  <?php $timeLabel = $isNewReview && $submittedAt >= $todayStart
                      ? t('Today, {time}', ['time' => date('H:i', $submittedAt)]) : date('j M Y, H:i', $submittedAt); ?>
                  <time datetime="<?= e(date(DATE_ATOM, $submittedAt)) ?>"><?= e($timeLabel) ?></time>
                <?php endif; ?>
              </p>
            </div>
          </header>
          <div class="support-inbox__feedback">
            <?php if ($count > 0): ?>
              <p class="parking-support__entry-text"><?= e($row['text']) ?></p>
            <?php endif; ?>
            <p class="support-inbox__character-count muted"><?= te('Character count') ?> <span><?= e($count) ?></span></p>
          </div>
          <?php if ($rating !== null): ?>
            <div class="support-inbox__rating">
              <span class="support-inbox__stars" aria-hidden="true"><?= str_repeat('★', $rating) ?><span><?= str_repeat('☆', 5 - $rating) ?></span></span>
              <span><?= e($rating) ?>/5</span>
            </div>
          <?php endif; ?>
          <?php
          $displayQuestionRatings = $row['question_ratings'] ?? [];
          require __DIR__ . '/support-question-ratings.php';
          ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php ajax_table_end($view); ?>
</section>
<?php foot(); ?>

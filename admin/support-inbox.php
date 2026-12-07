<?php
const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/support-feedback.php';

header('Cache-Control: private, no-store');
require_login();
require_admin();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$columns = [
    'submitted_at' => 'Date (MYT)',
    'member' => 'Member',
    'kind' => 'Feedback type',
    'rating' => 'Rating',
    'text' => 'Feedback',
];
$defaultOrder = 'submitted_at:desc';
$view = ajax_table_view('support-inbox', support_inbox_rows(), $columns, [
    'order' => $defaultOrder,
    'filter' => ['label' => 'Feedback type', 'field' => 'kind',
        'choices' => ['' => 'All feedback', 'message' => 'Message', 'review' => 'Review']],
    'search_label' => 'Search member or feedback',
    'empty' => 'No customer feedback yet.',
]);
$view['order'] = $view['order'] ?: $defaultOrder;
$view['order_options'] = [];
foreach ($columns as $field => $label) {
    foreach (['desc' => 'descending', 'asc' => 'ascending'] as $direction => $directionLabel) {
        $view['order_options']["$field:$direction"] = t('Sort by {label}, {direction}', [
            'label' => t($label), 'direction' => t($directionLabel),
        ]);
    }
}

head('Support inbox');
?>
<section class="card support-inbox" aria-labelledby="support-inbox-title">
  <h1 id="support-inbox-title"><?= te('Support inbox') ?></h1>
  <p class="muted"><?= te('Read messages and parking reviews submitted by members.') ?></p>
  <p><a class="btn btn-secondary" href="<?= me()['role'] === 'superadmin' ? 'superadmin' : 'admin' ?>/faq-management.php#faq-insights-title"><?= te('Manage FAQs') ?></a></p>
  <?php if (!MyParkData::reviewsAvailable()): ?>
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
                <span><?= te($view['filter']['choices'][$row['kind']]) ?></span>
                <?php if ($row['submitted_at'] !== null): ?>
                  <time datetime="<?= e(date(DATE_ATOM, $row['submitted_at'])) ?>"><?= e(date('j M Y, H:i', $row['submitted_at'])) ?> MYT</time>
                <?php endif; ?>
              </p>
            </div>
          </header>
          <?php if ($row['text'] !== ''): ?>
            <p class="parking-support__entry-text"><?= e($row['text']) ?></p>
          <?php endif; ?>
          <?php if ($rating !== null): ?>
            <div class="support-inbox__rating">
              <span class="support-inbox__stars" aria-hidden="true"><?= str_repeat('★', $rating) ?><span><?= str_repeat('☆', 5 - $rating) ?></span></span>
              <span><?= e($rating) ?>/5</span>
            </div>
          <?php endif; ?>
          <?php
          $displayQuestionRatings = $row['question_ratings'] ?? [];
          require dirname(__DIR__) . '/includes/support-question-ratings.php';
          ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php ajax_table_end($view); ?>
</section>
<?php foot(); ?>

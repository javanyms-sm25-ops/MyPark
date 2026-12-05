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

$view = ajax_table_view('support-inbox', support_inbox_rows(), [
    'submitted_at' => 'Date (MYT)',
    'member' => 'Member',
    'kind' => 'Feedback type',
    'rating' => 'Rating',
    'text' => 'Feedback',
], [
    'order' => 'submitted_at:desc',
    'filter' => ['label' => 'Feedback type', 'field' => 'kind',
        'choices' => ['' => 'All feedback', 'message' => 'Message', 'review' => 'Review']],
    'search_label' => 'Search member or feedback',
    'empty' => 'No customer feedback yet.',
]);

head('Support inbox');
?>
<section class="card support-inbox" aria-labelledby="support-inbox-title">
  <h1 id="support-inbox-title"><?= te('Support inbox') ?></h1>
  <p class="muted"><?= te('Read messages and parking reviews submitted by members.') ?></p>
  <?php if (!MyParkData::reviewsAvailable()): ?>
    <p class="muted" role="status"><?= te('Parking reviews are temporarily unavailable.') ?></p>
  <?php endif; ?>
  <?php ajax_table_begin($view); ?>
  <div class="table-wrap" role="region" aria-labelledby="support-inbox-title" tabindex="0">
    <table class="support-inbox__table">
      <?php ajax_table_head($view); ?>
      <tbody>
        <?php ajax_table_empty($view); ?>
        <?php foreach ($view['rows'] as $row): ?>
          <tr>
            <td><?php if ($row['submitted_at'] !== null): ?>
              <time datetime="<?= e(date(DATE_ATOM, $row['submitted_at'])) ?>"><?= e(date('j M Y, H:i', $row['submitted_at'])) ?></time>
            <?php else: ?>—<?php endif; ?></td>
            <td class="support-inbox__member"><?= e($row['member']) ?></td>
            <td><?= te($view['filter']['choices'][$row['kind']]) ?></td>
            <td class="support-inbox__rating"><?= $row['rating'] === null ? '—' : (int)$row['rating'] . '/5' ?></td>
            <td class="parking-support__entry-text"><?= e($row['text']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php ajax_table_end($view); ?>
</section>
<?php foot(); ?>

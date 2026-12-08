<?php

const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
if (!me()) require_login();
require_admin();
require_once dirname(__DIR__) . '/includes/wallet-rewards.php';
require_once dirname(__DIR__) . '/includes/receipt-data.php';

header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
$fragment = ajax_table_fragment();
if ($fragment !== null && $fragment !== 'member-rewards') {
    http_response_code(404);
    exit;
}

$rows = [];
$wallets = MyParkData::$records['wallets'] ?? [];
$now = time();
foreach (MyParkData::$records['users'] as $account) {
    if ($account['role'] !== 'user') continue;
    $wallet = $wallets[$account['id']] ?? [];
    $points = wallet_reward_status($wallet);
    $nextExpiry = reward_credit_next_expiry($wallet, $now);
    $rows[] = ['id' => $account['id'], 'name' => $account['name'], 'email' => $account['email'],
        'next_expiry' => $nextExpiry, 'eligible' => $points['needed'] === 0 ? 'ready' : 'below'] + $points;
}
usort($rows, static fn(array $a, array $b): int => ($b['available'] <=> $a['available'])
    ?: ajax_table_compare($a['name'], $b['name'], 'asc') ?: ($a['id'] <=> $b['id']));

$previous = null;
$rank = 0;
$leaders = [];
foreach ($rows as $index => &$row) {
    if ($row['available'] !== $previous) $rank = $index + 1;
    $previous = $row['available'];
    $row['rank'] = $row['available'] > 0 ? $rank : null;
    if ($row['rank'] !== null && count($leaders) < 5) $leaders[] = $row;
}
unset($row);

$memberId = filter_var($_GET['member'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$member = array_column($rows, null, 'id')[$memberId] ?? null;
$detail = array_key_exists('member', $_GET) && $fragment === null;
if ($detail && $member === null) http_response_code(404);

$rankParams = array_filter(ajax_table_query(), static fn(string $key): bool => str_starts_with($key, 'member-rewards_'), ARRAY_FILTER_USE_KEY);
$rankingsUrl = 'admin/rewards.php' . ($rankParams ? '?' . http_build_query($rankParams) : '');
$memberUrl = static fn(int $id, array $params): string => 'admin/rewards.php?' . http_build_query(['member' => $id] + $params);

head('Member rewards');
if ($fragment === null): ?>
  <link rel="stylesheet" href="assets/css/member-rewards.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/member-rewards.css') ?>">
<?php endif; ?>
<div class="member-rewards-page">
<?php if ($detail): ?>
  <p class="rewards-back"><a class="btn btn-secondary" href="<?= e($rankingsUrl . '#reward-rankings') ?>"><?= te('Back to rankings') ?></a></p>
  <?php if ($member === null): ?>
    <section class="card rewards-panel"><h1><?= te('Member not found') ?></h1></section>
  <?php else:
      $points = wallet_reward_status($wallets[$member['id']] ?? [], withHistory: true);
      $historyPageRequest = filter_var($_GET['history_page'] ?? null, FILTER_VALIDATE_INT);
      $history = ajax_table_page($points['history'], $historyPageRequest, 10);
  ?>
    <header class="rewards-heading">
      <h1><?= e($member['name']) ?></h1>
      <p><?= e($member['email']) ?></p>
    </header>
    <dl class="rewards-metrics">
      <div class="card"><dt><?= te('Current rank') ?></dt><dd><?= $member['rank'] === null ? te('Unranked') : '#' . e($member['rank']) ?></dd></div>
      <div class="card"><dt><?= te('Available points') ?></dt><dd><?= e(number_format($points['available'])) ?></dd><small class="rewards-caption"><?= te('Points do not expire') ?></small></div>
      <div class="card"><dt><?= te('Points earned') ?></dt><dd><?= e(number_format($points['earned'])) ?></dd></div>
      <div class="card"><dt><?= te('Points redeemed') ?></dt><dd><?= e(number_format($points['redeemed'])) ?></dd></div>
    </dl>
    <section class="card rewards-panel rewards-expiry" aria-labelledby="reward-expiry-title">
      <div>
        <h2 id="reward-expiry-title"><?= te('Next reward expiry') ?></h2>
        <?php if ($member['next_expiry'] !== null): ?>
          <p><time datetime="<?= e(date(DATE_ATOM, $member['next_expiry'])) ?>"><?= e(reward_credit_deadline($member['next_expiry'])) ?></time></p>
        <?php else: ?>
          <p class="rewards-caption"><?= te('No active rewards with an expiry date') ?></p>
        <?php endif; ?>
      </div>
      <?php if ($points['claims']): ?>
        <a class="btn btn-secondary" href="#claimed-rewards"><?= te('View claimed rewards') ?></a>
      <?php endif; ?>
    </section>
    <link rel="stylesheet" href="assets/css/business.css">
    <?php $claims = $points['claims']; require dirname(__DIR__) . '/includes/reward-claims-view.php'; ?>
    <section class="card rewards-panel" id="reward-history" aria-labelledby="reward-history-title">
      <h2 id="reward-history-title"><?= te('Points history') ?></h2>
      <?php if (!$history['rows']): ?>
        <p class="rewards-empty"><?= te('This member has no rewards activity yet.') ?></p>
      <?php else: ?>
        <p class="rewards-caption"><?= te('All times are in Malaysia time (MYT).') ?></p>
        <div class="rewards-table-wrap" role="region" aria-labelledby="reward-history-title" tabindex="0">
          <table class="rewards-table rewards-table--history">
            <thead><tr>
              <th scope="col"><?= te('Date and time') ?></th>
              <th scope="col"><?= te('Activity') ?></th>
              <th scope="col" class="ajax-table-number"><?= te('Activity value') ?></th>
              <th scope="col" class="ajax-table-number"><?= te('Points change') ?></th>
              <th scope="col" class="ajax-table-number"><?= te('Points after activity') ?></th>
            </tr></thead>
            <tbody<?= $history['pages'] > 1 && $historyPageRequest === $history['page'] ? ' class="ajax-table-rows-slide-in"' : '' ?>>
              <?php foreach ($history['rows'] as $entry):
                  $date = receipt_date($entry['created_at'], 'Y-m-d H:i');
                  $change = $entry['change'];
              ?>
                <tr>
                  <td><?= $date === null ? '—' : e(receipt_time($date->getTimestamp())) ?></td>
                  <th scope="row"><?= te(business_event_label($entry['type'])) ?></th>
                  <td class="ajax-table-number"><?= e(receipt_money($entry['amount_cents'])) ?></td>
                  <td class="ajax-table-number rewards-change" data-change="<?= $change < 0 ? 'debit' : 'credit' ?>">
                    <?= $change > 0 ? '+' : '' ?><?= e(number_format($change)) ?>
                  </td>
                  <td class="ajax-table-number"><?= e(number_format($entry['balance'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($history['pages'] > 1) pagination_nav($history['page'], $history['pages'],
            static fn(int $page): string => $memberUrl($member['id'], ['history_page' => $page] + $rankParams) . '#reward-history'); ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php else:
    $view = ajax_table_view('member-rewards', $rows, [
        'rank' => 'Rank', 'name' => 'Member', 'available' => 'Available points',
        'earned' => 'Points earned', 'redeemed' => 'Points redeemed', 'next_expiry' => 'Next reward expiry', 'actions' => 'Actions',
    ], [
        'order' => 'rank:asc', 'numeric' => ['available', 'earned', 'redeemed'], 'unsortable' => ['next_expiry'],
        'search_label' => 'Search name or email', 'empty' => 'No member accounts yet.',
        'values' => static fn(array $row): array => array_replace($row, ['actions' => $row['email'], 'next_expiry' => null]),
        'filter' => ['label' => 'Reward eligibility', 'field' => 'eligible', 'choices' => [
            '' => 'All members', 'ready' => 'Ready to redeem', 'below' => 'Below reward threshold',
        ]],
    ]);
    $view['clear_url'] = 'admin/rewards.php#reward-rankings';
    $currentParams = ajax_table_search_params($view) + [$view['prefix'] . 'page' => $view['page']];
    $eligibleCount = count(array_filter($rows, static fn(array $row): bool => $row['eligible'] === 'ready'));
?>
  <header class="rewards-heading">
    <h1><?= te('Member rewards') ?></h1>
    <p><?= te('Compare available reward points and review each member’s earning and redemption history.') ?></p>
  </header>
  <dl class="rewards-metrics">
    <div class="card"><dt><?= te('Members') ?></dt><dd><?= e(number_format(count($rows))) ?></dd></div>
    <div class="card"><dt><?= te('Available points') ?></dt><dd><?= e(number_format(array_sum(array_column($rows, 'available')))) ?></dd></div>
    <div class="card"><dt><?= te('Points redeemed') ?></dt><dd><?= e(number_format(array_sum(array_column($rows, 'redeemed')))) ?></dd></div>
    <div class="card"><dt><?= te('Members ready to redeem') ?></dt><dd><?= e(number_format($eligibleCount)) ?></dd></div>
  </dl>

  <section class="card rewards-panel rewards-chart" aria-labelledby="reward-chart-title">
    <h2 id="reward-chart-title"><?= te('Top members by available points') ?></h2>
    <?php if (!$leaders): ?>
      <p class="rewards-empty"><?= te('Members appear here when they have points available.') ?></p>
    <?php else: ?>
      <?php $step = (int)ceil($leaders[0]['available'] / 4); $axisMax = $step * 4; ?>
      <ol class="rewards-bars" aria-labelledby="reward-chart-title">
        <?php foreach ($leaders as $leader): ?>
          <li>
            <a href="<?= e($memberUrl($leader['id'], $rankParams)) ?>"><?= e($leader['name']) ?></a>
            <div class="rewards-track" aria-hidden="true"><span style="width:<?= e(round(100 * $leader['available'] / $axisMax, 2)) ?>%"></span></div>
            <strong><?= te($leader['available'] === 1 ? '1 point' : '{count} points', ['count' => number_format($leader['available'])]) ?></strong>
          </li>
        <?php endforeach; ?>
      </ol>
      <div class="rewards-axis" aria-hidden="true">
        <div class="rewards-axis-scale">
          <?php for ($tick = 0; $tick <= 4; $tick++): ?>
            <span style="inset-inline-start:<?= $tick * 25 ?>%"><?= e(number_format($tick * $step)) ?></span>
          <?php endfor; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <section class="card rewards-panel" id="reward-rankings" aria-labelledby="reward-rankings-title">
    <h2 id="reward-rankings-title"><?= te('Member rankings') ?></h2>
    <p class="rewards-caption"><?= te('Points do not expire. Expiry dates apply to newly claimed birthday and parking reward credits.') ?></p>
    <?php ajax_table_begin($view); ?>
      <div class="rewards-table-wrap" role="region" aria-labelledby="reward-rankings-title" tabindex="0">
        <table class="rewards-table">
          <?php ajax_table_head($view); ?>
          <tbody>
            <?php foreach ($view['rows'] as $row): ?>
              <tr data-reward-member="<?= e($row['id']) ?>">
                <td>
                  <?php if ($row['rank'] === null): ?><span aria-label="<?= te('Unranked') ?>">—</span>
                  <?php else: ?><span class="rewards-rank">#<?= e($row['rank']) ?></span><?php endif; ?>
                </td>
                <th scope="row"><?= e($row['name']) ?><small><?= e($row['email']) ?></small></th>
                <td class="ajax-table-number"><strong><?= e(number_format($row['available'])) ?></strong></td>
                <td class="ajax-table-number"><?= e(number_format($row['earned'])) ?></td>
                <td class="ajax-table-number"><?= e(number_format($row['redeemed'])) ?></td>
                <td class="rewards-deadline">
                  <?php if ($row['next_expiry'] !== null): ?>
                    <a href="<?= e($memberUrl($row['id'], $currentParams)) ?>#claimed-rewards"><time datetime="<?= e(date(DATE_ATOM, $row['next_expiry'])) ?>"><?= e(reward_credit_deadline($row['next_expiry'])) ?></time></a>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td><a class="btn btn-secondary rewards-view" href="<?= e($memberUrl($row['id'], $currentParams)) ?>"
                       aria-label="<?= te('View points history for {member}', ['member' => $row['name']]) ?>"><?= te('View history') ?></a></td>
              </tr>
            <?php endforeach; ?>
            <?php ajax_table_empty($view); ?>
          </tbody>
        </table>
      </div>
    <?php ajax_table_end($view); ?>
  </section>
<?php endif; ?>
</div>
<?php foot(); ?>

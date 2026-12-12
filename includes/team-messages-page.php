<?php
$messageFragment = ($_SERVER['HTTP_X_MYPARK_PAGE'] ?? '') === 'team-messages';
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once __DIR__ . '/team-messages.php';

require_login();
$actor = MyParkData::$records['users'][$_SESSION['mypark_account_key']];
if (!in_array($actor['role'], ['staff', 'admin', 'superadmin'], true)) {
    http_response_code(403);
    exit(te('Forbidden'));
}

header('Cache-Control: private, no-store');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$path = $actor['role'] . '/messages.php';
$url = static fn(array $params = []): string => mypark_page_url($path . ($params ? '?' . http_build_query($params) : ''));
$tab = ($_GET['tab'] ?? '') === 'resolved' ? 'resolved' : 'inbox';
$search = team_message_filter_text($_GET['q'] ?? null);
$city = team_message_filter_text($_GET['city'] ?? null);
$location = team_message_filter_text($_GET['location'] ?? null);
$page = team_message_id($_GET['page'] ?? null) ?? 1;
$selectedId = team_message_id($_GET['thread'] ?? null);
$compose = ($_GET['compose'] ?? '') === '1';
$filters = ['tab' => $tab, 'q' => $search, 'city' => $city, 'location' => $location];
$draft = [];
$errorMessage = '';
$unavailable = false;
$lots = array_column(array_filter(MyParkData::$records['lots'], static fn(array $lot): bool => !isset($lot['deleted_at'])), null, 'id');
uasort($lots, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
$parkingCities = [];
$cityLocations = [];
$cityKey = mb_strtolower($city, 'UTF-8');
foreach ($lots as $lot) {
    $lotCity = team_message_location_city($lot);
    if ($lotCity === null) continue;
    $lotCityKey = mb_strtolower($lotCity, 'UTF-8');
    $parkingCities[$lotCityKey] = $lotCity;
    if ($lotCityKey === $cityKey) $cityLocations[] = $lot['name'];
}
$db = mypark_database();
$workspace = MyParkData::workspace();
$actions = ['escalate' => 'Escalate', 'resolve' => 'Mark as resolved', 'reopen' => 'Reopen'];
$recipientChoices = team_message_recipient_choices($actor);

try {
    if ($method === 'POST') {
        check_csrf();
        $draft = $_POST;
        $action = $draft['action'] ?? '';
        $compose = $action === 'create';
        $selectedId = team_message_id($draft['thread_id'] ?? null);
        try {
            [$id, $notice] = mypark_database_action($db, static function () use ($db, $workspace, $actor, $draft, $action, $lots, $actions): array {
                if (in_array($action, ['create', 'reply'], true)) {
                    return [team_message_send($db, $workspace, $actor, $draft, $lots),
                        $action === 'create' ? 'Message sent.' : 'Reply sent.'];
                }
                if (!isset($actions[$action])) throw new RuntimeException('Invalid request fields.', 400);
                return [team_message_update_status($db, $workspace, $actor, $draft), match ($action) {
                    'escalate' => 'Conversation escalated to Management.',
                    'resolve' => 'Conversation resolved.',
                    'reopen' => 'Conversation reopened.',
                }];
            });
            $destination = $action === 'reply' ? $filters + ['page' => $page] : ['tab' => $action === 'resolve' ? 'resolved' : 'inbox'];
            flash($notice);
            header('Location: ' . $url($destination + ['thread' => $id]) . '#team-message-detail', true, 303);
            exit;
        } catch (PDOException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            http_response_code($error->getCode());
            $errorMessage = $error->getMessage();
        }
    }

    $list = team_message_list($db, $workspace, $tab, $city, $search, $page, $actor, $location, $cityLocations);
    $inboxCount = $tab === 'inbox' ? $list['total']
        : team_message_list($db, $workspace, 'inbox', $city, $search, 1, $actor, $location, $cityLocations)['total'];
    $listContext = $filters + ['page' => $list['page']];
    $thread = $compose ? null : ($selectedId === null ? ($list['rows'][0] ?? null) : team_message_thread($db, $workspace, $selectedId, $actor));
    if ($selectedId !== null && !$compose && $thread === null && $errorMessage === '') {
        http_response_code(404);
        $errorMessage = 'Conversation not found.';
    }
    $posts = $thread ? team_message_posts($db, $workspace, (int)$thread['id'], $actor) : [];
    $recipients = $thread ? team_message_targets($db, $workspace, (int)$thread['id'], $actor) : [];
    [$visible, $audience] = team_message_visibility($actor);
    $cityList = $db->prepare("SELECT DISTINCT t.city FROM team_message_threads t
        WHERE t.workspace_id = ? AND t.city IS NOT NULL AND t.city <> '' AND $visible");
    $cityList->execute([$workspace, ...$audience]);
    $cities = $parkingCities;
    foreach ([...$cityList->fetchAll(PDO::FETCH_COLUMN), $city] as $name) {
        $name = team_message_filter_text($name);
        if ($name !== '') $cities[mb_strtolower($name, 'UTF-8')] ??= $name;
    }
    sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
} catch (PDOException $error) {
    http_response_code(503);
    error_log('MyPark team messages unavailable: ' . $error->getCode());
    $unavailable = true;
    $errorMessage = 'Team messages are temporarily unavailable.';
}

$sampleMessageText = ["Campus patrol handover","Entrance lighting follow-up","Completed bay marking inspection","Please check the campus entrance and report any blocked bays.","The entrance lighting issue has been sent to Super Admin for follow-up.","The bay marking inspection is complete. Thank you for the update.","Received. I have added this to the campus handover."];
$messageText = static fn(string $text): string => in_array($text, $sampleMessageText, true) ? t($text) : $text;
$authorInitials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) return '?';
    return mb_strtoupper(mb_substr($parts[0], 0, 1, 'UTF-8')
        . (count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : ''), 'UTF-8');
};
if ($messageFragment) {
    header('X-MyPark-Page: team-messages');
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . current_language());
} else {
    head('Messages');
}
?>
<?php if (!$messageFragment): ?>
<link rel="stylesheet" href="assets/css/team-messages.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/team-messages.css') ?>">
<?php endif; ?>
<section class="card team-messages" aria-labelledby="team-messages-title" data-team-messages-page
    data-messages-url="<?= e($url()) ?>" data-thread-id="<?= e($thread['id'] ?? '') ?>">
  <?php if ($messageFragment) localized_flash(flash() ?? ''); ?>
  <div class="team-messages__heading">
    <h1 id="team-messages-title"><?= te('Messages') ?></h1>
    <?php if (!$unavailable): ?>
      <a class="btn" data-open-team-compose aria-haspopup="dialog" aria-controls="team-message-compose-dialog" href="<?= e($url($listContext + ['compose' => 1])) ?>#team-message-compose"><span aria-hidden="true">＋</span><?= te('New message') ?></a>
    <?php endif; ?>
  </div>

  <p class="team-messages__ajax-status muted" data-team-messages-loading role="status" hidden><?= te('Refreshing records…') ?></p>
  <p class="team-messages__notice" data-team-messages-error role="alert" hidden><?= te('Could not load this page. Please try again.') ?></p>

  <?php if ($errorMessage !== '' && (!$compose || $unavailable)): ?>
    <p class="team-messages__notice" role="alert"><?= te($errorMessage) ?></p>
  <?php endif; ?>

  <?php if (!$unavailable): ?>
    <div class="team-messages__toolbar">
      <nav class="team-messages__tabs" aria-label="<?= te('Message status') ?>">
        <?php foreach (['inbox' => 'Inbox', 'resolved' => 'Resolved'] as $key => $label): ?>
          <a href="<?= e($url(array_replace($filters, ['tab' => $key]))) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= te($label) ?><?php if ($key === 'inbox'): ?> <span class="team-messages__count"><?= e($inboxCount) ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </nav>
      <form method="get" action="<?= e($url()) ?>" class="team-messages__filters">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label class="team-messages__filter-field">
          <span class="validation-sr-only"><?= te('Search messages') ?></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
          <input type="search" name="q" value="<?= e($search) ?>" maxlength="120" placeholder="<?= te('Search messages') ?>…">
        </label>
        <label class="team-messages__filter-field">
          <span class="validation-sr-only"><?= te('Search parking locations') ?></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
          <input type="search" name="location" value="<?= e($location) ?>" maxlength="120" placeholder="<?= te('Search parking locations') ?>…">
        </label>
        <label class="team-messages__filter-field">
          <span class="validation-sr-only"><?= te('City') ?></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 21V4l10-2v19M14 9h6v12M2 21h20M7 6v2m4-3v2M7 11v2m4-3v2M7 16v2m4-3v2m6-5v2m0 3v2"/></svg>
          <select name="city" data-select-search="off">
            <option value=""><?= te('All cities') ?></option>
            <?php foreach ($cities as $name): ?>
              <option value="<?= e($name) ?>"<?= mb_strtolower($name, 'UTF-8') === $cityKey ? ' selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="btn btn-secondary"><?= te('Search') ?></button>
      </form>
    </div>

    <div class="team-messages__workspace">
      <nav class="team-messages__list" aria-label="<?= te('Conversations') ?>">
        <?php if (!$list['rows']): ?>
          <p class="team-messages__empty muted"><?= te('No matching conversations.') ?></p>
        <?php else: ?>
          <ul>
            <?php foreach ($list['rows'] as $item): ?>
              <li>
                <a href="<?= e($url($listContext + ['thread' => $item['id']])) ?>#team-message-detail"
                   <?= $thread && $item['id'] === $thread['id'] ? 'aria-current="true"' : '' ?>>
                  <strong><?= e($messageText($item['subject'])) ?></strong>
                  <time datetime="<?= e(date(DATE_ATOM, $item['updated_at'])) ?>"><?= e(date('Y-m-d', $item['updated_at']) === date('Y-m-d')
                      ? date('H:i', $item['updated_at']) : date('j M, H:i', $item['updated_at'])) ?></time>
                  <span class="team-messages__location muted"><?= $item['location_name'] ? e($item['location_name']) : te('General') ?></span>
                  <?php if ($item['status'] === 'escalated'): ?>
                    <span class="team-messages__escalated"><?= te('Escalated to Management') ?></span>
                  <?php endif; ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($list['pages'] > 1) pagination_nav($list['page'], $list['pages'],
            static fn(int $number): string => $url($filters + ['page' => $number])); ?>
      </nav>

      <section class="team-messages__detail" id="team-message-detail" aria-labelledby="team-message-detail-title">
        <?php if ($thread): ?>
          <div class="team-messages__detail-heading">
            <h2 id="team-message-detail-title"><?= e($messageText($thread['subject'])) ?></h2>
            <div class="team-messages__detail-meta">
              <span class="team-messages__detail-location"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg><?= $thread['location_name'] ? e($thread['location_name']) : te('General') ?></span>
              <span class="team-messages__status team-messages__status--<?= e($thread['status']) ?>"><?= te(TEAM_MESSAGE_STATUSES[$thread['status']]) ?></span>
            </div>
            <p class="muted"><?= te('To') ?>: <?= $recipients ? e(implode(', ', array_map(static fn(array $recipient): string =>
                $recipient['recipient_id'] === null ? t(TEAM_MESSAGE_GROUPS[$recipient['recipient_role']])
                    : $recipient['recipient_name'] . ' · ' . t(TEAM_MESSAGE_ROLES[$recipient['recipient_role']]), $recipients))) : te('All team members') ?></p>
          </div>

          <ol class="team-messages__posts" tabindex="0" aria-label="<?= te('Messages') ?>" data-team-chat data-thread-id="<?= e($thread['id']) ?>"
              data-read-endpoint="<?= e(mypark_page_url('api/team-message-reads.php')) ?>" data-csrf="<?= e(csrf()) ?>"
              data-read-ready="<?= team_message_reads_ready($db) ? '1' : '0' ?>" data-seen-label="<?= te('Seen') ?>">
            <?php foreach ($posts as $post): $ownMessage = (int)$post['author_id'] === (int)$actor['id']; ?>
              <li class="team-messages__bubble<?= $ownMessage ? ' team-messages__bubble--own' : '' ?>" data-post-id="<?= e($post['id']) ?>"<?= $ownMessage ? ' data-own-message' : '' ?>>
                <span class="team-messages__avatar team-messages__avatar--<?= e($post['author_role']) ?>" aria-hidden="true"><?= e($authorInitials($post['author_name'])) ?></span>
                <div class="team-messages__post-content">
                <header>
                  <div><strong><?= e($post['author_name']) ?></strong>
                    <span class="team-messages__role"><?= te(TEAM_MESSAGE_ROLES[$post['author_role']]) ?></span></div>
                </header>
                <p><?= e($messageText($post['body'])) ?></p>
                <div class="team-messages__bubble-meta">
                  <time datetime="<?= e(date(DATE_ATOM, $post['sent_at'])) ?>"><?= e(date('j M Y, H:i', $post['sent_at'])) ?></time>
                  <?php if ($ownMessage): ?><span class="team-messages__read-state<?= (int)$post['seen_count'] > 0 ? ' is-seen' : '' ?>" data-message-state aria-live="polite"><span aria-hidden="true"><?= (int)$post['seen_count'] > 0 ? '✓✓' : '✓' ?></span> <span data-message-state-label><?= te((int)$post['seen_count'] > 0 ? 'Seen' : 'Sent') ?></span></span><?php endif; ?>
                </div>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>

          <?php
          $postUrl = $url($listContext + ['thread' => $thread['id']]) . '#team-message-detail';
          $statusActions = array_filter(team_message_action_statuses($actor['role']), static fn(string $status): bool =>
              $thread['status'] === 'resolved' ? $status === 'open' : ($status !== 'open' && $status !== $thread['status']));
          ?>
          <?php if ($thread['status'] !== 'resolved'): ?>
            <form id="team-message-reply" method="post" action="<?= e($postUrl) ?>" class="team-messages__compose" data-submit-once>
              <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
              <input type="hidden" name="action" value="reply">
              <input type="hidden" name="thread_id" value="<?= e($thread['id']) ?>">
              <input type="hidden" name="submission" value="<?= e(bin2hex(random_bytes(16))) ?>">
              <label><?= te('Reply') ?>
                <textarea name="body" maxlength="4000" rows="2" required data-chat-reply placeholder="<?= te('Type your reply here...') ?>"><?= e($draft['body'] ?? '') ?></textarea>
              </label>
            </form>
          <?php endif; ?>

          <div class="team-messages__actions">
            <?php if ($statusActions): ?>
              <form method="post" action="<?= e($postUrl) ?>" data-submit-once>
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="thread_id" value="<?= e($thread['id']) ?>">
                <?php foreach ($statusActions as $action => $status): ?>
                  <button type="submit" class="btn btn-secondary" name="action" value="<?= e($action) ?>"><?= te($actions[$action]) ?></button>
                <?php endforeach; ?>
              </form>
            <?php endif; ?>
            <?php if ($thread['status'] !== 'resolved'): ?>
              <button class="btn" type="submit" form="team-message-reply"><?= te('Send reply') ?></button>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <h2 id="team-message-detail-title"><?= te('No conversation selected') ?></h2>
          <p class="muted"><?= te('Select a conversation or start a new message.') ?></p>
        <?php endif; ?>
      </section>
    </div>
    <?php require __DIR__ . '/team-message-compose.php'; ?>
  <?php endif; ?>
</section>
<?php if (!$messageFragment): ?>
<script src="assets/js/team-recipient-picker.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/team-recipient-picker.js') ?>" defer></script>
<script src="assets/js/team-message-compose.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/team-message-compose.js') ?>" defer></script>
<script src="assets/js/team-message-chat.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/team-message-chat.js') ?>" defer></script>
<script src="assets/js/team-messages-ajax.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/team-messages-ajax.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>
<?php endif; ?>

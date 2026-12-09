<?php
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
$page = team_message_id($_GET['page'] ?? null) ?? 1;
$selectedId = team_message_id($_GET['thread'] ?? null);
$compose = ($_GET['compose'] ?? '') === '1';
$filters = ['tab' => $tab, 'q' => $search, 'city' => $city];
$draft = [];
$errorMessage = '';
$unavailable = false;
$lots = array_column(array_filter(MyParkData::$records['lots'], static fn(array $lot): bool => !isset($lot['deleted_at'])), null, 'id');
uasort($lots, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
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
                    'escalate' => 'Conversation escalated to Super Admin.',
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

    $list = team_message_list($db, $workspace, $tab, $city, $search, $page, $actor);
    $listContext = $filters + ['page' => $list['page']];
    $thread = $compose ? null : ($selectedId === null ? ($list['rows'][0] ?? null) : team_message_thread($db, $workspace, $selectedId, $actor));
    if ($selectedId !== null && !$compose && $thread === null && $errorMessage === '') {
        http_response_code(404);
        $errorMessage = 'Conversation not found.';
    }
    $posts = $thread ? team_message_posts($db, $workspace, (int)$thread['id'], $actor) : [];
    $recipients = $thread ? team_message_targets($db, $workspace, (int)$thread['id'], $actor) : [];
    $cityList = $db->prepare("SELECT DISTINCT city FROM team_message_threads WHERE workspace_id = ? AND city IS NOT NULL AND city <> ''");
    $cityList->execute([$workspace]);
    $cities = array_unique(array_filter([...array_column($lots, 'city'), ...$cityList->fetchAll(PDO::FETCH_COLUMN), $city],
        static fn(mixed $name): bool => is_string($name) && $name !== ''));
    sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
} catch (PDOException $error) {
    http_response_code(503);
    error_log('MyPark team messages unavailable: ' . $error->getCode());
    $unavailable = true;
    $errorMessage = 'Team messages are temporarily unavailable.';
}

head('Messages');
?>
<link rel="stylesheet" href="assets/css/team-messages.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/team-messages.css') ?>">
<section class="card team-messages" aria-labelledby="team-messages-title">
  <div class="team-messages__heading">
    <h1 id="team-messages-title"><?= te('Messages') ?></h1>
    <?php if (!$unavailable): ?>
      <a class="btn" href="<?= e($url($listContext + ['compose' => 1])) ?>#team-message-detail"><?= te('New message') ?></a>
    <?php endif; ?>
  </div>

  <?php if ($errorMessage !== ''): ?>
    <p class="team-messages__notice" role="alert"><?= te($errorMessage) ?></p>
  <?php endif; ?>

  <?php if (!$unavailable): ?>
    <div class="team-messages__toolbar">
      <nav class="team-messages__tabs" aria-label="<?= te('Message status') ?>">
        <?php foreach (['inbox' => 'Inbox', 'resolved' => 'Resolved'] as $key => $label): ?>
          <a href="<?= e($url(array_replace($filters, ['tab' => $key]))) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= te($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <form method="get" action="<?= e($url()) ?>" class="team-messages__filters">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label>
          <span class="validation-sr-only"><?= te('Search messages') ?></span>
          <input type="search" name="q" value="<?= e($search) ?>" maxlength="120" placeholder="<?= te('Search messages') ?>">
        </label>
        <label>
          <span class="validation-sr-only"><?= te('City') ?></span>
          <select name="city">
            <option value=""><?= te('All cities') ?></option>
            <?php foreach ($cities as $name): ?>
              <option value="<?= e($name) ?>"<?= $name === $city ? ' selected' : '' ?>><?= e($name) ?></option>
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
                  <strong><?= e($item['subject']) ?></strong>
                  <time datetime="<?= e(date(DATE_ATOM, $item['updated_at'])) ?>"><?= e(date('Y-m-d', $item['updated_at']) === date('Y-m-d')
                      ? date('H:i', $item['updated_at']) : date('j M, H:i', $item['updated_at'])) ?></time>
                  <span class="team-messages__location muted"><?= $item['location_name'] ? e($item['location_name']) : te('General') ?></span>
                  <?php if ($item['status'] === 'escalated'): ?>
                    <span class="team-messages__escalated"><?= te('Escalated to Super Admin') ?></span>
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
        <?php if ($compose): ?>
          <h2 id="team-message-detail-title"><?= te('New message') ?></h2>
          <form method="post" action="<?= e($url($listContext + ['compose' => 1])) ?>#team-message-detail" class="team-messages__compose" data-submit-once>
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="submission" value="<?= e(bin2hex(random_bytes(16))) ?>">
            <div class="team-recipient" data-recipient-picker
                 data-everyone="<?= te('Everyone') ?>" data-groups="<?= te('Groups') ?>" data-people="<?= te('People') ?>"
                 data-search="<?= te('Search recipients') ?>" data-empty="<?= te('No matching recipients.') ?>">
              <label for="team-recipient-select" id="team-recipient-label"><?= te('To') ?></label>
              <select id="team-recipient-select" name="recipient" required>
                <option value="" disabled<?= ($draft['recipient'] ?? '') === '' ? ' selected' : '' ?>><?= te('Choose a recipient') ?></option>
                <option value="team"<?= ($draft['recipient'] ?? '') === 'team' ? ' selected' : '' ?>><?= te('All team members') ?></option>
                <optgroup label="<?= te('Groups') ?>">
                  <?php foreach (TEAM_MESSAGE_GROUPS as $role => $label): if (!isset($recipientChoices['role:' . $role])) continue; ?>
                    <option value="<?= e('role:' . $role) ?>"<?= ($draft['recipient'] ?? '') === 'role:' . $role ? ' selected' : '' ?>><?= te($label) ?></option>
                  <?php endforeach; ?>
                </optgroup>
                <?php foreach (TEAM_MESSAGE_ROLES as $role => $label):
                    $people = array_filter($recipientChoices, static fn(array $recipient): bool => $recipient['id'] !== null && $recipient['role'] === $role);
                    if (!$people) continue;
                ?>
                  <optgroup label="<?= te($label) ?>">
                    <?php foreach ($people as $key => $recipient): ?>
                      <option value="<?= e($key) ?>" data-name="<?= e($recipient['name']) ?>" data-email="<?= e($recipient['email']) ?>" data-role="<?= te($label) ?>"<?= ($draft['recipient'] ?? '') === $key ? ' selected' : '' ?>><?= e($recipient['name'] . ' · ' . $recipient['email']) ?></option>
                    <?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              </select>
            </div>
            <label><?= te('Subject') ?>
              <input name="subject" value="<?= e($draft['subject'] ?? '') ?>" maxlength="140" required>
            </label>
            <label><?= te('Location') ?>
              <select name="location">
                <option value=""><?= te('General') ?></option>
                <?php foreach ($lots as $id => $lot): ?>
                  <option value="<?= e($id) ?>"<?= (string)$id === ($draft['location'] ?? '') ? ' selected' : '' ?>><?= e($lot['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label><?= te('Message') ?>
              <textarea name="body" maxlength="4000" rows="5" required><?= e($draft['body'] ?? '') ?></textarea>
            </label>
            <div class="team-messages__actions">
              <a class="btn btn-secondary" href="<?= e($url($listContext)) ?>"><?= te('Cancel') ?></a>
              <button type="submit" class="btn"><?= te('Send message') ?></button>
            </div>
          </form>
        <?php elseif ($thread): ?>
          <div class="team-messages__detail-heading">
            <h2 id="team-message-detail-title"><?= e($thread['subject']) ?></h2>
            <p class="muted"><?= $thread['location_name'] ? e($thread['location_name']) : te('General') ?> · <?= te(TEAM_MESSAGE_STATUSES[$thread['status']]) ?></p>
            <p class="muted"><?= te('To') ?>: <?= $recipients ? e(implode(', ', array_map(static fn(array $recipient): string =>
                $recipient['recipient_id'] === null ? t($recipient['recipient_name'])
                    : $recipient['recipient_name'] . ' · ' . t(TEAM_MESSAGE_ROLES[$recipient['recipient_role']]), $recipients))) : te('All team members') ?></p>
          </div>

          <ol class="team-messages__posts">
            <?php foreach ($posts as $post): ?>
              <li>
                <header>
                  <div><strong><?= e($post['author_name']) ?></strong>
                    <span class="muted"><?= te(['staff' => 'Staff', 'admin' => 'Admin', 'superadmin' => 'Super Admin'][$post['author_role']]) ?></span></div>
                  <time class="muted" datetime="<?= e(date(DATE_ATOM, $post['sent_at'])) ?>"><?= e(date('j M Y, H:i', $post['sent_at'])) ?></time>
                </header>
                <p><?= e($post['body']) ?></p>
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
                <textarea name="body" maxlength="4000" rows="4" required><?= e($draft['body'] ?? '') ?></textarea>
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
  <?php endif; ?>
</section>
<script src="assets/js/team-recipient-picker.js?v=<?= filemtime(dirname(__DIR__) . '/assets/js/team-recipient-picker.js') ?>" defer></script>
<?php foot(showChatbot: false); ?>

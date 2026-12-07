<?php

const MYPARK_ADMIN_PAGE = true;
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/faq-management.php';

require_admin();
header('Cache-Control: private, no-store');
$path = (me()['role'] === 'superadmin' ? 'superadmin' : 'admin') . '/faq-management.php';
$ready = faq_storage_ready();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    check_csrf();
    try {
        faq_save($_POST);
        flash(['type' => 'success', 'message' => match ($_POST['action']) {
            'archive' => 'FAQ archived.', 'restore' => 'FAQ restored.', default => 'FAQ saved.',
        }]);
    } catch (RuntimeException $error) {
        if ($error instanceof PDOException) throw $error;
        flash(['type' => 'error', 'message' => $error->getMessage()]);
        $_SESSION['faq_form'] = array_intersect_key($_POST, array_flip([
            'topic', 'question_en', 'answer_en', 'question_zh-Hans', 'answer_zh-Hans', 'question_ms', 'answer_ms',
        ]));
    }
    $topic = $_POST['topic'] ?? '';
    $query = isset($_SESSION['faq_form']) ? '?' . http_build_query(['edit' => $topic ?: 'new']) : '';
    header('Location: ' . mypark_page_url($path . $query), true, 303);
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$entries = faq_entries();
$catalog = faq_catalog(includeArchived: true);
$insights = faq_chat_insights();
$edit = $_GET['edit'] ?? '';
$editing = $ready && is_string($edit) && ($edit === 'new' || isset($catalog[$edit]));
$topic = $editing && $edit !== 'new' ? $edit : '';
$draft = $_SESSION['faq_form'] ?? [];
unset($_SESSION['faq_form']);
$activeCount = count(array_filter(array_keys($catalog), static fn(string $key): bool => empty($entries[$key]['archived'])));
$publicUrl = 'pages/support/support.php?view=faq';
$search = $_GET['q'] ?? '';
$search = is_string($search) && mb_check_encoding($search, 'UTF-8') ? mb_substr(trim($search), 0, 180) : '';
$status = $_GET['status'] ?? '';
$visible = array_filter($catalog, static function (array $faq, string $key) use ($search, $status, $entries): bool {
    $archived = !empty($entries[$key]['archived']);
    if (($status === 'published' && $archived) || ($status === 'archived' && !$archived)) return false;
    return $search === '' || mb_stripos($faq[0], $search) !== false;
}, ARRAY_FILTER_USE_BOTH);
$peak = (int)($insights[0]['total'] ?? 1);
head('FAQ management');
?>
<link rel="stylesheet" href="assets/css/faq-management.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/faq-management.css') ?>">
<div class="faq-management container">
  <header class="card faq-management__header">
    <div>
      <h1><?= te('FAQ management') ?></h1>
      <p class="muted"><?= te('Manage the answers members see in the FAQ and Parking Assistant.') ?></p>
    </div>
    <div class="faq-management__actions">
      <a class="btn btn-secondary" href="<?= e($publicUrl) ?>"><?= te('View public FAQ') ?></a>
      <?php if ($ready): ?><a class="btn" href="<?= e($path) ?>?edit=new#faq-editor"><?= te('Add FAQ') ?></a><?php endif; ?>
    </div>
  </header>

  <?php if (!$ready): ?>
    <p class="card" role="status"><?= te('FAQ storage is unavailable. Import the updated database.sql first.') ?></p>
  <?php endif; ?>

  <?php if ($editing): ?>
    <section class="card" id="faq-editor" aria-labelledby="faq-editor-title">
      <h2 id="faq-editor-title"><?= te($topic === '' ? 'Add FAQ' : 'Edit FAQ') ?></h2>
      <p class="muted"><?= te('English is required. Add a Chinese or Malay translation if available.') ?></p>
      <form method="post" action="<?= e($path) ?>" class="faq-management__form">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="topic" value="<?= e($topic) ?>">
        <input type="hidden" name="revision" value="<?= e($entries[$topic]['revision'] ?? 0) ?>">
        <?php foreach (MYPARK_LANGUAGES as $language => $label):
            [$defaultQuestion, $defaultAnswers] = faq_catalog($language, true)[$topic] ?? ['', []];
            $content = $entries[$topic]['content'][$language] ?? null;
            $question = $draft['question_' . $language] ?? ($content['question'] ?? ($entries[$topic]['content'] ?? false ? '' : $defaultQuestion));
            $answer = $draft['answer_' . $language] ?? ($content['answer'] ?? ($entries[$topic]['content'] ?? false ? '' : implode("\n\n", $defaultAnswers)));
        ?>
          <fieldset>
            <legend><?= e($label) ?></legend>
            <label for="faq-question-<?= e($language) ?>"><?= te('Question') ?></label>
            <input id="faq-question-<?= e($language) ?>" name="question_<?= e($language) ?>" maxlength="180" value="<?= e($question) ?>" <?= $language === 'en' ? 'required' : '' ?>>
            <label for="faq-answer-<?= e($language) ?>"><?= te('Answer') ?></label>
            <textarea id="faq-answer-<?= e($language) ?>" name="answer_<?= e($language) ?>" maxlength="3000" rows="4" <?= $language === 'en' ? 'required' : '' ?>><?= e($answer) ?></textarea>
          </fieldset>
        <?php endforeach; ?>
        <div class="faq-management__actions">
          <button class="btn" name="action" value="save"><?= te('Save FAQ') ?></button>
          <a class="btn btn-secondary" href="<?= e($path) ?>"><?= te('Cancel') ?></a>
        </div>
      </form>
    </section>
  <?php endif; ?>

  <div class="faq-management__grid">
    <section class="card" aria-labelledby="faq-library-title">
      <h2 id="faq-library-title"><?= te('FAQ list') ?></h2>
      <p class="muted"><?= te('{count} published', ['count' => $activeCount]) ?></p>
      <form method="get" action="<?= e($path) ?>" class="faq-management__filters">
        <div>
          <label for="faq-manage-search"><?= te('Search questions') ?></label>
          <input id="faq-manage-search" name="q" type="search" maxlength="180" value="<?= e($search) ?>">
        </div>
        <div>
          <label for="faq-manage-status"><?= te('Status') ?></label>
          <select id="faq-manage-status" name="status">
            <?php foreach (['' => 'All statuses', 'published' => 'Published', 'archived' => 'Archived'] as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= te($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-secondary" type="submit"><?= te('Search') ?></button>
      </form>
      <?php if (!$visible): ?><p class="faq-management__empty"><?= te('No matching questions. Try another keyword.') ?></p><?php endif; ?>
      <ul class="faq-management__list">
        <?php foreach ($visible as $key => [$question]): $archived = !empty($entries[$key]['archived']); ?>
          <li>
            <div class="faq-management__question">
              <strong><?= e($question) ?></strong>
              <span class="faq-management__status<?= $archived ? ' is-archived' : '' ?>"><?= te($archived ? 'Archived' : 'Published') ?></span>
            </div>
            <?php if ($ready): ?>
              <form method="post" action="<?= e($path) ?>" class="faq-management__actions">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="topic" value="<?= e($key) ?>">
                <input type="hidden" name="revision" value="<?= e($entries[$key]['revision'] ?? 0) ?>">
                <a class="btn btn-secondary" href="<?= e($path . '?' . http_build_query(['edit' => $key]) . '#faq-editor') ?>"><?= te('Edit') ?></a>
                <button class="btn btn-secondary" name="action" value="<?= $archived ? 'restore' : 'archive' ?>"><?= te($archived ? 'Restore' : 'Archive') ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
    <section class="card" aria-labelledby="faq-insights-title">
      <h2 id="faq-insights-title"><?= te('Most asked in Parking Assistant') ?></h2>
      <p class="muted"><?= te('Last 30 days. Counts group member questions by topic.') ?></p>
      <?php if (!$insights): ?>
        <p class="faq-management__empty"><?= te('No member chat questions have been counted yet.') ?></p>
      <?php else: ?>
        <ol class="faq-management__list faq-management__ranking">
          <?php foreach ($insights as $item): $key = $item['topic_key']; ?>
            <li>
              <span><?= e($catalog[$key][0] ?? t(FAQ_CHAT_TOPICS[$key] ?? 'Archived FAQ')) ?></span>
              <strong><?= e(number_format((int)$item['total'])) ?></strong>
              <meter min="0" max="<?= e($peak) ?>" value="<?= e((int)$item['total']) ?>" aria-hidden="true"></meter>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php foot(false); ?>

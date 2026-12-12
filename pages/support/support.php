<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (($_GET['view'] ?? '') === 'faq') {
    require dirname(__DIR__, 2) . '/includes/faq.php';
    return;
}
require_login();
require dirname(__DIR__, 2) . '/includes/support-feedback.php';
$account = me();
$isMember = $account['role'] === 'driver';
const SUPPORT_AUTO_REPLY = 'Your message is saved for this session. Live support is unavailable.';
$_SESSION['support_chat'] ??= $_SESSION['demo_chat'] ?? [];
unset($_SESSION['demo_chat']);
MyParkData::$records['reviews'] ??= [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'review') {
        $rating = support_rating($_POST['rating'] ?? null);
        $review = support_input($_POST['review'] ?? '', allowBlank: true);
        if (!MyParkData::reviewsAvailable()) {
            flash('Parking reviews are temporarily unavailable.');
        } elseif ($rating === null || $review === null) {
            flash('Choose a star rating and keep feedback to 2,000 characters or fewer.');
        } else {
            $submittedAt = time();
            MyParkData::$records['reviews'][] = [
                'user_id' => $account['id'], 'rating' => $rating, 'review' => $review,
                'at' => date('Y-m-d H:i', $submittedAt), 'submitted_at' => $submittedAt,
                'from_customer' => $isMember,
            ];
            if ($isMember) support_notify_managers('review');
            flash('Review saved.');
        }
    } else {
        $message = support_input($_POST['message'] ?? null);
        if ($message === null) {
            flash('Message failed. Enter a message of up to 2,000 characters.');
        } elseif ($isMember) {
            support_save_message($account['id'], $message);
            flash(['type' => 'success', 'message' => 'Message sent to customer support.']);
        } else {
            $_SESSION['support_chat'][] = ['by' => $account['name'], 'text' => $message, 'at' => date('H:i')];
            $_SESSION['support_chat'][] = ['by' => 'MyPark Support', 'text' => SUPPORT_AUTO_REPLY, 'at' => date('H:i')];
        }
    }
    header('Location: ' . mypark_page_url('pages/support/support.php'));
    exit;
}
$savedMessages = $isMember ? array_reverse(support_messages($account['id'])) : [];
head('Support');
?>
<div class="parking-support">
<h1><?= te('Parking support') ?></h1>
<p class="muted"><?= te($isMember ? 'Send a message or leave a review for the MyPark team.' : SUPPORT_AUTO_REPLY) ?></p>
<div class="parking-support__forms">
  <section class="card" id="chat" aria-labelledby="support-message-title">
    <h2 id="support-message-title"><?= te('Send a message') ?></h2>
    <?php if ($_SESSION['support_chat'] || $savedMessages): ?>
      <div class="chat">
        <?php foreach ($_SESSION['support_chat'] as $message): ?>
          <?php $legacyReply = $message['by'] === 'MyPark Support (demo)' && $message['text'] === 'Your message is saved in this demo session. Live agent support is not connected yet.'; ?>
          <p><b><?= e($legacyReply ? 'MyPark Support' : $message['by']) ?></b> <small><?= e($message['at']) ?></small><br><span class="parking-support__entry-text"><?= $legacyReply || ($message['by'] === 'MyPark Support' && $message['text'] === SUPPORT_AUTO_REPLY) ? te(SUPPORT_AUTO_REPLY) : e($message['text']) ?></span></p>
        <?php endforeach; ?>
        <?php foreach ($savedMessages as $savedMessage): ?>
          <p><b><?= e($account['name']) ?></b> <small><?= e(date('j M, H:i', (int)$savedMessage['submitted_at'])) ?></small><br><span class="parking-support__entry-text"><?= e($savedMessage['message']) ?></span></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <form class="parking-support__form" method="post">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <label for="support-message"><?= te('Message') ?></label>
      <textarea id="support-message" name="message" rows="4" required maxlength="2000" placeholder="<?= te('How can we help?') ?>"></textarea>
      <button type="submit"><?= te('Send') ?></button>
    </form>
  </section>
  <section class="card" aria-labelledby="support-review-title">
    <h2 id="support-review-title"><?= te('How was your experience with MyPark?') ?></h2>
    <?php if (!MyParkData::reviewsAvailable()): ?>
      <p class="muted" role="status"><?= te('Parking reviews are temporarily unavailable.') ?></p>
    <?php else: ?>
    <form class="parking-support__form" method="post">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="review">
      <fieldset class="parking-support__rating" aria-describedby="support-rating-scale">
        <legend><?= te('Overall experience') ?></legend>
        <div class="parking-support__stars">
          <?php foreach ([1 => 'Very poor', 2 => 'Poor', 3 => 'Okay', 4 => 'Good', 5 => 'Excellent'] as $value => $label):
              $ratingLabel = t('{rating} out of 5: {description}', ['rating' => $value, 'description' => t($label)]);
          ?>
            <label class="parking-support__star" title="<?= e($ratingLabel) ?>">
              <input class="validation-sr-only" type="radio" name="rating" value="<?= $value ?>" required>
              <span class="parking-support__star-icon" aria-hidden="true"></span>
              <span class="validation-sr-only"><?= e($ratingLabel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <p class="muted parking-support__rating-scale" id="support-rating-scale"><em><?= te('Very poor') ?> → <?= te('Excellent') ?></em></p>
      </fieldset>
      <label for="support-review"><?= te('What could we improve?') ?> <small class="muted"><?= te('(optional)') ?></small></label>
      <textarea id="support-review" name="review" rows="4" maxlength="2000" placeholder="<?= te('Share feedback') ?>"></textarea>
      <button type="submit"><?= te('Submit review') ?></button>
    </form>
    <?php endif; ?>
  </section>
</div>
<?php $reviews = array_filter(MyParkData::$records['reviews'], fn($review) => $review['user_id'] === me()['id']); ?>
<?php if ($reviews): ?>
  <h2><?= te('Your reviews') ?></h2>
  <?php foreach (array_reverse($reviews) as $review): ?>
    <article class="card">
      <b><?= (int)$review['rating'] ?>/5</b><small> · <?= e($review['at']) ?></small>
      <?php if (($review['review'] ?? '') !== ''): ?>
        <p class="parking-support__entry-text"><?= e($review['review']) ?></p>
      <?php endif; ?>
      <?php
      $displayQuestionRatings = $review['question_ratings'] ?? [];
      require dirname(__DIR__, 2) . '/includes/support-question-ratings.php';
      ?>
    </article>
  <?php endforeach; ?>
<?php endif; ?>
</div>
<?php foot(); ?>

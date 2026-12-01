<?php
require __DIR__ . '/includes/bootstrap.php';
if (($_GET['view'] ?? '') === 'faq') {
    require __DIR__ . '/includes/faq.php';
    return;
}
require_login();
const SUPPORT_AUTO_REPLY = 'Your message is saved for this session. Live support is unavailable.';
$_SESSION['support_chat'] ??= $_SESSION['demo_chat'] ?? [];
unset($_SESSION['demo_chat']);
MyParkData::$records['reviews'] ??= [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'review') {
        $rating = filter_var($_POST['rating'] ?? '', FILTER_VALIDATE_INT);
        $review = trim($_POST['review'] ?? '');
        if ($rating === false || $rating < 1 || $rating > 5 || $review === '' || strlen($review) > 2000) {
            flash('Review failed. Choose a rating and enter a review of up to 2,000 characters.');
        } else {
            MyParkData::$records['reviews'][] = ['user_id' => me()['id'], 'rating' => $rating, 'review' => $review, 'at' => date('Y-m-d H:i')];
            flash('Review saved.');
        }
    } else {
        $message = trim($_POST['message'] ?? '');
        if ($message === '' || strlen($message) > 2000) {
            flash('Message failed. Enter a message of up to 2,000 characters.');
        } else {
            $_SESSION['support_chat'][] = ['by' => me()['name'], 'text' => $message, 'at' => date('H:i')];
            $_SESSION['support_chat'][] = ['by' => 'MyPark Support', 'text' => SUPPORT_AUTO_REPLY, 'at' => date('H:i')];
        }
    }
    header('Location: support.php');
    exit;
}
head('Support');
?>
<h1><?= te('Parking support') ?></h1>
<p class="muted"><?= te(SUPPORT_AUTO_REPLY) ?></p>
<section class="card chat" id="chat">
  <?php foreach ($_SESSION['support_chat'] as $message): ?>
    <?php $legacyReply = $message['by'] === 'MyPark Support (demo)' && $message['text'] === 'Your message is saved in this demo session. Live agent support is not connected yet.'; ?>
    <p><b><?= e($legacyReply ? 'MyPark Support' : $message['by']) ?></b> <small><?= e($message['at']) ?></small><br><?= $legacyReply || ($message['by'] === 'MyPark Support' && $message['text'] === SUPPORT_AUTO_REPLY) ? te(SUPPORT_AUTO_REPLY) : e($message['text']) ?></p>
  <?php endforeach; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <label><?= te('Message') ?><input name="message" required maxlength="2000" placeholder="<?= te('How can we help?') ?>"></label><button><?= te('Send') ?></button>
  </form>
</section>
<h2><?= te('Rate your parking experience') ?></h2>
<form method="post" class="card">
  <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="review">
  <label><?= te('Rating') ?><select name="rating">
    <?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Okay', 2 => 'Poor', 1 => 'Bad'] as $value => $label): ?>
      <option value="<?= $value ?>"><?= $value ?> - <?= te($label) ?></option>
    <?php endforeach; ?>
  </select></label>
  <label><?= te('Review') ?><input name="review" placeholder="<?= te('Share feedback') ?>" maxlength="2000" required></label><button><?= te('Submit review') ?></button>
</form>
<?php $reviews = array_filter(MyParkData::$records['reviews'], fn($review) => $review['user_id'] === me()['id']); ?>
<?php if ($reviews): ?>
  <h2><?= te('Your reviews') ?></h2>
  <?php foreach (array_reverse($reviews) as $review): ?>
    <article class="card"><b><?= (int)$review['rating'] ?>/5</b><small> · <?= e($review['at']) ?></small><p><?= e($review['review']) ?></p></article>
  <?php endforeach; ?>
<?php endif; ?>
<?php foot(); ?>

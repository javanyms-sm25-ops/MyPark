<link rel="stylesheet" href="assets/css/parking-feedback.css?v=<?= filemtime(__DIR__ . '/../assets/css/parking-feedback.css') ?>">
<dialog class="parking-feedback-dialog" id="parking-feedback-dialog" aria-labelledby="parking-feedback-heading" aria-describedby="parking-feedback-intro" open>
  <button class="parking-feedback-close" type="button" data-feedback-close aria-label="<?= te('Close') ?>">&times;</button>
  <div class="parking-feedback-mark" aria-hidden="true">★</div>
  <h2 id="parking-feedback-heading"><?= te('How was your experience with MyPark?') ?></h2>
  <p id="parking-feedback-intro"><?= te('Your feedback helps us improve MyPark.') ?></p>
  <form method="post" action="<?= e(mypark_page_url('pages/support/ticket.php?id=' . $ticketId)) ?>" data-parking-feedback>
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="parking_feedback">
    <fieldset class="parking-feedback-rating">
      <legend class="validation-sr-only"><?= te('Rating') ?></legend>
      <?php foreach ([1 => 'Very poor', 2 => 'Poor', 3 => 'Average', 4 => 'Good', 5 => 'Excellent'] as $score => $description): ?>
        <label class="parking-feedback-star">
          <input type="radio" name="rating" value="<?= $score ?>" required<?= ($_POST['rating'] ?? '') === (string)$score ? ' checked' : '' ?>>
          <span aria-hidden="true">★</span>
          <span class="validation-sr-only"><?= e(t('{rating} out of 5: {description}', ['rating' => $score, 'description' => t($description)])) ?></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <label for="parking-feedback-note"><?= te('What could we improve?') ?> <small><?= te('(optional)') ?></small></label>
    <textarea id="parking-feedback-note" name="review" rows="3" maxlength="2000" placeholder="<?= te('Share feedback') ?>"><?= e($_POST['review'] ?? '') ?></textarea>
    <p class="parking-feedback-error" role="alert"<?= $feedbackError === '' ? ' hidden' : '' ?>><?= e(t($feedbackError)) ?></p>
    <button class="parking-feedback-submit" type="submit" data-busy-label="<?= te('Submitting…') ?>"><?= te('Submit review') ?></button>
  </form>
</dialog>
<script src="assets/js/parking-feedback.js?v=<?= filemtime(__DIR__ . '/../assets/js/parking-feedback.js') ?>" defer></script>

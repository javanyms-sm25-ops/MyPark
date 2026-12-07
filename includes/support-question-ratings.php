<?php if (is_array($displayQuestionRatings) && $displayQuestionRatings): ?>
  <dl class="support-question-ratings">
    <?php foreach (SUPPORT_RATING_QUESTIONS as $field => $question):
        if (!isset($displayQuestionRatings[$field])) continue;
    ?>
      <div>
        <dt><?= te($question) ?></dt>
        <dd><?= (int)$displayQuestionRatings[$field] ?>/5</dd>
      </div>
    <?php endforeach; ?>
  </dl>
<?php endif; ?>

<section class="team-messages__new" id="team-message-compose" aria-labelledby="team-message-compose-title"<?= $compose ? ' data-compose-open' : ' hidden' ?>>
          <div class="team-messages__new-heading"><h2 id="team-message-compose-title"><?= te('New message') ?></h2><button type="button" class="team-messages__close" data-close-team-compose hidden aria-label="<?= te('Close') ?>">×</button></div>
          <?php if ($errorMessage !== ''): ?><p class="team-messages__notice" role="alert"><?= te($errorMessage) ?></p><?php endif; ?>
          <form method="post" action="<?= e($url($listContext + ['compose' => 1])) ?>#team-message-compose" class="team-messages__compose" data-submit-once>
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
            <label><?= te('Message content') ?>
              <textarea name="body" maxlength="4000" rows="5" required><?= e($draft['body'] ?? '') ?></textarea>
            </label>
            <div class="team-messages__actions">
              <a class="btn btn-secondary" data-close-team-compose href="<?= e($url($listContext + ($selectedId !== null ? ['thread' => $selectedId] : []))) ?>"><?= te('Cancel') ?></a>
              <button type="submit" class="btn"><?= te('Send message') ?></button>
            </div>
          </form>
</section>

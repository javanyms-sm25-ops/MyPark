<?php

const PASSWORD_REQUIREMENTS = [
    'At least 8 characters' => '^.{8,}',
    'Password must contain 1 number' => '\p{Nd}',
    'Password must contain 1 special character' => '[\p{P}\p{S}]',
    'Password must contain 1 upper case and 1 lower case letter' => '^(?=.*\p{Lu})(?=.*\p{Ll})',
];
const PASSWORD_REQUIREMENTS_ERROR = 'Meet all four password requirements.';

function new_password_requirements_error(string $password, bool $requireComplexity = true): string {
    if (!$requireComplexity && preg_match_all('/./us', $password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 72) {
        return 'Password must be no more than 72 bytes (some characters use more than one byte).';
    }
    if ($requireComplexity) {
        foreach (PASSWORD_REQUIREMENTS as $pattern) {
            if (preg_match('~' . $pattern . '~us', $password) !== 1) return PASSWORD_REQUIREMENTS_ERROR;
        }
    }
    return '';
}

function render_password_requirements(string $id): void {
    ?>
    <ul class="password-requirements" id="<?= e($id) ?>">
      <?php foreach (PASSWORD_REQUIREMENTS as $label => $pattern): ?>
        <li data-password-rule="<?= e($pattern) ?>">
          <span class="password-rule-icon" aria-hidden="true"></span>
          <span role="status"><?= te($label) ?><span class="validation-sr-only" data-rule-status></span></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php
}

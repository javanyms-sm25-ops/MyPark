<?php

function ops_table_fallback(string $kind, array $rows, string $heading, array $columns, string $empty): void {
    $view = ajax_table_view($kind, $rows, $columns, ['empty' => $empty, 'unsortable' => ['profile_picture']])
        + ['inside_noscript' => true];
    ajax_table_begin($view);
    ?>
    <div class="ops-table-scroll">
      <table class="ops-table" aria-label="<?= te($heading) ?>">
        <?php ajax_table_head($view); ?>
        <tbody>
          <?php foreach ($view['rows'] as $row): ?>
            <tr><?php foreach (array_keys($columns) as $field): ?>
              <?php if ($field === 'profile_picture'): ?>
                <td data-column="profile_picture"><span class="ops-account-avatar" aria-hidden="true"><?= e($row['avatar_initial']) ?><?php if ($row['avatar_url']): ?><img src="<?= e($row['avatar_url']) ?>" alt="" width="40" height="40" loading="lazy"><?php endif; ?></span></td>
              <?php elseif ($field === 'last_online_ts'): ?>
                <td data-column="last_online_ts">
                  <?php if ($row['last_online_ts']): ?>
                    <time datetime="<?= e(date(DATE_ATOM, $row['last_online_ts'])) ?>"><?= e(date('d M Y, H:i', $row['last_online_ts']) . ' MYT') ?></time>
                  <?php else: ?><?= te('No activity recorded') ?><?php endif; ?>
                </td>
              <?php else: ?><td data-column="<?= e($field) ?>"><?= match ($field) {
                  'role_label', 'status' => te($row[$field]),
                  'paid_amount' => e('RM ' . number_format($row[$field], 2)),
                  default => e($row[$field]),
              } ?></td><?php endif; ?>
            <?php endforeach; ?></tr>
          <?php endforeach; ?>
          <?php ajax_table_empty($view); ?>
        </tbody>
      </table>
    </div>
    <?php
    ajax_table_end($view);
}

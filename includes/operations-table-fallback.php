<?php

function ops_table_fallback(string $kind, array $rows, string $heading, array $columns, string $empty): void {
    $view = ajax_table_view($kind, $rows, $columns, ['empty' => $empty]) + ['inside_noscript' => true];
    ajax_table_begin($view);
    ?>
    <div class="ops-table-scroll">
      <table class="ops-table" aria-label="<?= te($heading) ?>">
        <?php ajax_table_head($view); ?>
        <tbody>
          <?php foreach ($view['rows'] as $row): ?>
            <tr><?php foreach (array_keys($columns) as $field): ?>
              <td><?= match ($field) {
                  'role_label', 'status' => te($row[$field]),
                  'paid_amount' => e('RM ' . number_format($row[$field], 2)),
                  default => e($row[$field]),
              } ?></td>
            <?php endforeach; ?></tr>
          <?php endforeach; ?>
          <?php ajax_table_empty($view); ?>
        </tbody>
      </table>
    </div>
    <?php
    ajax_table_end($view);
}

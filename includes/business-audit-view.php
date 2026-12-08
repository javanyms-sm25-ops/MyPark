<?php
$renderAuditFields = static function (array $fields, array $previous, bool $initial): void {
    $updatedLabel = $initial ? 'Recorded value' : 'Updated value';
    ?>
    <div class="audit-comparison<?= $initial ? ' audit-comparison-initial' : '' ?>">
        <div class="audit-comparison-heading audit-comparison-grid" aria-hidden="true">
            <span><?= te('Setting') ?></span>
            <?php if (!$initial): ?><span><?= te('Previous value') ?></span><?php endif; ?>
            <span><?= te($updatedLabel) ?></span>
        </div>
        <dl class="audit-values">
            <?php foreach ($fields as $key => $value): ?>
                <div class="audit-comparison-grid">
                    <dt><?= te(BUSINESS_FIELDS[$key][0] ?? $key) ?></dt>
                    <?php if (!$initial): ?>
                    <dd>
                        <span class="audit-value-label"><?= te('Previous value') ?></span>
                        <?= e(isset($previous[$key]) && $previous[$key] !== '' ? business_display($key, $previous[$key]) : t('Not set')) ?>
                    </dd>
                    <?php endif; ?>
                    <dd class="audit-current-value">
                        <span class="audit-value-label"><?= te($updatedLabel) ?></span>
                        <?= e($value !== null && $value !== '' ? business_display($key, $value) : t('Not set')) ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>
    <?php
};
?>
<section class="business-history business-surface">
    <?php $hasAuditRows = false; ?>
    <?php foreach (array_reverse(MyParkData::$records['business_rules']) as $record):
        if (($scope && $record['scope_id'] !== $scope) || !business_allowed($actor, 'audit', $record['scope_id'])) continue;
        $subjectLabel = match ($record['kind']) {
            'pricing' => t($record['subject'] === 'zone_b' ? 'Zone B' : 'Zone A'),
            'campaign' => $record['new_value']['name'] ?? '',
            'access' => $names[$record['subject']] ?? '',
            default => '',
        };
        $category = t(BUSINESS_RIGHTS[$record['kind']] ?? 'Admin permissions');
        $changedBy = $names[$record['actor_id']] ?? t('System');
        $searchText = implode(' · ', array_filter([$category, $subjectLabel, $changedBy, $record['reason']]));
        if (stripos($searchText, $search) === false) continue;

        $hasAuditRows = true;
        $previous = $record['old_value'] ?? [];
        $initial = !$previous;
        $changed = $unchanged = [];
        foreach ($record['new_value'] as $key => $value) {
            if (array_key_exists($key, $previous) && $previous[$key] === $value) $unchanged[$key] = $value;
            else $changed[$key] = $value;
        }
        $saved = $record['changed_at'];
        $effective = $record['effective_at'] ?: $saved;
        ?>
        <details class="audit-record">
            <summary>
                <span class="audit-record-title">
                    <strong><?= e($subjectLabel ?: $category) ?></strong>
                    <?php if ($subjectLabel): ?><small><?= e($category) ?></small><?php endif; ?>
                </span>
                <time datetime="<?= e(date(DATE_ATOM, $saved)) ?>"><?= e(date('d M Y', $saved)) ?></time>
            </summary>
            <div class="audit-record-body">
                <dl class="audit-metadata">
                    <div><dt><?= te('Changed by') ?></dt><dd><?= e($changedBy) ?></dd></div>
                    <div><dt><?= te('Parking location') ?></dt><dd><?= e($locations[$record['scope_id']]['name'] ?? t('All locations')) ?></dd></div>
                    <div><dt><?= te('Saved at (MYT)') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $saved)) ?>"><?= e(date('d M Y, H:i', $saved)) ?></time></dd></div>
                    <div><dt><?= te('Effective from (MYT)') ?></dt><dd><time datetime="<?= e(date(DATE_ATOM, $effective)) ?>"><?= e(date('d M Y, H:i', $effective)) ?></time></dd></div>
                    <div class="audit-reason"><dt><?= te('Reason for change') ?></dt><dd><?= e($record['reason']) ?></dd></div>
                </dl>
                <?php if ($changed): $renderAuditFields($changed, $previous, $initial); ?>
                <?php else: ?><p class="business-note"><?= te('No field values changed.') ?></p><?php endif; ?>
                <?php if ($unchanged): ?>
                    <details class="audit-unchanged">
                        <summary><span><?= te('Unchanged fields') ?></span></summary>
                        <?php $renderAuditFields($unchanged, $previous, true); ?>
                    </details>
                <?php endif; ?>
            </div>
        </details>
    <?php endforeach; ?>
    <?php if (!$hasAuditRows): ?><p class="business-note"><?= te('No changes match these filters.') ?></p><?php endif; ?>
</section>

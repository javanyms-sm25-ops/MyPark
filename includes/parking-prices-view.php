<?php
$priceEdit = static fn(string $key, string $default): string => is_string($input[$key] ?? null) ? $input[$key] : $default;
$priceActive = ($_POST['action'] ?? '') === 'review' ? ($input['enabled'] ?? '') === '1' : (bool)$rule['enabled'];
$priceSamples = business_price_samples($rule['hourly'], $rule['daily']);
?>
<section class="business-surface pricing-scope" aria-labelledby="pricing-scope-title">
    <h2 id="pricing-scope-title"><span class="business-icon"><?= $priceIcon('filter') ?></span><?= te('Select location and zone') ?></h2>
    <form method="get" class="pricing-selector" data-pricing-selector data-page-auto-submit>
        <input type="hidden" name="tab" value="pricing">
        <div class="pricing-location">
            <label for="price-scope"><?= te('Parking location') ?></label>
            <select name="scope" id="price-scope">
                <?php foreach (($global ? [0 => t('All locations')] : []) + array_column($locations, 'name', 'id') as $id => $name): ?>
                    <option value="<?= $id ?>" <?= $id === $scope ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="price-scope-trigger" class="btn-secondary pricing-location-trigger" data-location-trigger aria-haspopup="dialog" aria-controls="pricing-location-dialog" hidden>
                <?= $priceIcon('search') ?><span><?= e($pricingLocation) ?></span><span class="pricing-chevron" aria-hidden="true"></span>
            </button>
        </div>
        <?php if ($subjects): ?>
        <fieldset class="pricing-zones">
            <legend><?= te('Parking zone') ?></legend>
            <div class="pricing-segments<?= count($subjects) > 1 ? ' pricing-segments-multiple' : '' ?>">
                <?php foreach ($subjects as $key => $label): ?>
                <label><input type="radio" name="subject" value="<?= e($key) ?>" <?= $key === $subject ? 'checked' : '' ?>><span><?= te($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php endif; ?>
        <button class="btn-secondary" data-pricing-show><?= te('Show') ?></button>
    </form>
    <dialog id="pricing-location-dialog" class="pricing-location-dialog" aria-labelledby="pricing-locations-title">
        <h2 id="pricing-locations-title"><?= te('Parking location') ?></h2>
        <label for="pricing-location-search"><?= te('Search parking locations') ?></label>
        <input type="search" id="pricing-location-search" autocomplete="off" autofocus>
        <p data-location-empty role="status" hidden><?= te('No matching parking locations.') ?></p>
        <ul data-location-options></ul>
        <button type="button" class="btn-secondary" data-location-close><?= te('Cancel') ?></button>
    </dialog>
</section>
<?php if (!$subjects): ?>
<p class="business-surface"><?= te('No parking zones are available for this selection.') ?></p>
<?php else: ?>
<form method="post" class="pricing-form" data-pricing-form data-saved-active="<?= (int)$rule['enabled'] ?>">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="review">
    <input type="hidden" name="revision" value="<?= $revision ?>">
    <input type="hidden" name="tab" value="pricing">
    <input type="hidden" name="scope" value="<?= $scope ?>">
    <input type="hidden" name="subject" value="<?= e($subject) ?>">
    <div class="pricing-config">
        <section class="business-surface" aria-labelledby="pricing-rate-title">
            <h2 id="pricing-rate-title"><span class="business-icon"><?= $priceIcon('coins') ?></span><?= te('Rate configuration') ?></h2>
            <div class="pricing-rate-fields">
                <label class="business-switch">
                    <input type="checkbox" name="enabled" value="1" role="switch" <?= $priceActive ? 'checked' : '' ?>>
                    <span class="business-switch-track" aria-hidden="true"></span><strong><?= te('Active') ?></strong>
                </label>
                <?php foreach (['hourly', 'daily'] as $key):
                    [$label, , , $limit] = BUSINESS_FIELDS[$key];
                    $savedAmount = number_format($rule[$key] / 100, 2, '.', '');
                    ?>
                <label class="pricing-field"><?= te($label) ?>
                    <span class="pricing-money">
                        <?= $priceIcon($key === 'hourly' ? 'coins' : 'calendar') ?>
                        <input name="<?= $key ?>" type="text" inputmode="decimal" required pattern="[0-9]{1,9}(\.[0-9]{1,2})?" maxlength="12"
                            value="<?= e($priceEdit($key, $savedAmount)) ?>" data-saved="<?= e($savedAmount) ?>" data-limit="<?= $limit ?>"
                            aria-describedby="price-error-<?= $key ?>">
                    </span>
                    <small id="price-error-<?= $key ?>" data-price-error="<?= $key ?>" hidden></small>
                </label>
                <?php endforeach; ?>
            </div>
            <p class="pricing-note"><?= te('Inactive rules use the applicable default rate.') ?></p>
        </section>
        <section class="business-surface pricing-preview" aria-labelledby="pricing-preview-title">
            <h2 id="pricing-preview-title"><span class="business-icon"><?= $priceIcon('bolt') ?></span><?= te('Live price preview') ?></h2>
            <p class="pricing-note"><?= te('Standard parking fees before discounts or holiday adjustments.') ?></p>
            <p data-preview-message role="status" <?= $priceActive ? 'hidden' : '' ?>><?= te('Inactive rules use the applicable default rate.') ?></p>
            <dl data-preview-rows <?= $priceActive ? '' : 'hidden' ?>>
                <?php foreach ($priceSamples as $hours => $sample): ?>
                    <div><dt><?= e(parking_duration_label((float)$hours)) ?></dt><dd data-preview-hour="<?= $hours ?>"><strong><?= e($sample['amount']) ?></strong><small <?= $sample['capped'] ? '' : 'hidden' ?>><?= te('Daily maximum applied') ?></small></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>
    <section class="business-surface" aria-labelledby="pricing-publish-title">
        <h2 id="pricing-publish-title"><span class="business-icon"><?= $priceIcon('calendar') ?></span><?= te('Review and publish') ?></h2>
        <div class="pricing-publish-fields">
            <label for="business-effective" class="pricing-field"><?= te('Effective from (MYT)') ?>
                <input type="datetime-local" id="business-effective" name="effective" data-single-date-time aria-describedby="business-effective-hint" value="<?= e($priceEdit('effective', '')) ?>">
                <small id="business-effective-hint"><?= te('Leave empty to apply after confirmation.') ?></small>
            </label>
            <label class="pricing-field"><?= te('Reason for change') ?>
                <textarea name="reason" maxlength="500" rows="2" required><?= e($priceEdit('reason', '')) ?></textarea>
                <small class="pricing-counter" data-price-counter hidden></small>
            </label>
        </div>
    </section>
    <section class="business-surface pricing-summary" aria-labelledby="pricing-summary-title">
        <h2 id="pricing-summary-title"><span class="business-icon"><?= $priceIcon('summary') ?></span><?= te('Change summary') ?></h2>
        <dl>
            <div><dt><?= te('Parking location') ?></dt><dd><?= e($pricingLocation) ?><?php if (!$scope): ?> · <?= e(t('{count} locations', ['count' => $affectedLocations])) ?><?php endif; ?></dd></div>
            <div><dt><?= te('Parking zone') ?></dt><dd><?= te($subjects[$subject]) ?></dd></div>
            <?php foreach (['hourly', 'daily'] as $key): ?>
            <div><dt><?= te(BUSINESS_FIELDS[$key][0]) ?></dt><dd><?= e(business_money($rule[$key])) ?> <span aria-hidden="true">→</span> <strong data-summary-price="<?= $key ?>"><?= e(business_money($rule[$key])) ?></strong></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php if (!$scope): ?><p class="pricing-note"><?= te('Updates the default for locations in this zone. Location-specific active rates still take precedence.') ?></p><?php endif; ?>
    </section>
    <div class="business-action-bar">
        <span data-pricing-dirty role="status" hidden></span>
        <button type="reset" class="btn-secondary" data-price-reset hidden><?= te('Reset') ?></button>
        <button type="submit"><?= te('Review changes') ?></button>
    </div>
</form>
<?php endif; ?>

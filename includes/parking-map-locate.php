<template data-map-locate-template>
  <button class="parking-map-locate" type="button"
          aria-label="<?= te('Use my location') ?>" title="<?= te('Use my location') ?>"
          aria-controls="<?= e($mapLocateControls) ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" aria-hidden="true" focusable="false">
      <circle cx="12" cy="12" r="7.5"/>
      <path d="M12 2v2.5m0 15V22M2 12h2.5m15 0H22"/>
      <circle cx="12" cy="12" r="2.5" fill="currentColor" stroke="none"/>
    </svg>
  </button>
</template>

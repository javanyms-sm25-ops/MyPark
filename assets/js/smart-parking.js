(() => {
  const form = document.querySelector('[data-smart-form]');
  if (!form) return;
  const translate = window.MyParkLocale?.text ?? (text => text);
  const locationButton = form.querySelector('[data-smart-location]');
  const status = form.querySelector('[data-smart-status]');
  const setSchedule = () => {
    const scheduled = form.elements.start_mode.value === 'scheduled';
    for (const field of form.querySelectorAll('[data-smart-schedule]')) {
      field.hidden = !scheduled;
      field.querySelector('input').required = scheduled;
    }
  };
  setSchedule();
  form.elements.start_mode.addEventListener('change', setSchedule);
  form.addEventListener('submit', () => {
    form.elements.favourites.value = (window.MyParkFavourites?.ids() ?? []).join(',');
  });
  form.elements.destination.addEventListener('change', () => {
    form.elements.latitude.value = '';
    form.elements.longitude.value = '';
    status.textContent = '';
  });
  if (!navigator.geolocation || !window.isSecureContext) return;
  locationButton.hidden = false;
  locationButton.addEventListener('click', () => {
    status.textContent = translate('Finding your location…');
    locationButton.disabled = true;
    navigator.geolocation.getCurrentPosition(({coords}) => {
      form.elements.destination.value = '';
      form.elements.latitude.value = coords.latitude.toFixed(3);
      form.elements.longitude.value = coords.longitude.toFixed(3);
      status.textContent = translate('Approximate location is ready. Select Compare parking to use it.');
      locationButton.disabled = false;
    }, () => {
      status.textContent = translate('Location is unavailable. You can select a destination instead.');
      locationButton.disabled = false;
    }, {timeout: 8000, maximumAge: 0});
  });
})();

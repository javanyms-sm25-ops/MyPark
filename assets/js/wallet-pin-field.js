(() => {
  const translate = window.MyParkLocale?.text ?? (message => message);

  function enhance(input) {
    if (input.parentElement.matches('.wallet-pin-boxes')) return;

    const wrapper = document.createElement('span');
    wrapper.className = 'wallet-pin-boxes';
    input.before(wrapper);
    wrapper.append(input);
    const slots = Array.from({ length: input.maxLength }, () => {
      const slot = document.createElement('span');
      slot.className = 'wallet-pin-box';
      slot.setAttribute('aria-hidden', 'true');
      wrapper.append(slot);
      return slot;
    });
    const hint = document.createElement('small');
    hint.className = 'wallet-pin-hint';
    hint.textContent = translate('Enter a 6-digit wallet PIN.');
    wrapper.after(hint);

    function render() {
      const length = input.value.length;
      const active = Math.min(input.selectionStart ?? length, slots.length - 1);
      slots.forEach((slot, index) => {
        slot.toggleAttribute('data-filled', index < length);
        slot.toggleAttribute('data-active', index === active);
      });
    }

    for (const event of ['input', 'change', 'focus', 'keyup', 'select']) {
      input.addEventListener(event, render);
    }
    input.addEventListener('click', event => {
      if (event.detail !== 1) return;
      const index = slots.findIndex(slot => event.clientX < slot.getBoundingClientRect().right);
      const position = index < 0 ? input.value.length : Math.min(index, input.value.length);
      input.setSelectionRange(position, position);
      render();
    });
    render();
  }

  function mount(root) {
    root.querySelectorAll('input[data-wallet-pin]').forEach(enhance);
  }

  mount(document);
  document.addEventListener('mypark:page-updated', event => mount(event.detail.root));
})();

(function () {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);

  const paymentDialog = document.getElementById('compound-payment');
  if (typeof paymentDialog?.showModal === 'function') {
    const message = document.getElementById('compound-payment-message');
    const pinInput = document.getElementById('compound-dialog-pin');
    const pay = paymentDialog.querySelector('button[type="submit"]');
    const cancel = paymentDialog.querySelector('[data-cancel-payment]');
    let paymentForm;

    function mountPayments(root) {
      root.querySelectorAll('[data-compound-payment]').forEach(form => {
        form.querySelector('[data-compound-pin]').hidden = true;
        form.elements.wallet_pin.disabled = true;
      });
    }
    mountPayments(document);
    document.addEventListener('mypark:page-updated', event => {
      if (paymentDialog.open) paymentDialog.close();
      mountPayments(event.detail.root);
    });
    document.addEventListener('submit', event => {
      const form = event.target;
      if (!form.matches('[data-compound-payment]')) return;
      event.preventDefault();
      if (paymentDialog.open) return;
      paymentForm = form;
      message.textContent = form.dataset.compoundPayment;
      paymentDialog.querySelector('.hint a').href = form.querySelector('[data-compound-pin] a').href;
      paymentDialog.showModal();
    });

    cancel.addEventListener('click', () => paymentDialog.close());
    paymentDialog.addEventListener('cancel', event => {
      if (pay.disabled) event.preventDefault();
    });
    paymentDialog.addEventListener('submit', (event) => {
      event.preventDefault();
      if (!paymentForm?.isConnected || pay.disabled) return;
      const pin = paymentForm.elements.wallet_pin;
      pin.value = pinInput.value;
      pin.disabled = false;
      pay.disabled = cancel.disabled = true;
      paymentForm.submit();
      pinInput.value = '';
    });
    paymentDialog.addEventListener('close', () => {
      if (paymentForm) {
        paymentForm.elements.wallet_pin.value = '';
        paymentForm.elements.wallet_pin.disabled = true;
      }
      pinInput.value = '';
      pay.disabled = cancel.disabled = false;
      paymentForm = null;
    });
    window.addEventListener('pageshow', event => {
      if (event.persisted && paymentDialog.open) paymentDialog.close();
    });
  }

  const dialog = document.getElementById('compound-camera');
  const video = dialog.querySelector('video');
  const cameraStatus = document.getElementById('compound-camera-status');
  let scan = null;

  function stop() {
    if (!scan) return;
    clearTimeout(scan.timer);
    scan.stream?.getTracks().forEach((track) => track.stop());
    video.srcObject = null;
    scan = null;
  }

  dialog.addEventListener('close', stop);
  window.addEventListener('pagehide', stop);

  async function detect(active, detector) {
    try {
      const codes = video.readyState >= 2 ? await detector.detect(video) : [];
      if (scan !== active || !dialog.open) return;

      const match = codes.find((code) => /^[a-z0-9][a-z0-9 -]{0,23}$/i.test(code.rawValue.trim()));
      if (match) {
        const form = document.getElementById('compound-lookup');
        const input = document.getElementById('compound-query');
        input.value = match.rawValue.trim();
        stop();
        dialog.close();
        form.requestSubmit();
        return;
      }

      if (codes.length) cameraStatus.textContent = translate('That barcode does not contain a compound number. Try again or enter the number manually.');
      active.timer = setTimeout(() => detect(active, detector), 200);
    } catch (_) {
      if (scan !== active) return;
      stop();
      cameraStatus.textContent = translate('Could not read the barcode. Close the camera and enter the number manually.');
    }
  }

  function mountScanner(root) {
    root.querySelector('#compound-scan').hidden = false;
  }
  mountScanner(document);
  document.addEventListener('mypark:page-updated', event => {
    if (dialog.open) dialog.close();
    stop();
    mountScanner(event.detail.root);
  });
  document.addEventListener('click', async function (event) {
    if (!event.target.closest('#compound-scan')) return;
    const input = document.getElementById('compound-query');
    const status = document.getElementById('compound-scan-status');
    if (typeof window.BarcodeDetector !== 'function' || !navigator.mediaDevices?.getUserMedia || !dialog.showModal) {
      status.textContent = translate('Camera scanning is unavailable here. Enter the compound number or plate above.');
      input.focus();
      return;
    }

    const active = {};
    stop();
    scan = active;
    status.textContent = '';
    cameraStatus.textContent = translate('Requesting camera access…');
    dialog.showModal();

    try {
      const formats = await window.BarcodeDetector.getSupportedFormats();
      if (scan !== active || !dialog.open) return;
      if (!formats.length) throw new Error('No barcode formats supported');
      const detector = new window.BarcodeDetector({ formats });
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
      if (scan !== active || !dialog.open) {
        stream.getTracks().forEach((track) => track.stop());
        return;
      }
      active.stream = stream;
      video.srcObject = stream;
      await video.play();
      if (scan !== active || !dialog.open) return;
      cameraStatus.textContent = translate('Hold the barcode inside the camera view.');
      detect(active, detector);
    } catch (_) {
      if (scan !== active) return;
      stop();
      cameraStatus.textContent = translate('Camera scanning is unavailable. Close the camera and enter the number manually.');
    }
  });
}());

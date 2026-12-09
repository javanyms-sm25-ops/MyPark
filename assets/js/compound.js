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

    function clearPin(input) {
      input.value = '';
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }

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
      window.MyParkPayment.submit(paymentForm, pay, { region: paymentDialog, controls: [cancel] })
        .catch(error => console.error('Compound payment submission failed.', error));
      clearPin(pinInput);
    });
    paymentDialog.addEventListener('close', () => {
      if (paymentForm) {
        clearPin(paymentForm.elements.wallet_pin);
        paymentForm.elements.wallet_pin.disabled = true;
      }
      clearPin(pinInput);
      pay.disabled = cancel.disabled = false;
      paymentForm = null;
    });
    window.addEventListener('pageshow', event => {
      if (event.persisted && paymentDialog.open) paymentDialog.close();
    });
  } else {
    document.addEventListener('submit', event => {
      const form = event.target;
      if (event.defaultPrevented || !form.matches('[data-compound-payment]')) return;
      event.preventDefault();
      window.MyParkPayment.submit(form, event.submitter ?? form.querySelector('button[type="submit"]'))
        .catch(error => console.error('Compound payment submission failed.', error));
    });
  }

  const dialog = document.getElementById('compound-camera');
  if (!dialog) return;

  const preview = dialog.querySelector('[data-compound-camera-preview]');
  const video = preview.querySelector('video');
  const cameraStatus = document.getElementById('compound-camera-status');
  const fallbackUrl = new URL('barcode/zxing-library-0.22.0.min.js', document.currentScript.src);
  let library;
  let scan = null;

  function stop() {
    if (!scan) return;
    clearTimeout(scan.timer);
    scan.stream?.getTracks().forEach((track) => track.stop());
    video.srcObject = null;
    preview.hidden = true;
    preview.removeAttribute('data-scanning');
    scan = null;
  }

  function closeCamera() {
    stop();
    if (dialog.open) dialog.close();
  }

  dialog.addEventListener('cancel', stop);
  dialog.addEventListener('close', () => {
    if (!dialog.open) stop();
  });
  window.addEventListener('pagehide', closeCamera);

  async function fallbackReader() {
    library ??= new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = fallbackUrl;
      script.onload = () => resolve(window.ZXing);
      script.onerror = () => {
        script.remove();
        reject(new Error('Barcode decoder could not be loaded.'));
      };
      document.head.append(script);
    }).catch(error => {
      library = null;
      throw error;
    });
    const zxing = await library;
    const reader = new zxing.BrowserMultiFormatReader();
    return () => {
      try {
        return [reader.decode(video).getText()];
      } catch (error) {
        if (error instanceof zxing.NotFoundException || error instanceof zxing.ChecksumException
          || error instanceof zxing.FormatException) return [];
        throw error;
      }
    };
  }

  async function barcodeReader() {
    let nativeDetector;
    if (typeof window.BarcodeDetector === 'function') {
      try {
        const formats = await window.BarcodeDetector.getSupportedFormats();
        if (formats.includes('code_128') && formats.includes('code_39')) {
          nativeDetector = new window.BarcodeDetector({ formats });
        }
      } catch {
        // The bundled decoder also works when the platform detector fails to initialize.
      }
    }

    let readFallback;
    return async () => {
      if (nativeDetector) {
        try {
          return (await nativeDetector.detect(video)).map(code => code.rawValue);
        } catch {
          nativeDetector = null;
        }
      }
      readFallback ??= await fallbackReader();
      if (!dialog.open || video.readyState < 2) return [];
      return readFallback();
    };
  }

  async function detect(active, readBarcodes) {
    try {
      const codes = video.readyState >= 2 ? await readBarcodes() : [];
      if (scan !== active || !dialog.open) return;

      const match = codes.map(code => code.trim()).find(code => /^[a-z0-9][a-z0-9 -]{0,23}$/i.test(code));
      if (match) {
        const form = document.getElementById('compound-lookup');
        const input = document.getElementById('compound-query');
        input.value = match;
        closeCamera();
        form.requestSubmit();
        return;
      }

      if (codes.length) cameraStatus.textContent = translate('That barcode does not contain a compound number. Try again or enter the number manually.');
      active.timer = setTimeout(() => detect(active, readBarcodes), 250);
    } catch (_) {
      if (scan !== active) return;
      stop();
      cameraStatus.textContent = translate('Could not read the barcode. Close the camera and enter the number manually.');
    }
  }

  function mountScanner(root) {
    const button = root.querySelector('#compound-scan');
    if (button) button.hidden = false;
  }
  mountScanner(document);
  document.addEventListener('mypark:page-updated', event => {
    closeCamera();
    mountScanner(event.detail.root);
  });
  document.addEventListener('click', async function (event) {
    if (!event.target.closest('#compound-scan') || dialog.open) return;
    const input = document.getElementById('compound-query');
    const status = document.getElementById('compound-scan-status');
    if (!navigator.mediaDevices?.getUserMedia || !dialog.showModal) {
      status.textContent = translate(window.isSecureContext
        ? 'Camera scanning is unavailable here. Enter the compound number or plate above.'
        : 'Camera access requires HTTPS or localhost. You can still enter the compound number or plate above.');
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
      const stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
        audio: false,
      });
      if (scan !== active || !dialog.open) {
        stream.getTracks().forEach((track) => track.stop());
        return;
      }
      active.stream = stream;
      stream.getVideoTracks().forEach(track => track.addEventListener('ended', () => {
        if (scan !== active) return;
        stop();
        cameraStatus.textContent = translate('Camera scanning is unavailable. Close the camera and enter the number manually.');
      }, { once: true }));
      video.srcObject = stream;
      preview.hidden = false;
      await video.play();
      const readBarcodes = await barcodeReader();
      if (scan !== active || !dialog.open) return;
      preview.setAttribute('data-scanning', '');
      cameraStatus.textContent = translate('Center the barcode inside the frame.');
      detect(active, readBarcodes);
    } catch (error) {
      if (scan !== active) return;
      stop();
      cameraStatus.textContent = translate(error.name === 'NotAllowedError'
        ? 'Camera access was denied. Allow it in your browser and try again, or enter the compound number manually.'
        : 'Camera scanning is unavailable. Close the camera and enter the number manually.');
    }
  });
}());

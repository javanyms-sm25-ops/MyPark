(() => {
  'use strict';
  const translate = window.MyParkLocale?.text ?? (message => message);
  const distribution = 'https://cdn.jsdelivr.net/npm/tesseract.js@6.0.1/dist/';
  let engine;

  function loadEngine() {
    engine ??= new Promise((resolve, reject) => {
      const script = document.createElement('script');
      const timer = setTimeout(() => {
        script.remove();
        reject(new Error('OCR download timed out'));
      }, 12000);
      script.src = distribution + 'tesseract.min.js';
      script.onload = () => {
        clearTimeout(timer);
        resolve(window.Tesseract);
      };
      script.onerror = () => {
        clearTimeout(timer);
        reject(new Error('OCR engine unavailable'));
      };
      document.head.append(script);
    }).catch(error => {
      engine = undefined;
      throw error;
    });
    return engine;
  }

  function readPlate(text) {
    const matches = text.toUpperCase().matchAll(/\b([A-Z]{1,4})[ \t\n-]*([0-9]{1,4})(?:[ \t-]*([A-Z])\b)?\b/g);
    const plates = new Set(Array.from(matches, match => match[1] + ' ' + match[2] + (match[3] ?? '')));
    return plates.size === 1 ? plates.values().next().value : '';
  }

  function attach(plate, feedback = null) {
    const actions = document.createElement('div');
    actions.className = 'staff-plate-scan';
    const button = document.createElement('button');
    button.className = 'staff-button staff-secondary staff-plate-scan__button';
    button.type = 'button';
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('width', '17');
    icon.setAttribute('height', '17');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '1.8');
    icon.setAttribute('stroke-linecap', 'round');
    icon.setAttribute('stroke-linejoin', 'round');
    icon.setAttribute('aria-hidden', 'true');
    icon.setAttribute('focusable', 'false');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', 'M4 8a2 2 0 0 1 2-2h2l1.4-2h5.2L16 6h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8Z');
    const lens = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
    lens.setAttribute('cx', '12');
    lens.setAttribute('cy', '12.5');
    lens.setAttribute('r', '3.2');
    icon.append(path, lens);
    const label = document.createElement('span');
    label.textContent = translate('Scan plate');
    button.append(icon, label);
    const status = feedback ?? document.createElement('small');
    actions.append(button);
    if (!feedback) {
      status.setAttribute('role', 'status');
      status.className = 'staff-help';
      actions.append(status);
    }
    plate.after(actions);

    button.addEventListener('click', async () => {
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        status.textContent = translate('Camera requires HTTPS or localhost. You can still enter the plate manually.');
        return;
      }

      const dialog = document.createElement('dialog');
      dialog.className = 'staff-dialog staff-plate-camera';
      dialog.setAttribute('aria-label', translate('Scan vehicle plate'));
      const header = document.createElement('div');
      header.className = 'staff-dialog-header';
      const title = document.createElement('h2');
      title.textContent = translate('Scan vehicle plate');
      const close = document.createElement('button');
      close.type = 'button';
      close.className = 'staff-button staff-secondary';
      close.textContent = translate('Close camera');
      header.append(title, close);
      const camera = document.createElement('div');
      camera.className = 'staff-plate-camera-view';
      const preview = document.createElement('video');
      preview.autoplay = true;
      preview.muted = true;
      preview.playsInline = true;
      preview.setAttribute('aria-label', translate('Live camera preview'));
      const guide = document.createElement('span');
      guide.className = 'staff-plate-camera-guide';
      guide.setAttribute('aria-hidden', 'true');
      camera.append(preview, guide);
      const progress = document.createElement('p');
      progress.className = 'staff-help';
      progress.setAttribute('role', 'status');
      progress.textContent = translate('Waiting for camera permission…');
      dialog.append(header, camera, progress);
      document.body.append(dialog);

      let stream;
      let worker;
      let timeout;
      let stopped = false;
      const original = plate.value;
      function stop(message = '', candidate = '') {
        if (stopped) return;
        stopped = true;
        clearTimeout(timeout);
        stream?.getTracks().forEach(track => track.stop());
        preview.srcObject = null;
        if (worker) void worker.terminate().catch(() => {});
        document.removeEventListener('visibilitychange', stopWhenHidden);
        window.removeEventListener('pagehide', stopOnExit);
        dialog.close();
        dialog.remove();
        button.disabled = false;
        if (!actions.isConnected) return;
        status.textContent = message;
        if (candidate && plate.value === original) {
          plate.value = candidate;
          plate.dispatchEvent(new Event('input', { bubbles: true }));
          plate.focus();
        } else {
          button.focus();
        }
      }
      const stopOnExit = () => stop();
      const stopWhenHidden = () => { if (document.hidden) stop(); };
      close.addEventListener('click', stopOnExit);
      dialog.addEventListener('cancel', event => {
        event.preventDefault();
        stop();
      });
      window.addEventListener('pagehide', stopOnExit);
      document.addEventListener('visibilitychange', stopWhenHidden);
      button.disabled = true;
      status.textContent = '';
      dialog.showModal();
      timeout = setTimeout(() => stop(translate('Scan timed out. Try again or enter the plate manually.')), 40000);

      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } },
          audio: false,
        });
        if (stopped) {
          stream.getTracks().forEach(track => track.stop());
          return;
        }
        stream.getVideoTracks().forEach(track => track.addEventListener('ended', () =>
          stop(translate('Camera disconnected. Try again or enter the plate manually.')), { once: true }));
        preview.srcObject = stream;
        await preview.play();
        if (stopped) return;
        progress.textContent = translate('Preparing scanner. Keep the plate inside the frame.');
        const tesseract = await loadEngine();
        if (stopped) return;
        worker = await tesseract.createWorker('eng', 1, {
          workerPath: distribution + 'worker.min.js',
          corePath: 'https://cdn.jsdelivr.net/npm/tesseract.js-core@6.0.0',
          langPath: 'https://cdn.jsdelivr.net/npm/@tesseract.js-data/eng@1.0.0/4.0.0_best_int',
        });
        if (stopped) {
          await worker.terminate();
          return;
        }
        await worker.setParameters({
          tessedit_pageseg_mode: tesseract.PSM.SPARSE_TEXT,
          tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 -',
        });
        const frame = document.createElement('canvas');
        const context = frame.getContext('2d');
        let previous = '';
        progress.textContent = translate('Align the full plate inside the frame and hold steady.');
        while (!stopped) {
          if (!actions.isConnected) { stop(); return; }
          const { videoWidth: width, videoHeight: height } = preview;
          if (width && height) {
            frame.width = 960;
            frame.height = Math.round(960 * (height * .38) / (width * .84));
            context.drawImage(preview, width * .08, height * .31, width * .84, height * .38,
              0, 0, frame.width, frame.height);
            const { data } = await worker.recognize(frame);
            if (stopped) return;
            const candidate = readPlate(data.text);
            if (candidate && candidate === previous) {
              stop(translate('Check the detected plate before continuing.'), candidate);
              return;
            }
            previous = candidate;
          }
          await new Promise(resolve => setTimeout(resolve, 500));
        }
      } catch (error) {
        stop(translate(error.name === 'NotAllowedError'
          ? 'Camera permission was denied. Allow camera access, or enter the plate manually.'
          : 'Camera or scanner unavailable. Try again or enter the plate manually.'));
      }
    });
  }

  window.MyParkPlateScanner = { attach };
  const lookup = document.getElementById('lookup-plate');
  if (lookup) attach(lookup, document.getElementById('lookup-scan-status'));
})();

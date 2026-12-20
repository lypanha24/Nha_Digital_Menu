(() => {
  const cards = [...document.querySelectorAll('.qr-card')];
  const qrBoxes = [...document.querySelectorAll('[data-qr-url]')];
  const printAll = document.querySelector('[data-print-all-qr]');

  function showQrError(title, message) {
    if (window.Swal) {
      Swal.fire({
        icon: 'error',
        titleText: title,
        text: message,
        confirmButtonText: window.staffT('យល់ព្រម'),
        buttonsStyling: false,
        customClass: { popup: 'sauber-confirm', confirmButton: 'btn btn-primary' }
      });
    } else {
      window.alert(message);
    }
  }

  qrBoxes.forEach(box => {
    try {
      new QRCode(box, {
        text: box.dataset.qrUrl,
        width: 320,
        height: 320,
        colorDark: '#111827',
        colorLight: '#ffffff'
      });
      box.dataset.qrReady = '1';
      const card = box.closest('.qr-card');
      card.querySelector('[data-print-qr]').disabled = false;
      const saveButton = card.querySelector('[data-save-qr]');
      const logo = card.querySelector('[data-qr-brand-icon]');
      const enableSave = () => { saveButton.disabled = false; };
      if (!logo || logo.complete) {
        enableSave();
      } else {
        // The local logo is drawn into the saved image once it finishes loading.
        logo.addEventListener('load', enableSave, { once: true });
        logo.addEventListener('error', enableSave, { once: true });
      }
    } catch (error) {
      console.error('Unable to generate table QR:', error);
      box.textContent = window.staffT('មិនអាចបង្កើត QR');
    }
  });

  function resetPrintSelection() {
    document.body.classList.remove('qr-print-single');
    cards.forEach(card => card.classList.remove('qr-print-target'));
  }

  function printCards(card = null) {
    const selected = card ? [card.querySelector('[data-qr-url]')] : qrBoxes;
    if (!selected.length || selected.some(box => box?.dataset.qrReady !== '1')) {
      showQrError(window.staffT('មិនអាចបោះពុម្ព QR Code'), window.staffT('មិនអាចបង្កើត QR Code បាន។ សូម Reload ទំព័រម្ដងទៀត។'));
      return;
    }

    resetPrintSelection();
    if (card) {
      document.body.classList.add('qr-print-single');
      card.classList.add('qr-print-target');
    }
    if (window.Swal?.isVisible()) Swal.close();
    window.print();
  }

  function wrapLabel(context, text, maxWidth) {
    const parts = typeof Intl.Segmenter === 'function'
      ? [...new Intl.Segmenter('km', { granularity: 'word' }).segment(text)].map(part => part.segment)
      : text.split(/(\s+)/);
    const lines = [];
    let line = '';
    for (const part of parts) {
      if (line && context.measureText(line + part).width > maxWidth) {
        lines.push(line.trim());
        line = part.trimStart();
      } else {
        line += part;
      }
    }
    if (line.trim()) lines.push(line.trim());
    return lines;
  }

  function saveQr(card) {
    const box = card.querySelector('[data-qr-url]');
    const source = box?.querySelector('canvas');
    if (box?.dataset.qrReady !== '1' || !source?.width || !source.height) {
      showQrError(window.staffT('មិនអាចរក្សាទុក QR Code'), window.staffT('សូម Reload ទំព័រហើយសាកល្បងម្ដងទៀត។'));
      return;
    }

    try {
      // Double each source pixel without smoothing and leave a generous
      // white quiet zone around the code so it can be scanned after export.
      const scale = 2;
      const qrWidth = source.width * scale;
      const qrHeight = source.height * scale;
      const margin = Math.ceil(Math.max(qrWidth, qrHeight) / 5);
      const output = document.createElement('canvas');
      output.width = qrWidth + 2 * margin;
      const context = output.getContext('2d');
      if (!context) throw new Error('Canvas export unavailable');

      const code = card.dataset.tableCode || 'table';
      const brand = card.querySelector('[data-qr-brand]')?.textContent.trim() || '';
      const logo = card.querySelector('[data-qr-brand-icon]');
      const tableName = card.querySelector('[data-qr-table-name]')?.textContent.trim() || '';
      const note = card.querySelector('[data-qr-note]')?.textContent.trim() || 'Scan to order';
      const fontFamily = '"Kantumruy Pro", "Khmer UI", "Noto Sans Khmer", "Plus Jakarta Sans", sans-serif';
      const maxLabelWidth = output.width - 96;
      context.font = '600 34px ' + fontFamily;
      const nameLines = wrapLabel(context, tableName, maxLabelWidth);
      const nameStart = 202;
      const lineHeight = 44;
      const headerHeight = nameStart + Math.max(0, nameLines.length - 1) * lineHeight + 30;
      const qrBlockHeight = qrHeight + 2 * margin;
      const footerHeight = 84;
      output.height = headerHeight + qrBlockHeight + footerHeight;

      // Resizing a canvas resets its drawing state. Keep all labels outside
      // the padded QR block so the code and its quiet zone are pixel-exact.
      context.fillStyle = '#ffffff';
      context.fillRect(0, 0, output.width, output.height);
      context.textAlign = 'center';
      context.textBaseline = 'middle';
      const center = output.width / 2;

      context.font = '600 30px ' + fontFamily;
      context.fillStyle = '#475569';
      if (logo?.complete && logo.naturalWidth && logo.naturalHeight) {
        const logoSize = 84;
        const gap = 16;
        const textWidth = Math.min(context.measureText(brand).width, maxLabelWidth - logoSize - gap);
        const start = center - (logoSize + gap + textWidth) / 2;
        const ratio = Math.min(logoSize / logo.naturalWidth, logoSize / logo.naturalHeight);
        const width = logo.naturalWidth * ratio;
        const height = logo.naturalHeight * ratio;
        context.imageSmoothingEnabled = true;
        context.drawImage(logo, start + (logoSize - width) / 2, 56 - height / 2, width, height);
        context.textAlign = 'left';
        context.fillText(brand, start + logoSize + gap, 56, textWidth);
        context.textAlign = 'center';
      } else {
        context.fillText(brand, center, 56, maxLabelWidth);
      }

      context.font = '800 66px ' + fontFamily;
      context.fillStyle = '#172033';
      context.fillText('TABLE ' + code, center, 144, maxLabelWidth);

      context.font = '600 34px ' + fontFamily;
      context.fillStyle = '#334155';
      nameLines.forEach((line, index) => {
        context.fillText(line, center, nameStart + index * lineHeight, maxLabelWidth);
      });

      context.imageSmoothingEnabled = false;
      context.drawImage(source, margin, headerHeight + margin, qrWidth, qrHeight);

      context.font = '600 28px ' + fontFamily;
      context.fillStyle = '#475569';
      context.fillText(note, center, headerHeight + qrBlockHeight + 36, maxLabelWidth);

      const png = output.toDataURL('image/png');
      if (!png.startsWith('data:image/png;base64,')) throw new Error('PNG export failed');
      const safeCode = code.replace(/[^A-Za-z0-9_-]/g, '_');
      const link = document.createElement('a');
      link.href = png;
      link.download = 'Sauber-QR-' + safeCode + '.png';
      document.body.appendChild(link);
      link.click();
      link.remove();

      if (window.Swal) {
        Swal.fire({
          toast: true,
          position: 'top-end',
          icon: 'success',
          titleText: window.staffT('បានចាប់ផ្ដើមទាញយក ') + link.download,
          showConfirmButton: false,
          showCloseButton: true,
          timer: 3000,
          timerProgressBar: true,
          customClass: {
            container: 'sauber-toast-container',
            popup: 'sauber-toast'
          }
        });
      }
    } catch (error) {
      console.error('Unable to save table QR:', error);
      showQrError(window.staffT('មិនអាចរក្សាទុក QR Code'), window.staffT('សូមសាកល្បងទាញយកម្ដងទៀត។'));
    }
  }

  if (printAll) {
    printAll.disabled = qrBoxes.length === 0;
    printAll.addEventListener('click', () => printCards());
  }
  cards.forEach(card => {
    card.querySelector('[data-print-qr]')?.addEventListener('click', () => printCards(card));
    card.querySelector('[data-save-qr]')?.addEventListener('click', () => saveQr(card));
  });

  window.addEventListener('afterprint', resetPrintSelection);
  window.matchMedia('print').addEventListener('change', event => {
    if (!event.matches) resetPrintSelection();
  });
})();

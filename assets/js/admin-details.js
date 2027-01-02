(() => {
  if (!document.querySelector('[data-row-detail], [data-detail-table]')) return;

  const dialog = document.createElement('dialog');
  dialog.id = 'row-detail-dialog';
  dialog.className = 'admin-modal detail-dialog no-print';
  dialog.setAttribute('aria-labelledby', 'row-detail-title');
  dialog.innerHTML = '<header class="admin-modal-header"><h2 id="row-detail-title" tabindex="-1" autofocus></h2>' +
    '<button type="button" class="btn-close modal-close" data-detail-close data-ui-icon="x" aria-label="Close"></button></header>' +
    '<div class="admin-modal-body detail-body"></div>' +
    '<div class="detail-dialog-footer"></div>';
  document.body.appendChild(dialog);
  const body = dialog.querySelector('.detail-body');
  const footer = dialog.querySelector('.detail-dialog-footer');
  dialog.querySelector('[data-detail-close]').setAttribute('aria-label', window.staffT('បិទ'));
  dialog.querySelector('[data-detail-close]').addEventListener('click', () => dialog.close());

  function node(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text != null) element.textContent = String(text);
    return element;
  }

  function safeImageUrl(value) {
    try {
      const url = new URL(value, window.location.href);
      if (['http:', 'https:'].includes(url.protocol)) return url.href;
    } catch {}
    return '';
  }

  function renderVisual(data, row) {
    let source = '';
    if (data.qr) {
      const canvas = row.querySelector('.qr-box canvas');
      if (canvas?.width) {
        source = canvas.toDataURL('image/png');
      }
    } else if (data.image) {
      source = safeImageUrl(data.image);
    }
    if (!source && !data.icon) return null;

    const visual = node('div', 'detail-visual' + (data.qr ? ' detail-visual-qr' : ''));
    if (source) {
      const image = node('img');
      image.alt = data.qr ? 'QR Code' : window.staffT('រូបភាពមុខទំនិញ');
      image.src = source;
      image.addEventListener('error', () => {
        visual.replaceChildren(node('span', 'detail-visual-placeholder', window.staffT('រូបភាពមិនមាន')));
      });
      visual.appendChild(image);
    } else {
      const icon = node('span', 'detail-emoji');
      const ns='http://www.w3.org/2000/svg', svg=document.createElementNS(ns,'svg'), use=document.createElementNS(ns,'use');
      svg.setAttribute('class','lucide-icon');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('fill','none');
      svg.setAttribute('stroke','currentColor');svg.setAttribute('stroke-width','1.8');svg.setAttribute('stroke-linecap','round');svg.setAttribute('stroke-linejoin','round');svg.setAttribute('aria-hidden','true');
      use.setAttribute('href','../assets/vendor/lucide/catalog.svg#'+data.icon);svg.append(use);icon.append(svg);visual.appendChild(icon);
    }
    return visual;
  }

  function renderFields(fields) {
    const grid = node('dl', 'detail-field-grid');
    fields.forEach(([label, value]) => {
      const field = node('div', 'detail-field');
      field.append(node('dt', '', label), node('dd', '', value == null || value === '' ? '—' : value));
      grid.appendChild(field);
    });
    return grid;
  }

  function renderItems(items) {
    const section = node('section', 'detail-section');
    section.appendChild(node('h3', 'detail-section-title', window.staffT('មុខទំនិញក្នុង Order')));
    if (!items.length) {
      section.appendChild(node('p', 'detail-empty', window.staffT('មិនមានមុខទំនិញ។')));
      return section;
    }
    const list = node('div', 'detail-order-items');
    items.forEach(item => {
      const row = node('div', 'detail-order-line');
      const info = node('div', 'detail-order-line-info');
      info.appendChild(node('strong', '', item.name));
      if (item.subtitle && item.subtitle !== item.name) {
        info.appendChild(node('span', 'detail-muted', item.subtitle));
      }
      info.appendChild(node('span', 'detail-muted', item.quantity + ' × ' + item.unit));
      if (item.options?.length) {
        const en = window.staffLanguage === 'en';
        info.appendChild(node('span', 'detail-muted', item.options.map(option => (en ? option.group_en || option.group_km : option.group_km || option.group_en) + ': ' + (en ? option.name_en || option.name_km : option.name_km || option.name_en)).join(' · ')));
      }
      if (item.note) info.appendChild(node('span', 'detail-order-note', item.note));
      row.append(info, node('strong', 'detail-order-subtotal', item.subtotal));
      list.appendChild(row);
    });
    section.appendChild(list);
    return section;
  }

  function renderFooter(row) {
    const close = node('button', 'btn btn-outline-secondary modal-secondary', window.staffT('បិទ'));
    close.type = 'button'; close.dataset.uiIcon='x';
    close.addEventListener('click', () => dialog.close());
    footer.replaceChildren(close);

    const edit = row.querySelector('.edit-link, .account-password-link');
    if (edit) {
      const anchor = node('a', 'btn btn-primary', edit.textContent.trim());
      anchor.href = edit.href; anchor.dataset.uiIcon='pencil';
      footer.appendChild(anchor);
    }

    // Use the original buttons so QR export, selection and print logic remain shared.
    [
      ['[data-print-qr]', 'Print QR', 'btn btn-outline-primary'],
      ['[data-save-qr]', 'Save QR', 'btn btn-primary']
    ].forEach(([selector, label, className]) => {
      const original = row.querySelector(selector);
      if (!original || original.disabled) return;
      const button = node('button', className, label);
      button.type = 'button'; button.dataset.uiIcon=selector==='[data-print-qr]'?'printer':'download';
      button.addEventListener('click', () => {
        dialog.close();
        original.click();
      });
      footer.appendChild(button);
    });
  }

  function openDetail(row) {
    if (dialog.open) return;
    let data;
    try {
      data = JSON.parse(row.dataset.rowDetail);
    } catch (error) {
      console.error('Invalid row detail:', error);
      return;
    }
    dialog.querySelector('#row-detail-title').textContent = data.heading || window.staffT('ព័ត៌មានលម្អិត');
    body.replaceChildren();

    const hero = node('div', 'detail-hero');
    const visual = renderVisual(data, row);
    if (visual) hero.appendChild(visual);
    const identity = node('div', 'detail-identity');
    identity.appendChild(node('h3', 'detail-name', data.title || '—'));
    if (data.subtitle && data.subtitle !== data.title) {
      identity.appendChild(node('p', 'detail-subtitle', data.subtitle));
    }
    if (data.badge) {
      const tone = ['success', 'danger', 'warning', 'info', 'neutral'].includes(data.tone) ? data.tone : 'neutral';
      identity.appendChild(node('span', 'detail-badge detail-badge--' + tone, data.badge));
    }
    hero.appendChild(identity);
    body.appendChild(hero);

    if (Array.isArray(data.fields) && data.fields.length) body.appendChild(renderFields(data.fields));
    if (Array.isArray(data.items)) body.appendChild(renderItems(data.items));
    if (Array.isArray(data.notes)) {
      data.notes.forEach(([label, text]) => {
        if (!text) return;
        const section = node('section', 'detail-section');
        section.append(node('h3', 'detail-section-title', label), node('p', 'detail-note', text));
        body.appendChild(section);
      });
    }
    renderFooter(row);

    row.querySelector('[data-row-open]')?.focus({ preventScroll: true });
    dialog.showModal();
    dialog.scrollTop = 0;
  }

  document.addEventListener('click', event => {
    const row = event.target.closest('[data-row-detail]');
    if (!row) return;
    const explicit = event.target.closest('[data-row-open]');
    if (!explicit && event.target.closest('a, button, input, select, textarea, label, form')) return;
    if (!explicit && window.getSelection()?.type === 'Range') return;
    openDetail(row);
  });
})();

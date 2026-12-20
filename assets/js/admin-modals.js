(() => {
  const editor = document.getElementById('admin-editor');

  function notify(message, kind = 'success') {
    if (!window.Swal || !message) return false;
    const target = editor?.open ? editor : document.body;
    Swal.fire({
      target,
      toast: true,
      position: 'top-end',
      icon: kind,
      titleText: message,
      showConfirmButton: false,
      showCloseButton: true,
      timer: kind === 'error' ? 6500 : 3200,
      timerProgressBar: true,
      customClass: {
        container: 'sauber-toast-container',
        popup: 'sauber-toast'
      },
      didOpen: popup => {
        popup.addEventListener('mouseenter', Swal.stopTimer);
        popup.addEventListener('mouseleave', Swal.resumeTimer);
      }
    });
    return true;
  }

  function openEditor() {
    if (!editor || editor.open) return;
    editor.showModal();
  }

  function closeEditor() {
    if (editor?.open && window.Swal?.isVisible() && editor.contains(Swal.getPopup())) Swal.close();
    if (!editor || editor.dataset.required === '1') return;
    if (editor.dataset.editing === '1') {
      window.location.assign(editor.dataset.resetUrl);
      return;
    }
    editor.querySelector("form")?.reset();
    editor.dispatchEvent(new Event("editor-reset"));
    editor.close();
  }

  // Native dialogs retarget backdrop events to the dialog itself. Verify
  // that both the press and click were outside its visible bounds, so
  // clicking a field or dragging content out of the form cannot dismiss it.
  let pressedBackdrop = null;

  function isBackdropEvent(event, dialog) {
    if (!(dialog instanceof HTMLDialogElement) || !dialog.open ||
        !dialog.classList.contains('admin-modal')) return false;
    const bounds = dialog.getBoundingClientRect();
    return event.clientX < bounds.left || event.clientX > bounds.right
      || event.clientY < bounds.top || event.clientY > bounds.bottom;
  }

  document.addEventListener('pointerdown', event => {
    pressedBackdrop = isBackdropEvent(event, event.target) ? event.target : null;
  });
  document.addEventListener('pointercancel', () => { pressedBackdrop = null; });

  document.addEventListener('click', event => {
    const dialog = event.target;
    const outside = pressedBackdrop === dialog && isBackdropEvent(event, dialog);
    pressedBackdrop = null;
    if (!outside) return;

    // Dismiss the nested confirmation first if one is open.
    if (window.Swal?.isVisible() && dialog.contains(Swal.getPopup()) &&
        !Swal.getPopup().classList.contains('swal2-toast')) {
      Swal.close();
      return;
    }
    if (dialog === editor) {
      closeEditor();
    } else {
      dialog.close();
    }
  });

  if (editor) {
    document.querySelectorAll('[data-modal-open]').forEach(link => {
      link.addEventListener('click', event => {
        if (editor.dataset.editing === '1') return;
        event.preventDefault();
        openEditor();
      });
    });
    editor.querySelectorAll('[data-modal-close]').forEach(button => {
      button.addEventListener('click', closeEditor);
    });
    editor.addEventListener('cancel', event => {
      event.preventDefault();
      closeEditor();
    });
    const drinkToggle = editor.querySelector('[data-drink-toggle]');
    const drinkFields = editor.querySelector('[data-drink-fields]');
    if (drinkToggle && drinkFields) {
      function syncDrinkFields() {
        drinkFields.hidden = !drinkToggle.checked;
        drinkFields.querySelectorAll('input').forEach(input => { input.disabled = !drinkToggle.checked; });
      }
      drinkToggle.addEventListener('change', syncDrinkFields);
      editor.addEventListener('editor-reset', syncDrinkFields);
      syncDrinkFields();
    }
    const preview = editor.querySelector('[data-image-preview]');
    const imageFile = editor.querySelector('[name="image_file"]');
    const imageUrl = editor.querySelector('[name="image_url"]');
    const dropzone = editor.querySelector('[data-image-dropzone]');
    if (preview && imageFile && imageUrl && dropzone) {
      const uploadTitle = dropzone.querySelector('[data-upload-title]');
      const uploadAction = dropzone.querySelector('[data-upload-action]');
      const uploadStatus = dropzone.querySelector('#image-upload-status');
      const uploadError = dropzone.querySelector('[data-upload-error]');
      const clearFile = dropzone.querySelector('[data-clear-file]');
      const removeImage = editor.querySelector('[name="remove_image"]');
      const acceptedTypes = ['image/jpeg', 'image/png', 'image/webp'];
      const defaultStatus = uploadStatus.textContent;
      let objectUrl = null;

      function showPlaceholder(message = window.staffT('រូបភាពមុខទំនិញ')) {
        const text = document.createElement('span');
        text.className = 'media-placeholder';
        text.textContent = message;
        preview.replaceChildren(text);
      }

      function displayImage(source) {
        if (!source) {
          showPlaceholder();
          return;
        }
        const image = document.createElement('img');
        image.alt = window.staffT('រូបភាពមុខទំនិញ');
        image.addEventListener('error', () => {
          if (preview.contains(image)) showPlaceholder(window.staffT('មិនអាចបង្ហាញរូបភាព'));
        });
        image.src = source;
        preview.replaceChildren(image);
      }

      function validateFile(file) {
        if (!file) return '';
        const validType = acceptedTypes.includes(file.type)
          || (!file.type && /\.(jpe?g|png|webp)$/i.test(file.name));
        if (!validType || file.size > 5 * 1024 * 1024 || file.size === 0) {
          return window.staffT('សូមជ្រើសរូប JPG, PNG ឬ WebP ដែលមានទំហំមិនលើស 5 MB។');
        }
        return '';
      }

      function updatePreview(event) {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
        const file = imageFile.files[0];
        const error = validateFile(file);

        imageFile.setCustomValidity(error);
        uploadError.textContent = error;
        uploadError.hidden = !error;
        if (error && (event?.target === imageFile || event?.type === 'drop')) {
          notify(error, 'error');
        }
        clearFile.hidden = !file;
        dropzone.classList.toggle('has-file', Boolean(file) && !error);
        dropzone.classList.toggle('has-error', Boolean(error));
        uploadTitle.textContent = file && !error ? window.staffT('បានជ្រើសរូបភាព') : window.staffT('ជ្រើសរូបភាព');
        uploadAction.textContent = file ? window.staffT('ប្ដូររូប') : 'Browse';
        uploadStatus.textContent = file
          ? file.name + ' · ' + (file.size >= 1024 * 1024
              ? (file.size / (1024 * 1024)).toFixed(2) + ' MB'
              : Math.max(1, Math.round(file.size / 1024)) + ' KB')
          : defaultStatus;

        if (file && !error) {
          objectUrl = URL.createObjectURL(file);
          displayImage(objectUrl);
          return;
        }
        let source = '';
        if (imageUrl.value.trim()) {
          try {
            const url = new URL(imageUrl.value);
            if (['http:', 'https:'].includes(url.protocol)) source = url.href;
          } catch {}
        } else if (!removeImage?.checked) {
          source = preview.dataset.savedLocal || '';
        }
        displayImage(source);
      }

      imageFile.addEventListener('change', updatePreview);
      imageUrl.addEventListener('change', updatePreview);
      removeImage?.addEventListener('change', updatePreview);
      clearFile.addEventListener('click', () => {
        imageFile.value = '';
        updatePreview();
        imageFile.focus();
      });
      ['dragenter', 'dragover'].forEach(type => {
        dropzone.addEventListener(type, event => {
          if (!event.dataTransfer?.types.includes('Files')) return;
          event.preventDefault();
          event.dataTransfer.dropEffect = 'copy';
          dropzone.classList.add('is-dragging');
        });
      });
      dropzone.addEventListener('dragleave', event => {
        if (!dropzone.contains(event.relatedTarget)) dropzone.classList.remove('is-dragging');
      });
      dropzone.addEventListener('drop', event => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
        const files = event.dataTransfer?.files;
        if (!files?.length) return;
        if (files.length !== 1) {
          uploadError.textContent = window.staffT('សូមជ្រើសរូបភាពមួយក្នុងមួយលើក។');
          uploadError.hidden = false;
          notify(uploadError.textContent, 'error');
          return;
        }
        imageFile.files = files;
        updatePreview(event);
      });
      editor.addEventListener('editor-reset', updatePreview);
      preview.querySelector('img')?.addEventListener('error', () => {
        if (!objectUrl) showPlaceholder(window.staffT('មិនអាចបង្ហាញរូបភាព'));
      });
    }
    if (editor.dataset.autoOpen === '1') openEditor();
  }

  let authorized = null;
  let confirming = false;

  document.querySelectorAll('form').forEach(form => {
    if (!form.dataset.confirm && !form.querySelector('[data-confirm-message]')) return;
    form.addEventListener('submit', async event => {
      if (authorized === form) {
        authorized = null;
        return;
      }
      const submitter = event.submitter;
      const message = submitter?.dataset.confirmMessage || form.dataset.confirm;
      if (!message) return;
      event.preventDefault();
      if (confirming) return;
      confirming = true;
      try {
        let confirmed;
        if (window.Swal) {
          const action = submitter?.name === 'action'
            ? submitter.value : form.querySelector('input[name="action"]')?.value || '';
          const destructive = action.startsWith('delete_') || action === 'disable';
          const result = await Swal.fire({
            target: editor?.open ? editor : document.body,
            icon: destructive ? 'warning' : 'question',
            titleText: window.staffT('បញ្ជាក់សកម្មភាព'),
            text: message,
            showCancelButton: true,
            allowOutsideClick: true,
            confirmButtonText: destructive ? window.staffT('បញ្ជាក់') : window.staffT('យល់ព្រម'),
            cancelButtonText: window.staffT('បោះបង់'),
            focusCancel: true,
            reverseButtons: true,
            buttonsStyling: false,
            heightAuto: false,
            backdrop: 'rgba(15, 23, 42, .52)',
            customClass: {
              container: 'sauber-confirm-container',
              popup: 'sauber-confirm',
              confirmButton: destructive ? 'btn btn-danger' : 'btn btn-primary',
              cancelButton: 'btn btn-outline-secondary'
            }
          });
          confirmed = result.isConfirmed;
        } else {
          confirmed = window.confirm(message);
        }
        if (!confirmed) return;
        authorized = form;
        form.requestSubmit(submitter || undefined);
      } finally {
        authorized = null;
        confirming = false;
      }
    });
  });

  // Keep server-side validation visible inside the editor after the toast expires.
  const notice = document.querySelector('[data-admin-notice]');
  if (notice) {
    const kind = notice.dataset.adminNotice === 'error' ? 'error' : 'success';
    const message = notice.textContent.trim();
    if (notify(message, kind)) {
      if (kind === 'success' || (editor?.open && !editor.contains(notice))) {
        notice.hidden = true;
      }
    }
  }
})();

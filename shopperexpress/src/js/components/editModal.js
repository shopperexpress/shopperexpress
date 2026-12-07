import EditModal from '../plugins/editModalPlugin';

const activeClass = 'show';
const loadingClass = 'loading';

// Edit modal init
export default function initEditModal() {
  document.querySelectorAll('.modal-edit').forEach((modal) => {
    // API mode: form id is api-edit-form — handled separately below.
    if (!modal.querySelector('#api-edit-form')) {
      new EditModal(modal);
    }
  });

  initApiModal();
  initConfirmDelete();
}

// API mode edit modal — save to Intice Nexus via wps_api_save_vehicle.
function initApiModal() {
  const apiModal = document.querySelector('#api-edit-form')?.closest('#editModal');

  if (!apiModal) return;

  const form = apiModal.querySelector('#api-edit-form');
  const errorAlert = apiModal.querySelector('.alert.bg-danger');
  const successAlert = apiModal.querySelector('.alert.bg-success');

  function hideAlerts() {
    errorAlert?.classList.remove(activeClass);
    successAlert?.classList.remove(activeClass);
  }

  function showAlert(alert, message) {
    const text = alert?.querySelector('strong');

    if (message && text) {
      text.textContent = message;
    }

    alert?.classList.add(activeClass);
  }

  onClick(apiModal, '[data-save]', (e) => {
    e.preventDefault();

    const formData = new FormData(form);

    formData.append('action', 'wps_api_save_vehicle');

    form.classList.add(loadingClass);
    hideAlerts();

    post(formData).then(
      (response) => {
        form.classList.remove(loadingClass);

        if (response.success) {
          showAlert(successAlert);
        } else {
          showAlert(errorAlert);
          console.error(response.data?.message || 'API save error');
        }
      },
      (error) => {
        form.classList.remove(loadingClass);
        showAlert(errorAlert);
        console.error('AJAX Error:', error);
      }
    );
  });

  onClick(apiModal, '.close-alert', (_event, button) => {
    button.closest('.alert')?.classList.remove(activeClass);
  });

  // Bootstrap 4 modal events are jQuery-only
  jQuery(apiModal).on('hidden.bs.modal', hideAlerts);

  // API mode: per-vehicle cache clear (same 'clear' action/handler as legacy mode).
  onClick(apiModal, '[data-clear]', (e, button) => {
    e.preventDefault();

    form.classList.add(loadingClass);
    hideAlerts();

    post(new URLSearchParams({ action: 'clear', post_type: button.dataset.clear })).then(
      (response) => {
        form.classList.remove(loadingClass);

        if (response.success) {
          showAlert(successAlert, response.data.message);
        } else {
          showAlert(errorAlert, response.data?.message || 'Clear cache error');
          console.error(response.data?.message || 'Clear cache error');
        }
      },
      (error) => {
        form.classList.remove(loadingClass);
        showAlert(errorAlert, 'Clear cache request failed.');
        console.error('AJAX Error:', error);
      }
    );
  });
}

// Confirm delete button handler
function initConfirmDelete() {
  const confirmButton = document.getElementById('confirmYes');

  confirmButton?.addEventListener('click', (e) => {
    e.preventDefault();

    const { vin, postId } = confirmButton.dataset;

    // API mode: trash the vehicle via Intice Nexus (soft-delete), keyed by VIN.
    if (vin) {
      const nonce = document.querySelector('#api-edit-form input[name="delete_nonce"]')?.value ?? '';

      post(new URLSearchParams({ action: 'wps_api_delete_vehicle', vin, nonce })).then(
        (response) => {
          if (response.success) {
            window.location.href = '/';
          } else {
            console.error('Error: ' + (response.data?.message || response.data));
          }
        },
        () => console.error('AJAX request failed')
      );

      return;
    }

    post(new URLSearchParams({ action: 'delete_listings', post_id: postId ?? '' })).then(
      (response) => {
        if (response.success) {
          window.location.href = '/';
        } else {
          console.error('Error: ' + response.data);
        }
      },
      () => console.error('AJAX request failed')
    );
  });
}

// POST to admin-ajax and resolve with parsed JSON; rejects on HTTP/network/parse errors
function post(body) {
  return fetch(window.ajax.admin, {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body,
  }).then((response) => {
    if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);

    return response.json();
  });
}

// Delegated click inside the holder
function onClick(holder, selector, handler) {
  holder.addEventListener('click', (e) => {
    const target = e.target.closest(selector);

    if (target && holder.contains(target)) {
      handler(e, target);
    }
  });
}

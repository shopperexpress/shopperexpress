const buttonSelector = '.api-favorite-button[data-postid]';
const activeClass = 'active';
const emptyIconClass = 'sf-icon-star-empty';
const fullIconClass = 'sf-icon-star-full';

function isApiMode() {
  return Boolean(window.ajax && window.ajax.api_mode);
}

function setIcon(button, isFav) {
  button.querySelectorAll('i').forEach((icon) => {
    icon.classList.toggle(emptyIconClass, !isFav);
    icon.classList.toggle(fullIconClass, isFav);
  });
}

function setState(button, isFav) {
  button.classList.toggle(activeClass, isFav);
  setIcon(button, isFav);
}

function post(data) {
  return fetch(window.ajax.admin, {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body: new URLSearchParams(data),
  }).then((response) => {
    if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);

    return response.json();
  });
}

// Toggle on click (delegated so it works after AJAX-injected content).
function onButtonClick(e) {
  const button = e.target.closest(buttonSelector);

  if (!button || !isApiMode()) return;

  e.preventDefault();
  e.stopImmediatePropagation();

  const vin = button.dataset.postid;

  if (!vin) return;

  const postType = button.dataset.posttype || 'listings';
  const isActive = button.classList.contains(activeClass);
  const newActive = !isActive;

  setState(button, newActive);

  post({
    action: 'wps_api_favorite_toggle',
    vin,
    post_type: postType,
    status: newActive ? 'active' : 'inactive',
  })
    .then((response) => {
      if (!response.success) {
        setState(button, isActive);

        return;
      }

      document.dispatchEvent(new Event('favorites-updated-single'));
    })
    .catch(() => setState(button, isActive));
}

// API-mode favorite buttons (VIN-based toggle via custom AJAX handler).
export default function initApiFavoriteButtons() {
  if (!isApiMode()) return;

  document.removeEventListener('click', onButtonClick);
  document.addEventListener('click', onButtonClick);

  // No buttons yet (Contact, Careers, 404, SRP before its cards render): skip the
  // request — the SRP and the favorites page call this again once cards are in.
  if (!document.querySelector(buttonSelector)) return;

  // Mark already-favorited buttons on page load.
  post({ action: 'wps_api_favorites_list' })
    .then((response) => {
      if (!response.success) return;

      const allFavs = response.data || {};

      document.querySelectorAll(buttonSelector).forEach((button) => {
        const vin = button.dataset.postid;
        const postType = button.dataset.posttype || 'listings';

        setState(button, (allFavs[postType] || []).includes(vin));
      });
    })
    .catch(() => {});
}

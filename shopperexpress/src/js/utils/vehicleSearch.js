/*
 * Shared inventory search over the "vehicles-feed" endpoint.
 * Used by the header search modal and the home page / footer search bar,
 * so both match the same way and the feed is fetched only once per page.
 */

export const DEFAULT_SEARCH_FIELDS = ['year', 'make', 'model', 'trim', 'drivetrain', 'body_style'];

// Home page / footer search bar and SRP keyword search: also VIN and stock number
export const INVENTORY_SEARCH_FIELDS = [...DEFAULT_SEARCH_FIELDS, 'vin', 'stock'];

const feedRequests = new Map();

/**
 * Loads the vehicles feed once per URL and shares the result between callers
 *
 * @param {string} url - Feed URL
 * @returns {Promise<Array>} - Vehicles that have both make and model
 */
export function loadVehiclesFeed(url = window.ajax?.vehicles_feed_rest) {
  if (!url) return Promise.reject(new Error('Vehicles feed URL is not set'));

  if (!feedRequests.has(url)) {
    const request = fetch(url)
      .then((response) => {
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }

        return response.json();
      })
      .then((data) => (data.vehicles ?? []).filter((item) => item.make && item.model));

    // Let a later caller retry after a failed request
    request.catch(() => feedRequests.delete(url));

    feedRequests.set(url, request);
  }

  return feedRequests.get(url);
}

/**
 * Removes hyphens so "crv" matches "CR-V"
 *
 * @param {string} value
 * @returns {string}
 */
export function normalizeToken(value) {
  return value.replace(/-/g, '');
}

/**
 * Checks that every word of the query is found in the given vehicle fields
 *
 * @param {Object} item - Vehicle from the feed
 * @param {string} query - Lowercased search query
 * @param {Array} fields - Vehicle fields to search in
 * @returns {boolean}
 */
export function matchesQuery(item, query, fields = DEFAULT_SEARCH_FIELDS) {
  const haystack = normalizeToken(fields.map((field) => String(item[field] ?? '').toLowerCase()).join(' '));
  const tokens = query
    .split(/\s+/)
    .filter(Boolean)
    .map((token) => normalizeToken(token));

  return tokens.every((token) => haystack.includes(token));
}

/**
 * Vehicle condition: "used" or "new".
 * Falls back to the VDP link for feeds cached before "condition" was added.
 *
 * @param {Object} item - Vehicle from the feed
 * @returns {string}
 */
export function getVehicleCondition(item) {
  const condition = item.condition || (/\/used-listings\//.test(item.link ?? '') ? 'used' : 'new');

  return condition === 'used' ? 'used' : 'new';
}

/**
 * Title shown in search results
 *
 * @param {Object} item - Vehicle from the feed
 * @returns {string}
 */
export function getVehicleTitle(item) {
  return [item.year, item.make, item.model, item.trim, item.drivetrain].filter(Boolean).join(' ');
}

/**
 * @param {string|number} price
 * @returns {string} - "$12,345" or empty string
 */
export function formatPrice(price) {
  const value = parseInt(price, 10);

  return Number.isNaN(value) ? '' : `$${value.toLocaleString('en-US')}`;
}

/**
 * Preloads images, resolving after each one loads, fails or times out
 *
 * @param {Array} urls
 * @param {number} timeout - Milliseconds to wait for each image
 * @returns {Promise}
 */
export function preloadImages(urls, timeout = 5000) {
  return Promise.allSettled(
    urls.filter(Boolean).map(
      (url) =>
        new Promise((resolve) => {
          const image = new Image();
          const timer = setTimeout(resolve, timeout);

          image.onload = image.onerror = () => {
            clearTimeout(timer);
            resolve();
          };
          image.src = url;
        })
    )
  );
}

/**
 * @param {Function} func
 * @param {number} delay
 * @param {Object} context - "this" for the call
 * @returns {Function}
 */
export function debounce(func, delay = 250, context = null) {
  let timer = null;

  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => func.apply(context, args), delay);
  };
}

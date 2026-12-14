import { INVENTORY_SEARCH_FIELDS, debounce, formatPrice, getVehicleCondition, getVehicleTitle, loadVehiclesFeed, matchesQuery } from '../utils/vehicleSearch';

/*
 * SearchBar module - home page / footer inventory search.
 * Same feed and matching as the header search modal, plus VIN and stock number.
 * Enter/GO opens the SRP with ?search=<query>: Used SRP when only used vehicles
 * match, New SRP otherwise; with no matches it stays and shows "No results found".
 */
export default class SearchBar {
  constructor(form, options = {}) {
    this.options = {
      searchFields: INVENTORY_SEARCH_FIELDS,
      maxItems: 8,
      searchingClass: 'searching',
      ...options,
    };

    if (!form) return;

    this.form = form;
    this.input = form.querySelector('input[type="search"]');
    this.drop = form.querySelector('[data-search-bar-drop]');

    if (!this.input || !this.drop) return;

    this.results = this.drop.querySelector('[data-search-bar-results]');
    this.empty = this.drop.querySelector('[data-search-bar-empty]');
    this.linksHolder = this.drop.querySelector('.search-buttons-holder');
    this.itemTemplate = form.querySelector('template[data-search-bar-item-template]');
    this.links = {
      new: this.drop.querySelector('[data-search-bar-link="new"]'),
      used: this.drop.querySelector('[data-search-bar-link="used"]'),
    };
    this.urls = {
      new: form.dataset.newUrl || form.action,
      used: form.dataset.usedUrl || form.dataset.newUrl || form.action,
    };
    this.renderToken = 0;
    this.isRedirecting = false;

    this.bindEvents();
  }

  bindEvents() {
    this.input.addEventListener('input', debounce(this.update, 200, this));

    this.input.addEventListener('focus', () => {
      if (this.getQuery()) {
        this.update();
      }
    });

    this.form.addEventListener('submit', (event) => {
      event.preventDefault();
      this.submit();
    });

    this.form.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        this.close();
      }
    });

    document.addEventListener('click', (event) => {
      if (!this.form.contains(event.target)) {
        this.close();
      }
    });

    // Coming back from the SRP via the back button restores this page from bfcache
    window.addEventListener('pageshow', () => {
      this.isRedirecting = false;
      this.form.classList.remove(this.options.searchingClass);
    });
  }

  getQuery() {
    return this.input.value.trim();
  }

  /**
   * @param {string} query
   * @returns {Promise<{matches: Array, counts: {new: number, used: number}}>}
   */
  async search(query) {
    const data = await loadVehiclesFeed();
    const normalizedQuery = query.toLowerCase();
    const matches = data.filter((item) => matchesQuery(item, normalizedQuery, this.options.searchFields));
    const counts = { new: 0, used: 0 };

    matches.forEach((item) => {
      counts[getVehicleCondition(item)]++;
    });

    return { matches, counts };
  }

  async update() {
    const query = this.getQuery();
    const token = ++this.renderToken;

    if (!query) {
      this.form.classList.remove(this.options.searchingClass);
      this.close();
      return;
    }

    this.form.classList.add(this.options.searchingClass);

    try {
      const result = await this.search(query);

      // A newer query started while the feed was loading - drop this stale render
      if (token !== this.renderToken) return;

      this.render(query, result);
    } catch (error) {
      console.error('SearchBar:', error);
    } finally {
      if (token === this.renderToken) {
        this.form.classList.remove(this.options.searchingClass);
      }
    }
  }

  async submit() {
    const query = this.getQuery();

    if (!query) {
      this.input.focus();
      return;
    }

    if (this.isRedirecting) return;

    let result = null;

    this.isRedirecting = true;
    this.form.classList.add(this.options.searchingClass);

    try {
      result = await this.search(query);
    } catch (error) {
      // Feed unavailable - still let the SRP run the search
      console.error('SearchBar:', error);
    }

    if (result && !result.counts.new && !result.counts.used) {
      this.isRedirecting = false;
      this.form.classList.remove(this.options.searchingClass);
      this.renderToken++;
      this.render(query, result);
      return;
    }

    const condition = result && result.counts.used && !result.counts.new ? 'used' : 'new';

    window.location.href = this.buildUrl(condition, query);
  }

  buildUrl(condition, query) {
    const url = new URL(this.urls[condition], window.location.origin);

    url.searchParams.set('search', query);

    return url.toString();
  }

  render(query, { matches, counts }) {
    Object.entries(this.links).forEach(([condition, link]) => {
      if (!link) return;

      link.hidden = counts[condition] === 0;
      link.href = this.buildUrl(condition, query);
      link.querySelector('[data-search-bar-query]').textContent = query;
      link.querySelector('[data-search-bar-count]').textContent = counts[condition];
    });

    if (this.linksHolder) {
      this.linksHolder.hidden = !counts.new && !counts.used;
    }

    if (this.results) {
      this.results.replaceChildren(...matches.slice(0, this.options.maxItems).map((item) => this.createItem(item)));
      this.results.hidden = matches.length === 0;
    }

    if (this.empty) {
      this.empty.hidden = matches.length > 0;
    }

    this.open();
  }

  createItem(item) {
    const title = getVehicleTitle(item);
    const element = this.itemTemplate.content.firstElementChild.cloneNode(true);
    const link = element.querySelector('a');
    const photo = element.querySelector('img');

    link.href = item.link || '#';
    element.querySelector('.search-bar-item-title').textContent = title;
    element.querySelector('.search-bar-item-price').textContent = formatPrice(item.price);

    if (item.photo) {
      photo.src = item.photo;
      photo.alt = title;
    } else {
      photo.remove();
    }

    return element;
  }

  open() {
    this.drop.hidden = false;
  }

  close() {
    this.drop.hidden = true;
  }
}

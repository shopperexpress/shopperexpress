import Handlebars from 'handlebars';
import { DEFAULT_SEARCH_FIELDS, debounce, formatPrice, getVehicleTitle, loadVehiclesFeed, matchesQuery, preloadImages } from '../utils/vehicleSearch';

/*
 * SearchModal module
 */
export default class SearchModal {
  constructor(holder, options = {}) {
    this.options = {
      modalSelector: '#searchModal',
      backdropSelector: '[data-search-modal-close]',
      inputSelector: '.search-modal__input',
      resultsSelector: '[data-search-modal-results]',
      emptySelector: '[data-search-modal-empty]',
      itemTemplateSelector: '#search-modal-item-template',
      viewAllTemplateSelector: '#search-modal-view-all-template',
      searchFields: DEFAULT_SEARCH_FIELDS,
      lockClass: 'search-modal-open',
      loadingClass: 'loading',
      activeClass: 'active',
      maxItems: 20,
      imageTimeout: 5000,
      ...options,
    };

    if (!holder) return;

    this.holder = holder;
    this.data = [];
    this.renderToken = 0;

    this.init();
  }

  init() {
    this.modal = document.querySelector(this.options.modalSelector);

    if (!this.modal) return;

    this.backdrop = this.modal.querySelector(this.options.backdropSelector);
    this.input = this.modal.querySelector(this.options.inputSelector);
    this.results = this.modal.querySelector(this.options.resultsSelector);
    this.empty = this.modal.querySelector(this.options.emptySelector);
    this.dataUrl = this.modal.dataset.searchUrl || window.ajax?.vehicles_feed_rest;
    this.itemTemplate = this.compileTemplate(this.options.itemTemplateSelector);
    this.viewAllTemplate = this.compileTemplate(this.options.viewAllTemplateSelector);

    this.bindEvents();
    this.loadData();
  }

  bindEvents() {
    this.holder.addEventListener('click', () => {
      this.toggleModal();
    });

    this.backdrop?.addEventListener('click', () => {
      this.closeModal();
    });

    this.input?.addEventListener('input', debounce(this.handleSearch, 250, this));

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        this.closeModal();
      }
    });
  }

  compileTemplate(selector) {
    const source = document.querySelector(selector);

    return source ? Handlebars.compile(source.innerHTML) : null;
  }

  async loadData() {
    if (!this.dataUrl) return;

    this.modal.classList.add(this.options.loadingClass);

    try {
      this.data = await loadVehiclesFeed(this.dataUrl);

      await this.showResults(this.data);
    } catch (error) {
      console.error('SearchModal:', error);
      this.modal.classList.remove(this.options.loadingClass);
    }
  }

  async showResults(items, query = '') {
    const visibleItems = items.slice(0, this.options.maxItems);
    const token = ++this.renderToken;

    this.modal.classList.add(this.options.loadingClass);

    await preloadImages(
      visibleItems.map((item) => item.photo),
      this.options.imageTimeout
    );

    // A newer search/load started while we were preloading - drop this stale render
    if (token !== this.renderToken) return;

    this.modal.classList.remove(this.options.loadingClass);
    this.renderResults(visibleItems, query);
  }

  renderResults(items, query = '') {
    if (!this.results || !this.itemTemplate) return;

    const viewAllHTML = query && this.viewAllTemplate ? this.viewAllTemplate({ query }) : '';

    this.results.innerHTML = viewAllHTML + items.map((item) => this.itemTemplate(this.buildItemData(item))).join('');
    this.results.hidden = false;

    if (this.empty) {
      this.results.appendChild(this.empty);
      this.empty.hidden = items.length > 0;
    }
  }

  handleSearch(event) {
    const query = event.target.value.trim().toLowerCase();

    if (!query) {
      this.showResults(this.data);
      return;
    }

    const filtered = this.data.filter((item) => matchesQuery(item, query, this.options.searchFields));

    this.showResults(filtered, query);
  }

  buildItemData(item) {
    return {
      link: item.link,
      photo: item.photo,
      title: getVehicleTitle(item),
      price: formatPrice(item.price),
    };
  }

  toggleModal() {
    if (this.modal.classList.contains(this.options.activeClass)) {
      this.closeModal();
    } else {
      this.openModal();
    }
  }

  openModal() {
    this.modal.classList.add(this.options.activeClass);
    this.modal.setAttribute('aria-hidden', 'false');
    this.holder.setAttribute('aria-expanded', 'true');
    document.body.classList.add(this.options.lockClass);
    this.input?.focus();
  }

  closeModal() {
    this.modal.classList.remove(this.options.activeClass);
    this.modal.setAttribute('aria-hidden', 'true');
    this.holder.setAttribute('aria-expanded', 'false');
    document.body.classList.remove(this.options.lockClass);
  }
}

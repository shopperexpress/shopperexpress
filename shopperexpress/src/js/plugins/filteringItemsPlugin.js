/*
 * FilteringItems module
 */
export default class FilteringItems {
  constructor(holder, options) {
    this.options = {
      items: '.item',
      filterItems: '[data-filter]',
      filterHolder: '.models-filter',
      activeClass: 'active',
      hiddenClass: 'hidden',
      noResultsClass: 'no-results',
      dropdownClass: 'dropdown-models',
      allFilter: 'all',
      delay: 10,
      ...options,
    };

    if (!holder) return;

    this.holder = holder;
    this.items = [];
    this.filterItems = [];
    this.filterParents = [];
    this.filterHolder = null;
    this.activeFilter = '';
    this.activeItems = [];

    this.init();
  }

  init() {
    this.items = Array.from(this.holder.querySelectorAll(this.options.items));
    this.filterHolder = this.holder.querySelector(this.options.filterHolder);
    this.filterItems = Array.from(this.holder.querySelectorAll(this.options.filterItems));
    this.filterParents = this.filterItems.map((item) => item.parentElement);

    this.bindEvents();
    this.makeCallback('onInit');
  }

  bindEvents() {
    this.filterItems.forEach((filterItem) => {
      filterItem.addEventListener('click', (e) => {
        e.preventDefault();

        if (!this.holder.classList.contains(this.options.dropdownClass)) {
          this.lockHolder();
        }

        setTimeout(() => {
          this.filterParents.forEach((parent) => parent.classList.remove(this.options.activeClass));
          filterItem.parentElement.classList.add(this.options.activeClass);

          this.activeFilter = filterItem.dataset.filter || '';
          this.filtrationItems();
        }, this.options.delay);
      });
    });
  }

  // Fix holder height while items are being re-rendered to avoid layout jumps
  lockHolder() {
    const styles = getComputedStyle(this.holder);
    const height = this.holder.offsetHeight + parseFloat(styles.marginTop) + parseFloat(styles.marginBottom);

    Object.assign(this.holder.style, {
      height: `${height}px`,
      overflow: 'hidden',
      position: 'relative',
    });
  }

  unlockHolder() {
    Object.assign(this.holder.style, {
      height: '',
      overflow: '',
      position: '',
    });
  }

  filtrationItems() {
    this.makeCallback('beforeFilter');

    this.items.forEach((item) => item.classList.add(this.options.hiddenClass));
    this.holder.classList.remove(this.options.noResultsClass);

    if (this.activeFilter !== this.options.allFilter) {
      const filterGroup = this.filterHolder?.dataset.filterGroup;
      const activeText = this.replaceStr(this.activeFilter);

      this.activeItems = this.items.filter((item) => {
        if (!filterGroup) return false;

        return Array.from(item.querySelectorAll(`.${filterGroup}`)).some((element) => this.replaceStr(element.textContent).includes(activeText));
      });
    } else {
      this.activeItems = this.items;
    }

    this.activeItems.forEach((item) => item.classList.remove(this.options.hiddenClass));

    this.makeCallback('onFilter');

    if (!this.activeItems.length) {
      this.holder.classList.add(this.options.noResultsClass);
    }

    this.unlockHolder();
  }

  replaceStr(str) {
    return str.trim().toLowerCase().replace(/ /g, '-').replace(/&/g, 'and').replace(/\//g, '-');
  }

  makeCallback(name) {
    if (typeof this.options[name] === 'function') {
      this.options[name].call(this, this);
    }
  }
}

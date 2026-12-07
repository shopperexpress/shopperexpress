/*
 * Burger Menu module
 */
export default class BurgerMenu {
  constructor(container, options) {
    this.options = {
      openerSelector: '.main-nav-opener',
      dropSelector: '.main-nav-drop',
      activeClass: 'nav-active',
      breakpoint: null,
      ...options,
    };

    this.container = container;
    this.focusableElements = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
    this.activated = false;
    this.onShow = new CustomEvent('onShow');
    this.onHide = new CustomEvent('onHide');

    this.init();
  }

  init() {
    this.container.API = this;
    this.openers = Array.from(document.querySelectorAll(this.options.openerSelector));
    this.opener = this.openers[0];
    this.drop = document.querySelector(this.options.dropSelector);

    if (!this.opener || !this.drop) return;

    if (!this.options.breakpoint) {
      this.activate();

      return;
    }

    const mediaQuery = window.matchMedia(`(min-width: ${this.options.breakpoint})`);

    mediaQuery.addEventListener('change', this.handleChange.bind(this));

    // Initial check
    this.handleChange(mediaQuery);
  }

  handleChange(e) {
    if (e.matches) {
      if (this.activated) this.destroy();
    } else {
      this.activate();
    }
  }

  activate() {
    if (this.activated) return;

    this.openers.forEach((opener) => {
      opener.setAttribute('aria-haspopup', 'true');
    });
    this.setExpanded(false);
    this.drop.setAttribute('z-index', '-1');

    this.attachEvents();
  }

  attachEvents() {
    this.activated = true;
    this.outsideClickHandler = this.outsideClick.bind(this);
    this.keyPressHandler = this.keyPress.bind(this);
    this.clickHandler = handleClick.bind(this);

    this.drop.querySelectorAll(this.focusableElements).forEach((item) => {
      item.setAttribute('tabindex', '-1');
    });

    this.openers.forEach((opener) => {
      opener.addEventListener('click', this.clickHandler);
    });

    function handleClick(e) {
      e.preventDefault();

      this.opener = e.currentTarget;

      if (this.isActive) {
        this.hideMenu();
      } else {
        this.showMenu();
      }
    }
  }

  showMenu() {
    this.container.classList.add(this.options.activeClass);
    this.isActive = true;
    this.setExpanded(true);
    this.drop.removeAttribute('z-index');

    this.drop.querySelectorAll(this.focusableElements).forEach((item) => {
      item.removeAttribute('tabindex');
    });

    document.addEventListener('click', this.outsideClickHandler);
    this.container.addEventListener('keydown', this.keyPressHandler);

    // trigger onShow event
    this.container.dispatchEvent(this.onShow);
  }

  hideMenu() {
    this.container.classList.remove(this.options.activeClass);
    this.isActive = false;
    this.setExpanded(false);
    this.drop.setAttribute('z-index', '-1');

    document.removeEventListener('click', this.outsideClickHandler);
    this.container.removeEventListener('keydown', this.keyPressHandler);

    this.drop.querySelectorAll(this.focusableElements).forEach((item) => {
      item.setAttribute('tabindex', '-1');
    });

    // trigger onHide event
    this.container.dispatchEvent(this.onHide);
  }

  setExpanded(isExpanded) {
    this.openers.forEach((opener) => {
      opener.setAttribute('aria-expanded', isExpanded);
    });
  }

  outsideClick(e) {
    if (!e.target.closest(this.options.openerSelector) && !e.target.closest(this.options.dropSelector)) {
      this.hideMenu();
    }
  }

  keyPress(e) {
    const focusableContent = this.drop.querySelectorAll(this.focusableElements);
    const firstFocusableElement = focusableContent[0];
    const lastFocusableElement = focusableContent[focusableContent.length - 1];
    let isTabPressed = e.key === 'Tab';

    if (e.key === 'Escape') {
      const curFocused = this.drop.querySelector('[aria-expanded="true"]');

      if (curFocused) return;

      this.hideMenu();
      document.removeEventListener('keydown', this.keyPressHandler);
    }

    if (!isTabPressed) return;

    if (e.shiftKey) {
      if (document.activeElement === firstFocusableElement) {
        this.opener.focus();
        e.preventDefault();
      } else if (this.openers.includes(document.activeElement)) {
        lastFocusableElement.focus();
        e.preventDefault();
      }
    } else {
      if (this.openers.includes(document.activeElement) && firstFocusableElement) {
        firstFocusableElement.focus();
        e.preventDefault();
      } else if (document.activeElement === lastFocusableElement) {
        this.opener.focus();
        e.preventDefault();
      }
    }
  }

  destroy() {
    this.isActive = '';
    this.container.classList.remove(this.options.activeClass);
    this.openers.forEach((opener) => {
      opener.removeAttribute('aria-haspopup');
      opener.removeAttribute('aria-expanded');
      opener.removeEventListener('click', this.clickHandler);
    });
    document.removeEventListener('click', this.outsideClickHandler);
    this.container.removeEventListener('keydown', this.keyPressHandler);
    this.drop.removeAttribute('z-index');

    this.drop.querySelectorAll(this.focusableElements).forEach((item) => {
      item.removeAttribute('tabindex');
    });

    this.container.API = '';
    this.activated = false;
  }
}

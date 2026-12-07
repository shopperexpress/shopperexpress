/*
 * Popup module
 */
export default class Popup {
  constructor(holder, options) {
    this.options = {
      popup: '.popup',
      btnOpen: '.opener',
      btnClose: '.close',
      activeClass: 'active-popup',
      hideOnClickOutside: true,
      outsideExclude: '',
      ...options,
    };

    this.holder = holder;

    this.init();
  }

  init() {
    this.holder.Popup = this;
    this.popup = this.holder.querySelector(this.options.popup);
    this.openers = Array.from(this.holder.querySelectorAll(this.options.btnOpen));
    this.opener = this.openers[0];
    this.btnCloses = Array.from(this.holder.querySelectorAll(this.options.btnClose));
    this.focusableElements = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
    this.isActive = false;

    if (!this.opener || !this.popup) return;

    this.openers.forEach((opener) => {
      opener.setAttribute('aria-haspopup', 'true');
    });
    this.setExpanded(false);

    this.attachEvents();
    this.makeCallback('onInit', this);
  }

  attachEvents() {
    this.outsideClickHandler = this.outsideClick.bind(this);
    this.keyPressHandler = this.keyPress.bind(this);
    this.clickHandler = handleClick.bind(this);

    this.toggleFocusable(false);

    this.openers.forEach((opener) => {
      opener.addEventListener('click', this.clickHandler);
    });

    this.btnCloses.forEach((btn) => {
      btn.addEventListener('click', this.clickHandler);
    });

    function handleClick(e) {
      e.preventDefault();

      if (this.openers.includes(e.currentTarget)) {
        this.opener = e.currentTarget;
      }

      if (this.isActive) {
        this.hidePopup();
      } else {
        this.showPopup();
      }
    }
  }

  showPopup() {
    this.holder.classList.add(this.options.activeClass);

    this.isActive = true;

    this.setExpanded(true);

    this.toggleFocusable(true);

    if (this.options.hideOnClickOutside) {
      document.addEventListener('click', this.outsideClickHandler);
    }

    this.holder.addEventListener('keydown', this.keyPressHandler);

    this.makeCallback('onShow', this);
  }

  hidePopup() {
    this.holder.classList.remove(this.options.activeClass);

    this.isActive = false;

    this.setExpanded(false);

    if (this.options.hideOnClickOutside) {
      document.removeEventListener('click', this.outsideClickHandler);
    }

    this.holder.removeEventListener('keydown', this.keyPressHandler);

    this.toggleFocusable(false);

    this.makeCallback('onHide', this);
  }

  outsideClick(e) {
    const { btnOpen, popup, outsideExclude } = this.options;

    if (e.target.closest(btnOpen) || e.target.closest(popup)) return;
    if (outsideExclude && e.target.closest(outsideExclude)) return;

    this.hidePopup();
  }

  setExpanded(isExpanded) {
    this.openers.forEach((opener) => {
      opener.setAttribute('aria-expanded', isExpanded);
    });
  }

  toggleFocusable(isEnabled) {
    this.popup.querySelectorAll(this.focusableElements).forEach((item) => {
      if (isEnabled) {
        item.removeAttribute('tabindex');
      } else {
        item.setAttribute('tabindex', '-1');
      }
    });
  }

  keyPress(e) {
    const focusableContent = this.popup.querySelectorAll(this.focusableElements);
    const firstFocusableElement = focusableContent[0];
    const lastFocusableElement = focusableContent[focusableContent.length - 1];
    let isTabPressed = e.key === 'Tab';

    if (e.key === 'Escape') {
      const curFocused = this.popup.querySelector('[aria-expanded="true"]');

      if (curFocused) return;

      this.hidePopup();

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

  makeCallback(callbackName, ...args) {
    if (typeof this.options[callbackName] === 'function') {
      this.options[callbackName].apply(this, args);
    }
  }

  destroy() {
    if (!this.opener || !this.popup) return;

    this.holder.classList.remove(this.options.activeClass);
    this.holder.removeEventListener('keydown', this.keyPressHandler);

    this.openers.forEach((opener) => {
      opener.removeEventListener('click', this.clickHandler);
      opener.removeAttribute('aria-haspopup');
      opener.removeAttribute('aria-expanded');
    });

    this.btnCloses.forEach((btn) => {
      btn.removeEventListener('click', this.clickHandler);
    });

    if (this.options.hideOnClickOutside) {
      document.removeEventListener('click', this.outsideClickHandler);
    }

    this.toggleFocusable(true);

    this.holder.Popup = '';
  }
}

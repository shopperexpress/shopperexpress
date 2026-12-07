import Popup from '../plugins/popupPlugin';
import '../utils/responsiveHelper';

// popups init
export default function initPopup() {
  const body = document.body;

  new Popup(body, {
    popup: '.ai-chat',
    btnOpen: '.ai-chat__opener',
    btnClose: '.ai-chat__close',
    activeClass: 'chat-active',
    hideOnClickOutside: false,
  });

  document.querySelectorAll('.help-holder').forEach((holder) => {
    new Popup(holder, {
      popup: '.popup',
      btnOpen: '.opener',
      activeClass: 'popup-active',
    });
  });

  document.querySelectorAll('.drop-models-popup').forEach((holder) => {
    new Popup(holder, {
      popup: '.dropdown-models',
      btnOpen: '.btn-models',
      activeClass: 'popup-active',
    });
  });

  document.querySelectorAll('.drop-schedule-popup').forEach((holder) => {
    new Popup(holder, {
      popup: '.dropdown-schedule',
      btnOpen: '.btn-schedule',
      btnClose: '.btn-se-close',
      activeClass: 'popup-active',
    });
  });

  let filterPopup = null;

  ResponsiveHelper.addRange({
    // below xl (1200px), where .filter-opener is visible (d-xl-none)
    '..1199': {
      on: function () {
        filterPopup = new Popup(body, {
          popup: '.aside',
          btnOpen: '.filter-opener',
          activeClass: 'filter-active',
          outsideExclude: '.modal-filter',
        });
      },
      off: function () {
        if (filterPopup) {
          filterPopup.destroy();
          filterPopup = null;
        }
      },
    },
  });
}

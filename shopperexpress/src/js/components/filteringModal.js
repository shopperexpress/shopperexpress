import '../utils/responsiveHelper';

// filtering modal init
export default function initFilteringModal() {
  const win = jQuery(window);
  const page = jQuery('body');
  const header = jQuery('#header');
  const introBlock = jQuery('.intro');
  const filterList = jQuery('.filter-list');
  const filterModal = jQuery('.modal-filter');
  const btnClose = filterModal.find('[data-bs-dismiss="modal"]:not(.btn-back)');
  const activeClass = 'filter-modal-active';
  const mileageActiveClass = 'filter-mileage-active';
  const tabActiveClass = 'active';
  const tabHiddenClass = 'js-tab-hidden';
  const tabs = filterModal.find('[data-id]');
  const tabLinks = filterList.find('a[data-tab]');

  // all tabs are hidden until a filter is chosen
  tabs.addClass(tabHiddenClass);

  tabLinks.on('click', function () {
    const link = jQuery(this);

    if (link.hasClass(tabActiveClass)) return;

    tabLinks.removeClass(tabActiveClass);
    link.addClass(tabActiveClass);

    tabs.removeClass(tabActiveClass).addClass(tabHiddenClass);
    tabs
      .filter(`[data-id="${link.attr('data-tab')}"]`)
      .removeClass(tabHiddenClass)
      .addClass(tabActiveClass);

    toggleMileageClass();
  });

  jQuery('[data-modal]').on('click', function (e) {
    e.preventDefault();
    resizeHandler();
    filterModal.modal('show');
  });

  function resizeHandler() {
    if (introBlock.length && getWindowWidth() >= 1200) {
      if (introBlock.offset().top + introBlock.outerHeight() >= win.scrollTop() + header.outerHeight()) {
        page.removeClass(activeClass);

        filterModal.css({
          marginTop: introBlock.outerHeight() + header.outerHeight() - win.scrollTop(),
        });

        filterModal.on('shown.bs.modal', function () {
          const modalBackDrop = jQuery('.modal-backdrop');

          modalBackDrop.css({
            top: introBlock.outerHeight() + header.outerHeight() - win.scrollTop(),
          });
        });
      } else {
        filterModal.css({
          marginTop: 0,
        });

        filterModal.on('shown.bs.modal', function () {
          const modalBackDrop = jQuery('.modal-backdrop');

          modalBackDrop.css({
            top: 0,
          });
        });

        page.addClass(activeClass);
      }
    } else {
      page.removeClass(activeClass);
    }

    if (!introBlock.length && getWindowWidth() >= 1200) {
      page.addClass(activeClass);
    }
  }

  resizeHandler();

  win.on('resize orientationchange', function () {
    resizeHandler();
  });

  ResponsiveHelper.addRange({
    '..991': {
      on: function () {
        btnClose.on('click.modal', function () {
          page.removeClass('filter-active');
        });
      },
    },
    '992..': {
      on: function () {
        btnClose.off('click.modal', function () {
          page.removeClass('filter-active');
        });
      },
    },
  });

  filterModal
    .on('shown.bs.modal', function () {
      const modal = jQuery('.modal-backdrop');

      if (modal.length) {
        modal.addClass('modal-filter-backdrop');
      }

      toggleMileageClass();
    })
    .on('hidden.bs.modal', function () {
      filterList.find('.active').removeClass('active');
    });

  function toggleMileageClass() {
    const hasActiveRange = filterModal.find('.modal-range-box').closest(`[data-id].${tabActiveClass}`).length > 0;

    filterModal.toggleClass(mileageActiveClass, hasActiveRange);
  }

  function getWindowWidth() {
    return typeof window.innerWidth === 'number' ? window.innerWidth : document.documentElement.clientWidth;
  }
}

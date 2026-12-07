import priorityNav from '../plugins/priorityNavPlugin';
import '../utils/responsiveHelper';

// Priority Navigation init
export default function initPriorityNav() {
  let originalNavHTML = null;

  const saveOriginalHTML = () => {
    const navHolder = jQuery('.nav-holder');

    if (navHolder.length && !originalNavHTML) {
      originalNavHTML = navHolder.prop('outerHTML');
    }
  };

  saveOriginalHTML();

  // Bootstrap collapse for the mobile menu
  const NS = '.mainNavCollapse';
  const getItems = () => jQuery('.main-navigation > li');

  const initCollapse = () => {
    getItems().each((index, item) => {
      const $item = jQuery(item);
      const $opener = $item.children('.drop-opener');
      const $slide = $item.children('.slide');

      if (!$opener.length || !$slide.length) return;

      const slideId = `main-nav-drop-${index}`;

      $slide.attr('id', slideId).addClass('collapse');

      $opener
        .attr({
          'data-bs-toggle': 'collapse',
          'data-bs-target': `#${slideId}`,
          role: 'button',
          'aria-controls': slideId,
          'aria-expanded': 'false',
        })
        .addClass('collapsed')
        .on(`keydown${NS}`, (e) => {
          if (e.key === ' ') {
            e.preventDefault();
            e.currentTarget.click();
          }
        });

      $item.on(`show.bs.collapse${NS}`, () => $item.addClass('active')).on(`hide.bs.collapse${NS}`, () => $item.removeClass('active'));
    });
  };

  const destroyCollapse = () => {
    getItems().each((index, item) => {
      const $item = jQuery(item);
      const $opener = $item.children('.drop-opener');
      const $slide = $item.children('.slide');

      // 'dispose' on an element without an instance would create one and toggle (open) it
      if ($slide.length && window.bootstrap?.Collapse?.getInstance($slide[0])) {
        $slide.collapse('dispose');
      }

      $item.off(NS).removeClass('active');
      $opener.off(NS).removeAttr('data-bs-toggle data-bs-target role aria-controls aria-expanded').removeClass('collapsed');
      $slide.removeAttr('id').removeClass('collapse show collapsing').css({ height: '', display: '' });
    });
  };

  ResponsiveHelper.addRange({
    '..991': {
      on: () => {
        const navHolder = jQuery('.nav-holder');

        if (navHolder.length && originalNavHTML) {
          navHolder.replaceWith(originalNavHTML);
        }

        initCollapse();
      },
    },
    '992..': {
      on: () => {
        destroyCollapse();

        priorityNav.init({
          mainNavWrapper: '.nav-holder',
          mainNav: 'ul.main-navigation',
          navDropdownLabel: 'More',
          breakPoint: 1,
        });

        jQuery('.nav-holder .priority-nav__dropdown').attr('id', 'menu');
      },
    },
  });
}

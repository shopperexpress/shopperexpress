import { Fancybox } from '@fancyapps/ui/dist/fancybox/';

const REVERSE_CLASS = 'reverse-image';
const BODY_REVERSE_CLASS = 'fancybox-has-reverse';
const ERROR_MESSAGE = 'The requested content cannot be loaded.<br />Please try again later.';

// Thin close button placed inside the content of the evo modal. The icon is a filled path,
// so the evo modal styles switch the button to fill (see components/modal-info).
export const closeSmallButtonTpl =
  '<button class="f-button" title="{{CLOSE}}" data-fancybox-close><svg viewBox="0 0 24 24"><path d="M13 12l5-5-1-1-5 5-5-5-1 1 5 5-5 5 1 1 5-5 5 5 1-1z"/></svg></button>';

// The popup mirrors the image the same way as its opener: a slide whose opener has `reverse-image` is flipped
function syncReverse(fancybox) {
  const isReverse = !!fancybox.getSlide()?.triggerEl?.classList.contains(REVERSE_CLASS);

  document.body.classList.toggle(BODY_REVERSE_CLASS, isReverse);
  fancybox.getContainer()?.classList.toggle(REVERSE_CLASS, isReverse);
}

// Options shared by every popup of the theme
export const fancyboxOptions = {
  placeFocusBack: false,
  l10n: {
    IMAGE_ERROR: ERROR_MESSAGE,
    IFRAME_ERROR: ERROR_MESSAGE,
  },
  Carousel: {
    Thumbs: {
      type: 'scrollable',
      showOnStart: false,
    },
    Toolbar: {
      display: {
        left: ['counter'],
        right: ['toggleFull', 'autoplay', 'thumbs', 'close'],
      },
    },
  },
  on: {
    // Iframes keep the proportions given by data-width / data-height
    initSlides: (fancybox, slides) => {
      slides.forEach((slide) => {
        if (slide.type === 'iframe' && slide.width && slide.height && !slide.aspectRatio) {
          slide.aspectRatio = `${slide.width}/${slide.height}`;
        }
      });
    },
    'Carousel.ready Carousel.change': syncReverse,
    destroy: () => document.body.classList.remove(BODY_REVERSE_CLASS),
  },
};

// lightbox init
export default function initFancybox() {
  Fancybox.bind('a.lightbox:not(.btn-spin), [data-fancybox]:not(.btn-spin)', fancyboxOptions);
}

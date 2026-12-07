// initialize sticky class
export default function initStickyClass() {
  const page = document.body;
  const searchPanel = page.querySelector('.sticky-wrap-sticky-panel');
  const activeClass = 'sticky-search';
  const fixedClass = 'fixed-position';

  function scrollHandler() {
    page.classList.toggle(activeClass, Boolean(searchPanel?.classList.contains(fixedClass)));
  }

  scrollHandler();

  ['load', 'resize', 'orientationchange', 'scroll'].forEach((eventName) => {
    window.addEventListener(eventName, scrollHandler, { passive: true });
  });
}

import * as bootstrap from 'bootstrap';
import Handlebars from 'handlebars';
import 'slick-carousel';

import initAddCssVariables from './components/addCssVariables';
import initAjaxForm from './components/ajaxForm';
import initAnchors from './components/anchors';
import initApiFavoriteButtons from './components/apiFavoriteButtons';
import initBurgerMenu from './components/burgerMenu';
import initChat from './components/chat';
import initCheckedClasses from './components/checkedClasses';
import initConfirmDeleteModal from './components/confirmDeleteModal';
import initCookieModal from './components/cookieModal';
import initCountdowns from './components/countdown';
import initCopyToClipboard from './components/copyToClipboard';
import { initCustomRanges } from './components/customRanges';
import initCustomScrollbars from './components/customScrollbars';
import { initCustomSelects } from './components/customSelects';
import initEditModal from './components/editModal';
import initFancybox from './components/fancybox';
import initFavoriteButtonSync from './components/favoriteButtonSync';
import initFieldsSwitcher from './components/fieldsSwitcher';
import initFiltering from './components/filteringItems';
import initFilteringModal from './components/filteringModal';
import initHideInfoButton from './components/hideInfoButton';
import initIncentiveOfferSrpModal from './components/incentiveOfferSrpModal';
import initInticeToolGuard from './components/inticeToolGuard';
import initOfferForm from './components/offerForm';
import initOpenPdfInNewTab from './components/openPdfInNewTab';
import initPaymentInfo from './components/paymentInfo';
import initPopup from './components/popup';
import initPriorityNav from './components/priorityNav';
import initProductsFiltration from './components/productsFiltration';
import initRegistration from './components/registration';
import initSearchForms from './components/searchForms';
import initSearchModal from './components/searchModal';
import initShopByPayment from './components/shopByPayment';
import initSlickCarousel from './components/slick';
import initSpinPopup from './components/spinPopup';
import initStickyClass from './components/stickyClass';
import initStickyScrollBlock from './components/stickyScrollBlock';
import initStickySummary from './components/stickySummary';
import initStretchIframe from './components/stretchIframe';
import initSwitchLogos from './components/switchLogos';
import initTaxModal from './components/taxModal';
import initTooltip from './components/tooltip';
import initUnlockSavings from './components/unlockSavings';
import initUpdateFavorite from './components/updateFavorite';
import updateJourneyField from './components/updateJourneyField';
import initVideo from './components/video';
import { ButtonLocker } from './plugins/buttonLockerPlugin';

window.bootstrap = bootstrap;
window.Handlebars = Handlebars;

document.addEventListener('DOMContentLoaded', function () {
  // wp_localize_script() stringifies scalars, so the flag arrives as '1'/'0'.
  if (!window.ajax || String(window.ajax.intice_guard_enabled) !== '0') {
    initInticeToolGuard();
  }
  initSwitchLogos();
  initOpenPdfInNewTab();
  initCustomSelects();
  initCustomScrollbars();
  initCustomRanges();
  initProductsFiltration();
  initVideo();
  initFiltering();
  initSlickCarousel();
  initStickyScrollBlock();
  initFancybox();
  initBurgerMenu();
  initPopup();
  initFieldsSwitcher();
  initOfferForm();
  initRegistration();
  initCheckedClasses();
  initAnchors();
  initSearchForms();
  initStickyClass();
  initShopByPayment();
  initFilteringModal();
  initTooltip();
  initAjaxForm();
  initCopyToClipboard();
  initUpdateFavorite();
  initApiFavoriteButtons();
  initIncentiveOfferSrpModal();
  initFavoriteButtonSync();
  initUnlockSavings();
  initTaxModal();
  initSpinPopup();
  initPriorityNav();
  initStretchIframe();
  initHideInfoButton();
  initEditModal();
  initConfirmDeleteModal();
  initSearchModal();
  initAddCssVariables();
  initChat();
  initPaymentInfo();
  ButtonLocker.init('[data-clear]', 60000);
});

// "Page ready" = window.load OR the reveal timeout from Operation Center →
// Third-Party Scripts, whichever comes first. window.sePageReady comes from the
// inline bootstrap printed by Script_Manager (it also sets body.page-loaded,
// which un-hides inventory cards, so a hung third-party server can't keep them
// behind the loader). Fall back to plain `load` if the bootstrap is missing.
function onPageReady() {
  document.body.classList.add('page-loaded');

  initCookieModal();
  initCountdowns();
  updateJourneyField();
  initStickySummary();
}

// The reveal timeout can fire before this deferred bundle has even run (a
// render-blocking script held up parsing), so keep the old guarantee that the
// page-ready inits run after the DOMContentLoaded inits above. A separate
// listener, so an exception in one init above can't block the page-ready ones.
let domInitDone = false;
const afterDomInit = [];

document.addEventListener('DOMContentLoaded', function () {
  domInitDone = true;
  afterDomInit.splice(0).forEach((fn) => fn());
});

function whenDomInitDone(fn) {
  if (domInitDone) {
    fn();
  } else {
    afterDomInit.push(fn);
  }
}

if (typeof window.sePageReady === 'function') {
  window.sePageReady(() => whenDomInitDone(onPageReady));
} else {
  window.addEventListener('load', () => whenDomInitDone(onPageReady));
}

import SpinPopup from '../plugins/spinPopupPlugin';

export default function initSpinPopup() {
  document.querySelectorAll('a.btn-spin[data-fancybox]').forEach((element) => {
    new SpinPopup(element);
  });
}

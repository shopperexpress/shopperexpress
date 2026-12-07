export default function initPaymentInfo() {
  // Fancybox triggers are skipped: it ignores clicks that were already default-prevented and cancels the navigation itself
  document.querySelectorAll('.payment-info .btn.btn-primary:not([data-fancybox])').forEach((button) => {
    button.addEventListener('click', (e) => e.preventDefault());
  });

  removeEmptyItems();
}

// Remove payment items that have only a text holder (no price, button or unlock link)
function removeEmptyItems() {
  document.querySelectorAll('#block-1 .payment-info').forEach((holder) => {
    holder.querySelectorAll(':scope > li').forEach((item) => {
      const textHolder = item.querySelector('.text-holder');

      if (!textHolder) return;

      const hasSiblings = Array.from(textHolder.parentElement.children).some((child) => child !== textHolder);

      if (!hasSiblings) {
        item.remove();
      }
    });
  });
}

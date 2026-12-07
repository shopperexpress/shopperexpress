import { getRangeValues } from './customRanges';

// Shop by payment widget: shows the selected payment range in the text field
export default function initShopByPayment() {
  document.querySelectorAll('.se-sbp-widget__range').forEach((holder) => {
    const field = holder.querySelector('[type="range"]');
    const valueField = holder.querySelector('.se-sbp-widget__range-input');

    if (!field || !valueField) return;

    const currency = field.dataset.currency;
    const rangeValue = Number(field.dataset.rangeValue);

    field.addEventListener('input', onChange);

    onChange();

    function onChange() {
      const values = getRangeValues(field);

      valueField.value = currency + formatToMoney(+values[0]) + '-' + currency + formatToMoney(+values[0] + rangeValue);
    }
  });

  function formatToMoney(number) {
    return number.toLocaleString('en-US');
  }
}

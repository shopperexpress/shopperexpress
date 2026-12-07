// checked classes when element active
export default function initFieldsSwitcher() {
  const checkedClass = 'input-checked';

  document.querySelectorAll('.form-offer').forEach((holder) => {
    const buttons = holder.querySelectorAll('[data-name]');
    const fields = holder.querySelectorAll('[data-field]');

    function refreshState(button) {
      fields.forEach((field) => {
        field.style.display = 'none';

        if ('value' in field) {
          field.value = '';
        }
      });

      buttons.forEach((item) => item.parentElement.classList.remove(checkedClass));

      holder.querySelectorAll(`[data-field="${button.dataset.name}"]`).forEach((field) => {
        field.style.display = '';
      });

      button.parentElement.classList.add(checkedClass);
    }

    buttons.forEach((button) => {
      if (button.checked) {
        refreshState(button);
      }

      button.addEventListener('click', () => refreshState(button));
    });
  });
}

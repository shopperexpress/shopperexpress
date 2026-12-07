// checked classes when element active
export default function initCheckedClasses() {
  const checkedClass = 'input-checked';
  const parentCheckedClass = 'input-checked-parent';
  const pairs = [];

  // refresh classes
  function refreshState(input, label) {
    const isChecked = input.checked;

    input.parentElement.classList.toggle(parentCheckedClass, isChecked);
    label.classList.toggle(checkedClass, isChecked);
  }

  document.querySelectorAll('label[for]').forEach((label) => {
    const input = document.getElementById(label.htmlFor);

    if (!input) return;

    pairs.push({ input, label });

    // click handler
    ['click', 'change'].forEach((eventName) => {
      input.addEventListener(eventName, () => {
        if (input.type === 'radio') {
          pairs.forEach((pair) => refreshState(pair.input, pair.label));
        } else {
          refreshState(input, label);
        }
      });
    });

    refreshState(input, label);
  });
}

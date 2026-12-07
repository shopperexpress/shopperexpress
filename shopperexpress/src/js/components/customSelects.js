import TomSelect from 'tom-select';

const DROP_CLASS_SUFFIX = '-drop';
const INLINE_DROP_SELECTORS = ['[data-drop-inline]', 'select.sort'];

const hasPlaceholderOption = (select) => !!select.querySelector('option[value=""][disabled]');
const getDropClasses = (select) => Array.from(select.classList, (className) => `${className}${DROP_CLASS_SUFFIX}`);

let isResetBound = false;

export function initCustomSelects(context = document) {
  bindFormReset();

  context.querySelectorAll('select:not(.eco-widget__form select):not(.choices select):not([data-choice]):not(.choicesjs-select)').forEach((select) => {
    if (select.tomselect) return;

    const dropClasses = getDropClasses(select);

    new TomSelect(select, {
      allowEmptyOption: !hasPlaceholderOption(select),
      dropdownParent: select.matches(INLINE_DROP_SELECTORS.join(',')) ? null : 'body',
      maxOptions: null,
      controlInput: select.multiple ? undefined : null,
      onInitialize() {
        this.dropdown.classList.add(...dropClasses);
      },
    });
  });
}

export function refreshCustomSelect(select) {
  const element = select?.jquery ? select[0] : select;

  if (element?.tomselect) {
    element.tomselect.setValue(
      Array.from(element.selectedOptions, (option) => option.value),
      true
    );
  }
}

function bindFormReset() {
  if (isResetBound) return;

  isResetBound = true;

  document.addEventListener('reset', (event) => {
    setTimeout(() => event.target.querySelectorAll?.('select').forEach(refreshCustomSelect), 0);
  });
}

import noUiSlider from 'nouislider';

const SELECTOR = 'input[type="range"]';
const sliders = new WeakMap();

const unwrap = (field) => (field?.jquery ? field[0] : field);
const getSlider = (field) => sliders.get(field).firstElementChild.noUiSlider;

// Slider shows values as plain numbers (noUiSlider formats with 2 decimals by default)
const format = {
  to: (value) => String(Math.round(value * 100) / 100),
  from: (value) => parseFloat(value),
};

function getConfig(field) {
  const min = parseFloat(field.getAttribute('min'));
  const max = parseFloat(field.getAttribute('max'));
  const isMultiple = field.hasAttribute('multiple');
  const values = (isMultiple ? field.getAttribute('value').split(',') : [field.value]).map((value) => parseFloat(value) || 0);
  let connect = false;

  if (isMultiple && values.length > 1) {
    connect = true;
  } else if (field.dataset.range === 'min') {
    connect = [true, false];
  }

  return {
    start: values,
    connect,
    animate: false,
    step: parseFloat(field.getAttribute('step')) || 1,
    range: {
      min: isNaN(min) ? 0 : min,
      max: isNaN(max) ? 100 : max,
    },
    format,
    tooltips: field.hasAttribute('show-tooltip') ? values.map(() => format) : false,
  };
}

// Keep the native input in sync with the slider
function syncNative(field, slider) {
  const values = [].concat(slider.get());

  field.value = values[values.length - 1];
}

function createRange(field) {
  if (sliders.has(field)) return;

  const holder = document.createElement('div');
  const element = document.createElement('div');

  holder.className = 'range-slider';
  holder.append(element);
  field.before(holder);
  field.hidden = true;

  noUiSlider.create(element, getConfig(field));

  const slider = element.noUiSlider;

  if (field.disabled) {
    element.setAttribute('disabled', true);
  }

  // "input" while dragging, "change" when user has finished (the same events as the native range input)
  slider.on('slide', () => {
    syncNative(field, slider);
    field.dispatchEvent(new Event('input', { bubbles: true }));
  });

  slider.on('change', () => {
    syncNative(field, slider);
    field.dispatchEvent(new Event('change', { bubbles: true }));
  });

  sliders.set(field, holder);
}

// Initialize slider on every not yet initialized range input inside the context
export function initCustomRanges(context = document) {
  context.querySelectorAll(SELECTOR).forEach(createRange);
}

// Current values of the range as an array of strings: ["min", "max"] or ["value"]
export function getRangeValues(field) {
  return [].concat(getSlider(unwrap(field)).get());
}

// Move handles to the given values without firing events
export function setRangeValues(field, values) {
  const element = unwrap(field);
  const slider = getSlider(element);

  slider.set(
    values.map((value) => parseFloat(value) || 0),
    false
  );
  syncNative(element, slider);
}

// Recreate the slider from the current attributes of the input (min, max, value, step)
export function rebuildRange(field) {
  const element = unwrap(field);
  const holder = sliders.get(element);

  if (holder) {
    getSlider(element).destroy();
    holder.remove();
    sliders.delete(element);
    element.hidden = false;
  }

  createRange(element);
}

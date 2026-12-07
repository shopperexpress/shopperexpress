import FilteringItems from '../plugins/filteringItemsPlugin';

export default function initFiltering() {
  document.querySelectorAll('.dropdown-models').forEach((holder) => {
    new FilteringItems(holder, {
      items: '.slide, .drop-model-list > li',
      filterHolder: '.drop-model-slider',
      filterItems: 'a[data-filter]',
    });
  });
}

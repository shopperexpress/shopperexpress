import SearchBar from '../plugins/searchBarPlugin';

// Home page / footer inventory search (template-parts/search-form.php)
export default function initSearchForms() {
  document.querySelectorAll('.js-search-bar .search-bar-form').forEach((form) => {
    new SearchBar(form);
  });
}

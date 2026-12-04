/**
 * FAQ Hub (pages/template-faq-hub.php).
 *
 * Every FAQ is already in the HTML; this only filters by category, searches and paginates by
 * toggling `hidden`. Without it every FAQ stays visible.
 */

const normalize = (value) =>
  String(value || '')
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();

function initFaqHub(root) {
  const pageSize = Math.max(1, parseInt(root.dataset.pageSize, 10) || 8);
  const items = Array.from(root.querySelectorAll('[data-faq-hub-item]'));
  // Search text per item: data-search (question, category, models) + the rendered answer,
  // which the markup doesn't repeat in an attribute to keep the page light.
  const haystacks = new Map(
    items.map((item) => {
      const answer = item.querySelector('.faq-hub__answer');
      return [item, `${item.dataset.search || ''} ${normalize(answer ? answer.textContent : '')}`];
    })
  );
  const buttons = Array.from(root.querySelectorAll('[data-faq-hub-category]'));
  const select = root.querySelector('[data-faq-hub-select]');
  const search = root.querySelector('[data-faq-hub-search]');
  const clear = root.querySelector('[data-faq-hub-clear]');
  const heading = root.querySelector('[data-faq-hub-heading]');
  const count = root.querySelector('[data-faq-hub-count]');
  const empty = root.querySelector('[data-faq-hub-empty]');
  const reset = root.querySelector('[data-faq-hub-reset]');
  const pagination = root.querySelector('[data-faq-hub-pagination]');
  const prev = root.querySelector('[data-faq-hub-prev]');
  const next = root.querySelector('[data-faq-hub-next]');
  const pageLabel = root.querySelector('[data-faq-hub-page-label]');

  if (!items.length) {
    return;
  }

  const labels = {};
  buttons.forEach((button) => {
    const name = button.querySelector('.faq-hub__category-name');
    labels[button.dataset.faqHubCategory] = name ? name.textContent.trim() : '';
  });

  let category = '';
  let page = 1;

  // An item opened from a link (#faq-…) must be reachable even if it sits on another page.
  let hashTarget = null;
  if (window.location.hash.length > 1) {
    try {
      hashTarget = document.getElementById(decodeURIComponent(window.location.hash.slice(1)));
    } catch (e) {
      hashTarget = null;
    }
  }

  function render() {
    const terms = normalize(search ? search.value : '')
      .split(' ')
      .filter(Boolean);
    const matches = items.filter((item) => (!category || item.dataset.category === category) && terms.every((term) => haystacks.get(item).includes(term)));
    const pages = Math.max(1, Math.ceil(matches.length / pageSize));
    page = Math.min(Math.max(1, page), pages);

    const visible = new Set(matches.slice((page - 1) * pageSize, page * pageSize));
    items.forEach((item) => {
      item.hidden = !visible.has(item);
    });

    buttons.forEach((button) => {
      button.setAttribute('aria-pressed', String(button.dataset.faqHubCategory === category));
    });
    if (select) {
      select.value = category;
      // The theme turns every <select> into TomSelect (src/js/components/customSelects.js).
      if (select.tomselect && select.tomselect.getValue() !== category) {
        select.tomselect.setValue(category, true);
      }
    }
    if (heading) {
      heading.textContent = category ? labels[category] || '' : heading.dataset.allLabel;
    }
    if (count) {
      const template = matches.length === 1 ? count.dataset.singular : count.dataset.plural;
      count.textContent = String(template || '%s').replace('%s', matches.length.toLocaleString());
    }
    if (clear) {
      clear.hidden = !(search && search.value);
    }
    if (empty) {
      empty.hidden = matches.length > 0;
    }
    if (pagination) {
      pagination.hidden = pages === 1;
    }
    if (pageLabel) {
      pageLabel.textContent = String(pageLabel.dataset.template || '%1$s / %2$s')
        .replace('%1$s', page)
        .replace('%2$s', pages);
    }
    if (prev) {
      prev.disabled = page === 1;
    }
    if (next) {
      next.disabled = page === pages;
    }
  }

  function choose(value) {
    category = value || '';
    page = 1;
    render();
  }

  // Height covered by the theme's fixed/sticky header (and the admin bar) at the top of the viewport.
  function topOffset() {
    let offset = 0;
    document.querySelectorAll('header, #wpadminbar').forEach((el) => {
      const position = getComputedStyle(el).position;
      const rect = el.getBoundingClientRect();
      if ((position === 'fixed' || position === 'sticky') && rect.top <= 0 && rect.bottom > offset) {
        offset = rect.bottom;
      }
    });
    return offset;
  }

  // After a page change, bring the results heading back into view — only when it is out of
  // view (above the viewport or under the fixed header), never by scrolling down to it.
  function focusHeading() {
    if (!heading) {
      return;
    }
    heading.focus({ preventScroll: true });
    const offset = topOffset() + 12;
    const top = heading.getBoundingClientRect().top;
    if (top < offset) {
      window.scrollTo({ top: Math.max(0, window.scrollY + top - offset), behavior: 'smooth' });
    }
  }

  buttons.forEach((button) => {
    button.addEventListener('click', () => choose(button.dataset.faqHubCategory));
  });
  if (select) {
    select.addEventListener('change', () => choose(select.value));
  }
  if (search) {
    search.addEventListener('input', () => {
      page = 1;
      render();
    });
  }
  if (clear) {
    clear.addEventListener('click', () => {
      search.value = '';
      page = 1;
      render();
      search.focus();
    });
  }
  if (reset) {
    reset.addEventListener('click', () => {
      if (search) {
        search.value = '';
      }
      choose('');
      focusHeading();
    });
  }
  if (prev) {
    prev.addEventListener('click', () => {
      page -= 1;
      render();
      focusHeading();
    });
  }
  if (next) {
    next.addEventListener('click', () => {
      page += 1;
      render();
      focusHeading();
    });
  }

  root.classList.add('is-enhanced');

  if (hashTarget && items.includes(hashTarget)) {
    page = Math.floor(items.indexOf(hashTarget) / pageSize) + 1;
    hashTarget.open = true;
  }
  render();
  if (hashTarget && !hashTarget.hidden) {
    hashTarget.scrollIntoView({ block: 'start' });
  }
}

document.querySelectorAll('[data-faq-hub]').forEach(initFaqHub);

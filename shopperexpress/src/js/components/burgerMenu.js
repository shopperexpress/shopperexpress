import BurgerMenu from '../plugins/burgerMenuPlugin';

// burger menu init
export default function initBurgerMenu() {
  new BurgerMenu(document.body, {
    openerSelector: '.nav-opener',
    activeClass: 'nav-active',
    dropSelector: '.main-nav',
  });

  new BurgerMenu(document.body, {
    openerSelector: '.navigation-opener',
    activeClass: 'navigation-active',
    dropSelector: '.header-frame',
  });
}

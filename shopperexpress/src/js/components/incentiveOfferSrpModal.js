// SRP incentive-offer badges share one modal (#conditionalOffersDetailModal-srp,
// see template-parts/conditionalOffersDetail-modal-srp.php) instead of one per
// card — fill it in from the clicked badge's data-* attributes just before
// Bootstrap's own data-bs-toggle="modal" handler opens it.
export default function initIncentiveOfferSrpModal() {
  document.removeEventListener('click', onInfoClick);
  document.addEventListener('click', onInfoClick);
}

function onInfoClick(e) {
  const btn = e.target.closest('.js-incentive-offer-info');

  if (!btn) return;

  e.preventDefault();

  const modal = document.getElementById('conditionalOffersDetailModal-srp');

  if (!modal) return;

  const { programName, incentiveDesc, startsOn, endsOn, incentiveId } = btn.dataset;

  modal.querySelector('.js-incentive-offer-modal-title').textContent = programName || '';

  const desc = modal.querySelector('.js-incentive-offer-modal-desc');

  desc.innerHTML = incentiveDesc || '';

  const datesText = startsOn && endsOn ? `Valid from: ${startsOn} through ${endsOn}` : '';
  const idText = incentiveId ? `Incentive Id: ${incentiveId}` : '';

  if (datesText || idText) {
    const list = document.createElement('ul');

    list.className = 'offers-detail-list list-unstyled';

    [
      ['js-incentive-offer-modal-dates', datesText],
      ['js-incentive-offer-modal-id', idText],
    ].forEach(([className, text]) => {
      const item = document.createElement('li');

      item.className = className;
      item.textContent = text;
      list.append(item);
    });

    desc.append(list);
  }

  jQuery(modal).modal('show');
}

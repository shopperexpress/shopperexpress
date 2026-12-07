export default function initOfferForm() {
  document.querySelectorAll('.form-offer').forEach((form) => {
    const btnSubmit = form.querySelector('.btn-submit');
    const injectPlateField = form.querySelector('.inject-plate');
    const injectVinField = form.querySelector('.inject-vin');
    const injectStateField = form.querySelector('.inject-state');
    const injectMilesField = form.querySelector('.inject-miles');

    btnSubmit?.addEventListener('click', (e) => {
      e.preventDefault();

      if (inticeEvents !== undefined) {
        inticeEvents.launchExpressCashOffer('519', injectPlateField?.value || '', injectVinField?.value || '', injectStateField?.value || '', injectMilesField?.value || '');
      }
    });
  });
}

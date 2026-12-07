import GoogleReviews from './googleReviewsPlugin';

document.addEventListener('DOMContentLoaded', () => {
  initGoogleReviews();
});

function initGoogleReviews() {
  document.querySelectorAll('[data-google-reviews]').forEach((holder) => {
    new GoogleReviews(holder, {
      onRender: function () {
        jQuery(this.listElement).add(this.modalListElement).find('[data-bs-toggle="tooltip"]:not([data-bs-original-title])').tooltip();
      },
    });
  });
}

export default function initTooltip() {
  if (jQuery('[data-bs-toggle="tooltip"]').length && bootstrap.Tooltip) {
    jQuery('[data-bs-toggle="tooltip"]').tooltip();
  }
}

import SimpleBar from 'simplebar';

// Initialize SimpleBar on every not yet initialized [data-simplebar] element inside the context
export default function initCustomScrollbars(context = document) {
  context.querySelectorAll('[data-simplebar]').forEach((element) => {
    if (SimpleBar.instances.has(element)) return;

    new SimpleBar(element, SimpleBar.getOptions(element.attributes));
  });
}

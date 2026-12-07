/*
 * Responsive Layout helper
 */
window.ResponsiveHelper = (() => {
  const handlers = [];
  let prevWinWidth = 0;
  let winWidth = window.innerWidth;

  // prepare resize handler
  function resizeHandler() {
    winWidth = window.innerWidth;

    if (winWidth !== prevWinWidth) {
      prevWinWidth = winWidth;

      // loop through range groups
      for (const rangeObject of handlers) {
        // disable current active area if needed
        for (const property in rangeObject.data) {
          const item = rangeObject.data[property];

          if (item.currentActive && !matchRange(item.range[0], item.range[1])) {
            item.currentActive = false;

            if (typeof item.disableCallback === 'function') {
              item.disableCallback();
            }
          }
        }

        // enable areas that match current width
        for (const property in rangeObject.data) {
          const item = rangeObject.data[property];

          if (!item.currentActive && matchRange(item.range[0], item.range[1])) {
            // make callback
            item.currentActive = true;

            if (typeof item.enableCallback === 'function') {
              item.enableCallback();
            }
          }
        }
      }
    }
  }

  window.addEventListener('load', resizeHandler);
  window.addEventListener('resize', resizeHandler);

  // test range
  function matchRange(r1, r2) {
    let mediaQueryString = '';

    if (r1 > 0) {
      mediaQueryString += `(min-width: ${r1}px)`;
    }

    if (r2 < Infinity) {
      mediaQueryString += (mediaQueryString ? ' and ' : '') + `(max-width: ${r2}px)`;
    }

    return matchQuery(mediaQueryString, r1, r2);
  }

  // media query function
  function matchQuery(query) {
    return window.matchMedia(query).matches;
  }

  // range parser
  function parseRange(rangeStr) {
    const rangeData = rangeStr.split('..');
    const x1 = parseInt(rangeData[0], 10) || -Infinity;
    const x2 = parseInt(rangeData[1], 10) || Infinity;

    return [x1, x2].sort((a, b) => {
      return a - b;
    });
  }

  // export public functions
  return {
    addRange: (ranges) => {
      // parse data and add items to collection
      const result = {
        data: {},
      };

      for (const key in ranges) {
        result.data[key] = {
          range: parseRange(key),
          enableCallback: ranges[key].on,
          disableCallback: ranges[key].off,
        };
      }

      handlers.push(result);

      // call resizeHandler to recalculate all events
      prevWinWidth = -1;
      resizeHandler();
    },
  };
})();

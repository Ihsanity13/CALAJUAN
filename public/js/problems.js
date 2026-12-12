/* WHEN THINGS DON'T LOAD, on every page:
   1. A photo that fails (deleted, storage down) becomes a quiet placeholder
      instead of the browser's broken-picture icon.
   2. Without internet a bar at the top says so, and goes away once it's back. */
(function () {
    'use strict';

    // One transparent pixel: the browser then draws no broken-picture icon over the tint
    var EMPTY = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';

    function broken(img) {
        if (img.tagName !== 'IMG' || img.classList.contains('img-broken') || img.closest('.leaflet-container')) return;
        img.classList.add('img-broken');
        img.removeAttribute('srcset');
        img.src = EMPTY;
    }

    // Image errors don't bubble, so listen while the event goes down (capture)
    document.addEventListener('error', function (event) { broken(event.target); }, true);
    // Those that failed before this file ran
    document.querySelectorAll('img').forEach(function (img) {
        if (img.complete && img.naturalWidth === 0 && img.currentSrc) broken(img);
    });

    var bar = document.querySelector('[data-offline]');
    if (!bar) return;
    function check() { bar.hidden = navigator.onLine !== false; }
    window.addEventListener('online', check);
    window.addEventListener('offline', check);
    check();
})();

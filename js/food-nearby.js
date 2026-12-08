/* =====================================================================
   FOOD POP-UP (destination page): "Hungry?" on places that aren't for food,
   "More food you'd like" on food places (partials/food-nearby)
   - Slides up a moment after the page opens.
   - The row of food spots scrolls by itself when it doesn't fit; it stops
     while hovered or focused, and the pause button stops it for good.
     With "reduce motion" it never moves (swipe or Tab through it instead).
   - Close folds it into a "Food nearby" button, remembered for this place
     until the browser tab is closed.
   - If the visitor already allowed their location and is at the place, the
     heading says "You're at ...". It never asks for the location itself.
   ===================================================================== */
(function () {
    'use strict';

    var pop = document.querySelector('[data-food-pop]');
    var pill = document.querySelector('[data-food-open]');
    if (!pop || !pill) {
        return;
    }

    var viewport = pop.querySelector('[data-food-viewport]');
    var track = pop.querySelector('[data-food-track]');
    var pauseBtn = pop.querySelector('[data-food-pause]');
    var closeBtn = pop.querySelector('[data-food-close]');
    var storageKey = 'food-pop-closed-' + pop.dataset.placeId;
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var HERE_KM = 0.3; // "at the place": within 300 m

    function remember(closed) {
        try {
            if (closed) {
                sessionStorage.setItem(storageKey, '1');
            } else {
                sessionStorage.removeItem(storageKey);
            }
        } catch (e) { /* private mode: just don't remember */ }
    }

    function wasClosed() {
        try {
            return sessionStorage.getItem(storageKey) === '1';
        } catch (e) {
            return false;
        }
    }

    // ---- Open and close ----

    function open(focus) {
        pill.hidden = true;
        pop.hidden = false;
        // next frame, so the slide-up transition runs
        requestAnimationFrame(function () {
            pop.classList.add('is-open');
            startMoving();
        });
        remember(false);
        if (focus) {
            closeBtn.focus();
        }
    }

    function close() {
        pop.classList.remove('is-open');
        remember(true);
        var done = function () {
            pop.hidden = true;
            pill.hidden = false;
            pill.focus({ preventScroll: true });
        };
        if (reduceMotion) {
            done();
        } else {
            setTimeout(done, 250);
        }
    }

    closeBtn.addEventListener('click', close);
    pill.addEventListener('click', function () {
        open(true);
    });
    pop.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            close();
        }
    });

    // ---- The moving row ----

    var moving = false;

    function startMoving() {
        if (moving || reduceMotion || track.scrollWidth <= viewport.clientWidth + 4) {
            return;
        }
        moving = true;

        // A second copy right after the first makes the loop seamless.
        // It's only for the eyes: screen readers and Tab see the first copy.
        var items = Array.prototype.slice.call(track.children);
        items.forEach(function (item) {
            var copy = item.cloneNode(true);
            copy.setAttribute('aria-hidden', 'true');
            copy.querySelectorAll('a').forEach(function (link) {
                link.tabIndex = -1;
            });
            track.appendChild(copy);
        });

        // About 4 seconds per place, whatever the count
        track.style.setProperty('--food-loop', (items.length * 4) + 's');
        pop.classList.add('is-moving');
        pauseBtn.hidden = false;
    }

    pauseBtn.addEventListener('click', function () {
        var paused = pop.classList.toggle('is-paused');
        pauseBtn.setAttribute('aria-pressed', paused ? 'true' : 'false');
        pauseBtn.querySelector('.sr-only').textContent = paused ? 'Play the moving list' : 'Pause the moving list';
        pauseBtn.querySelector('[data-food-icon-pause]').toggleAttribute('hidden', paused);
        pauseBtn.querySelector('[data-food-icon-play]').toggleAttribute('hidden', !paused);
    });

    // ---- "You're at ..." ----

    function distanceKm(lat1, lng1, lat2, lng2) {
        var rad = Math.PI / 180;
        var dLat = (lat2 - lat1) * rad;
        var dLng = (lng2 - lng1) * rad;
        var a = Math.pow(Math.sin(dLat / 2), 2)
            + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.pow(Math.sin(dLng / 2), 2);
        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function checkIfHere() {
        if (!navigator.permissions || !navigator.geolocation) {
            return;
        }
        navigator.permissions.query({ name: 'geolocation' }).then(function (status) {
            if (status.state !== 'granted') {
                return;
            }
            navigator.geolocation.getCurrentPosition(function (position) {
                var km = distanceKm(
                    position.coords.latitude, position.coords.longitude,
                    parseFloat(pop.dataset.lat), parseFloat(pop.dataset.lng)
                );
                if (km > HERE_KM) {
                    return;
                }
                pop.classList.add('is-here');
                pill.classList.add('is-here');
                pop.querySelector('[data-food-title]').textContent = pop.dataset.hereTitle;
                pop.querySelector('[data-food-sub]').textContent = pop.dataset.hereSub;
            }, function () { /* no fix: keep the general wording */ }, { maximumAge: 120000, timeout: 10000 });
        }).catch(function () { /* older browsers */ });
    }

    // ---- Start ----

    checkIfHere();

    if (wasClosed()) {
        pill.hidden = false;
    } else {
        // Let the visitor see the place first
        setTimeout(function () {
            open(false);
        }, reduceMotion ? 0 : 1500);
    }
})();

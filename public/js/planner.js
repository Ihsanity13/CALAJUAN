/* =====================================================================
   TRIP PLANNER (/plan, planner/show)
   - Shows the list for the chosen way of planning ("Build it for me" or
     "I know where") and turns the other off, so only one is sent.
   - Adds and removes stop rows (up to 5) and keeps them numbered.
   - "Start from where I am" asks the browser for the location only when ticked.
   - Shows the hint for the chosen way of getting around.
   - Draws the plan's stops on a map, numbered in order, and copies the plan's link.
   Without JavaScript the form still works: both lists are sent and the
   chosen mode decides which one is used.
   ===================================================================== */
(function () {
    'use strict';

    var form = document.querySelector('[data-planner-form]');
    if (!form) {
        return;
    }

    var MAX_ROWS = 5;

    // ---- Build it for me / I know where ----

    function showMode() {
        var checked = form.querySelector('[data-mode]:checked');
        var mode = checked ? checked.value : 'build';
        form.querySelectorAll('[data-panel]').forEach(function (panel) {
            var on = panel.dataset.panel === mode;
            panel.hidden = !on;
            panel.disabled = !on; // a disabled fieldset's fields aren't sent
        });
    }

    form.querySelectorAll('[data-mode]').forEach(function (radio) {
        radio.addEventListener('change', showMode);
    });
    showMode();

    // ---- Stop rows ----

    function refreshRows(list) {
        var rows = list.querySelectorAll('.plan-row');
        var kind = list.dataset.rows;
        var word = kind === 'stops' ? 'stop' : 'place';
        rows.forEach(function (row, i) {
            var id = kind + '-' + i;
            row.querySelector('.plan-row-num').textContent = i + 1;
            row.querySelector('select').id = id;
            row.querySelector('label').setAttribute('for', id);
            row.querySelector('label').textContent = (word === 'stop' ? 'Stop ' : 'Place ') + (i + 1);
            var remove = row.querySelector('[data-remove-row]');
            remove.hidden = rows.length < 2;
            remove.querySelector('.sr-only').textContent = 'Remove ' + word + ' ' + (i + 1);
        });
        var add = form.querySelector('[data-add-row="' + kind + '"]');
        add.hidden = rows.length >= MAX_ROWS;
    }

    form.querySelectorAll('[data-rows]').forEach(function (list) {
        // The empty spare row is for browsers without JavaScript
        var rows = list.querySelectorAll('.plan-row');
        if (rows.length > 1 && !rows[rows.length - 1].querySelector('select').value) {
            rows[rows.length - 1].remove();
        }
        refreshRows(list);

        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-remove-row]');
            if (!button) {
                return;
            }
            var row = button.closest('.plan-row');
            var next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            refreshRows(list);
            // Keep the keyboard focus nearby
            if (next) {
                next.querySelector('select').focus();
            }
        });
    });

    form.querySelectorAll('[data-add-row]').forEach(function (button) {
        button.addEventListener('click', function () {
            var kind = button.dataset.addRow;
            var list = form.querySelector('[data-rows="' + kind + '"]');
            var template = document.querySelector('[data-row-template="' + kind + '"]');
            list.appendChild(template.content.cloneNode(true));
            refreshRows(list);
            list.lastElementChild.querySelector('select').focus();
        });
    });

    // ---- Getting around: one hint at a time ----

    function showRideHint() {
        var checked = form.querySelector('[name="transport"]:checked');
        form.querySelectorAll('[data-ride-hint]').forEach(function (hint) {
            hint.hidden = !checked || hint.dataset.rideHint !== checked.value;
        });
    }

    form.querySelectorAll('[name="transport"]').forEach(function (radio) {
        radio.addEventListener('change', showRideHint);
    });
    showRideHint();

    // ---- Start from where I am ----

    var fromHere = form.querySelector('[data-from-here]');
    var hereBox = fromHere.querySelector('input');
    var hereStatus = fromHere.querySelector('[data-from-here-status]');
    var latInput = form.querySelector('[data-lat]');
    var lngInput = form.querySelector('[data-lng]');
    var defaultStatus = hereStatus.textContent;
    var locating = null;

    function locate() {
        if (locating) {
            return locating;
        }
        hereStatus.textContent = 'Finding you…';
        locating = new Promise(function (resolve) {
            navigator.geolocation.getCurrentPosition(function (position) {
                latInput.value = position.coords.latitude.toFixed(6);
                lngInput.value = position.coords.longitude.toFixed(6);
                hereStatus.textContent = 'Got it. The ride to the first stop is counted.';
                locating = null;
                resolve(true);
            }, function () {
                hereBox.checked = false;
                latInput.value = '';
                lngInput.value = '';
                hereStatus.textContent = 'Couldn\'t get your location, so the ride to the first stop isn\'t counted.';
                locating = null;
                resolve(false);
            }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 });
        });
        return locating;
    }

    if (navigator.geolocation) {
        fromHere.hidden = false;
        hereBox.addEventListener('change', function () {
            if (hereBox.checked) {
                locate();
            } else {
                latInput.value = '';
                lngInput.value = '';
                hereStatus.textContent = defaultStatus;
            }
        });
    } else {
        latInput.value = '';
        lngInput.value = '';
    }

    // Ticked but the location isn't in yet: wait for it, then send
    form.addEventListener('submit', function (event) {
        if (hereBox.checked && !latInput.value) {
            event.preventDefault();
            locate().then(function () {
                form.submit();
            });
        }
        if (!hereBox.checked) {
            latInput.value = '';
            lngInput.value = '';
        }
    });

    // ---- Copy the plan's link ----

    var copy = document.querySelector('[data-copy-link]');
    if (copy && navigator.clipboard) {
        copy.hidden = false;
        copy.addEventListener('click', function () {
            var label = copy.querySelector('[data-copy-label]');
            navigator.clipboard.writeText(location.href).then(function () {
                label.textContent = 'Link copied';
                setTimeout(function () { label.textContent = 'Copy link to this plan'; }, 2500);
            }).catch(function () {
                label.textContent = 'Couldn\'t copy. Use the address bar';
            });
        });
    }

    // ---- The map ----

    var mapEl = document.querySelector('[data-plan-map]');
    if (!mapEl || typeof L === 'undefined') {
        if (mapEl) {
            mapEl.hidden = true; // Leaflet didn't load (offline): the list is enough
        }
        return;
    }

    var data = JSON.parse(mapEl.dataset.plan);
    var map = L.map(mapEl, {
        scrollWheelZoom: false,
        dragging: !L.Browser.mobile,
        tap: false,
        keyboard: false
    });

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);

    var line = [];
    if (data.origin) {
        line.push(data.origin);
        L.marker(data.origin, {
            keyboard: false,
            icon: L.divIcon({ className: 'plan-pin plan-pin-start', html: '<span></span>', iconSize: [18, 18], iconAnchor: [9, 9] })
        }).addTo(map);
    }

    data.stops.forEach(function (stop, i) {
        var spot = [stop.lat, stop.lng];
        line.push(spot);
        L.marker(spot, {
            keyboard: false,
            title: (i + 1) + '. ' + stop.name,
            icon: L.divIcon({ className: 'plan-pin', html: '<span>' + (i + 1) + '</span>', iconSize: [30, 30], iconAnchor: [15, 15] })
        }).addTo(map);
    });

    // The road route when there is one (solid; the pins stay on top); else straight dashes
    if (data.line && data.line.length > 1) {
        map.fitBounds(L.latLngBounds(data.line.concat(line)), { padding: [36, 36], maxZoom: 16 });
        L.polyline(data.line, { color: '#3f633b', weight: 5, opacity: 0.85 }).addTo(map);
    } else if (line.length > 1) {
        L.polyline(line, { color: '#3f633b', weight: 3, opacity: 0.8, dashArray: '6 8' }).addTo(map);
        map.fitBounds(L.latLngBounds(line), { padding: [36, 36], maxZoom: 16 });
    } else {
        map.setView(line[0], 16);
    }

    window.addEventListener('load', function () { map.invalidateSize(); });
})();

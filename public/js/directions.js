/* =====================================================================
   DIRECTIONS (destination detail page)
   "Show route from my location": asks the browser where the visitor is,
   gets the route from RouteController (TomTom behind it) and shows the
   travel time, traffic and written steps, and draws the line on the map.
   Car or Walk can be switched any time; the same location is reused.
   Without location access the panel explains why, and the Google Maps
   button below it always works.
   ===================================================================== */
(function () {
    'use strict';

    var box = document.querySelector('[data-directions]');

    // No panel, or a browser that can't do this: the panel stays hidden
    if (!box || !window.fetch || !navigator.geolocation) {
        return;
    }

    var go = box.querySelector('[data-directions-go]');
    var label = box.querySelector('[data-directions-label]');
    var result = box.querySelector('[data-directions-result]');
    var mapEl = document.querySelector('[data-map-view]');

    var origin = null;     // {lat, lng} once the browser shared it
    var drawn = null;      // the route's layers on the map
    var latest = 0;        // only the newest answer is shown when requests overlap

    box.hidden = false;

    function mode() {
        return box.querySelector('input[name="route-mode"]:checked').value;
    }

    function busy(text) {
        go.disabled = true;
        go.setAttribute('aria-busy', 'true');
        label.textContent = text;
    }

    function idle() {
        go.disabled = false;
        go.removeAttribute('aria-busy');
        label.textContent = origin ? 'Update my location' : 'Show route from my location';
    }

    // A short message in the result area (built as text, never as HTML)
    function say(text) {
        var p = document.createElement('p');
        p.className = 'route-message';
        p.textContent = text;
        result.replaceChildren(p);
    }

    // TomTom's credit sits in the map's corner (next to OpenStreetMap's) while its route is shown
    var CREDIT = 'Route &copy; TomTom';

    function clearLine() {
        if (drawn) {
            if (mapEl.calajuanMap) {
                mapEl.calajuanMap.attributionControl.removeAttribution(CREDIT);
            }
            drawn.remove();
            drawn = null;
        }
    }

    function drawLine(points, travelMode) {
        var map = mapEl && mapEl.calajuanMap;
        clearLine();
        if (!map || typeof L === 'undefined' || points.length < 2) {
            return;
        }

        // A taller map while a route is on it
        mapEl.classList.add('has-route');
        map.invalidateSize();

        drawn = L.layerGroup([
            // white edge under the line so it shows on any map color
            L.polyline(points, { color: '#fff', weight: 9, opacity: 0.9, interactive: false }),
            // walking = dotted, driving = solid
            L.polyline(points, {
                color: '#3f633b',
                weight: 5,
                dashArray: travelMode === 'walk' ? '1 10' : null,
                lineCap: 'round',
                interactive: false
            }),
            // where the visitor is
            L.circleMarker(points[0], {
                radius: 7, weight: 3, color: '#fff', fillColor: '#e8841a', fillOpacity: 1, interactive: false
            })
        ]).addTo(map);
        map.attributionControl.addAttribution(CREDIT);

        map.fitBounds(L.latLngBounds(points), { padding: [28, 28] });
    }

    // An error whose message is meant for the visitor
    function problem(text) {
        var error = new Error(text);
        error.ours = true;
        return error;
    }

    function fetchRoute() {
        var travelMode = mode();
        var ticket = ++latest;
        var url = box.dataset.url
            + '?lat=' + encodeURIComponent(origin.lat)
            + '&lng=' + encodeURIComponent(origin.lng)
            + '&mode=' + travelMode;

        busy('Finding the route…');

        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                if (response.status === 429) {
                    throw problem('Too many route requests. Wait a minute, then try again.');
                }
                if (response.status === 401) {
                    throw problem('You were logged out. Reload the page and log in to see the route.');
                }
                return response.json().catch(function () { return null; });
            })
            .then(function (data) {
                if (ticket !== latest) {
                    return;   // the visitor already switched modes; a newer answer is coming
                }
                if (!data || typeof data.html !== 'string') {
                    throw new Error();
                }
                result.innerHTML = data.html;   // rendered by our own server (escaped by Blade)
                if (data.ok) {
                    drawLine(data.points || [], travelMode);
                } else {
                    clearLine();
                }
                idle();
            })
            .catch(function (error) {
                if (ticket !== latest) {
                    return;
                }
                clearLine();
                // Only our own words: the browser's ("Failed to fetch") help nobody
                say(error.ours ? error.message : 'Directions aren’t available right now. Google Maps still works.');
                idle();
            });
    }

    go.addEventListener('click', function () {
        busy('Finding you…');

        navigator.geolocation.getCurrentPosition(
            function (position) {
                origin = { lat: position.coords.latitude.toFixed(6), lng: position.coords.longitude.toFixed(6) };
                fetchRoute();
            },
            function (error) {
                idle();
                say(error.code === error.PERMISSION_DENIED
                    ? 'Your browser is blocking your location. Allow it for this site to see the route, or use Google Maps below.'
                    : 'We couldn’t find your location just now. Try again, or use Google Maps below.');
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 }
        );
    });

    // Switching Car / Walk after a route is shown: same location, new route
    box.addEventListener('change', function (event) {
        if (event.target.name === 'route-mode' && origin) {
            fetchRoute();
        }
    });
})();

/**
 * Place of a hotel on a map, in the form of the hotels module. The latitude
 * and longitude fields stay the reference: the pin follows them, and they
 * follow the pin (click, drag, or the address found by OpenStreetMap
 * Nominatim, one search per click).
 */
(function () {
    'use strict';

    var script = document.currentScript;
    var options;
    try {
        options = JSON.parse(script.getAttribute('data-options'));
    } catch (error) {
        return;
    }
    var lat = document.querySelector('input[rel^="hotel_lat_"]');
    var lng = document.querySelector('input[rel^="hotel_lng_"]');
    var address = document.querySelector('input[rel^="hotel_address_"]');
    var row = lng ? lng.closest('.row') : null;
    if (!lat || !lng || !row || !window.L) {
        return;
    }
    var texts = options.texts;
    var L = window.L;

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }
        return node;
    }

    function read() {
        var y = parseFloat(String(lat.value).replace(',', '.'));
        var x = parseFloat(String(lng.value).replace(',', '.'));
        return isFinite(y) && isFinite(x) && Math.abs(y) <= 90 && Math.abs(x) <= 180 && (y !== 0 || x !== 0) ? [y, x] : null;
    }

    // A row "Place on the map" under the longitude, like the other rows of the form.
    var mapRow = element('div', 'row mb-3 mr-hotel-map');
    mapRow.appendChild(element('div', 'col-xl-4 col-form-label', texts.title));
    var column = element('div', 'col-xl-8 col-xxl-7');
    var canvas = element('div', 'mr-hotel-map__canvas');
    var status = element('p', 'mr-hotel-map__status form-text', texts.hint);
    status.setAttribute('aria-live', 'polite');
    column.appendChild(canvas);
    column.appendChild(status);
    mapRow.appendChild(column);
    row.parentNode.insertBefore(mapRow, row.nextSibling);

    var map = L.map(canvas, {scrollWheelZoom: false});
    map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
    var credit = element('a', '', options.credit);
    if (options.creditUrl) {
        credit.href = options.creditUrl;
        credit.target = '_blank';
        credit.rel = 'noopener';
    }
    L.tileLayer(options.tiles, {maxZoom: 19, attribution: options.creditUrl ? credit.outerHTML : element('span', '', options.credit).innerHTML}).addTo(map);
    map.once('focus click', function () {
        map.scrollWheelZoom.enable();
    });

    var marker = null;
    function place(point, pan) {
        if (marker === null) {
            marker = L.marker(point, {draggable: true, autoPan: true}).addTo(map);
            marker.on('dragend', function () {
                write(marker.getLatLng());
            });
        } else {
            marker.setLatLng(point);
        }
        if (pan) {
            map.setView(point, Math.max(map.getZoom() || 0, 15));
        }
    }
    function write(point) {
        lat.value = point.lat.toFixed(6);
        lng.value = L.Util.wrapNum(point.lng, [-180, 180], true).toFixed(6);
        [lat, lng].forEach(function (input) {
            input.dispatchEvent(new Event('change', {bubbles: true}));
        });
    }

    var start = read();
    if (start) {
        map.setView(start, 15);
        place(start, false);
    } else {
        map.setView([30, 10], 2);
    }
    map.on('click', function (event) {
        place(event.latlng, false);
        write(event.latlng);
    });
    [lat, lng].forEach(function (input) {
        input.addEventListener('change', function () {
            var point = read();
            if (point && (marker === null || !marker.getLatLng().equals(point, 1e-7))) {
                place(point, true);
            }
        });
    });

    // "Find the address", next to the address field.
    if (address) {
        var find = element('button', 'btn btn-sm btn-secondary mt-2 mr-hotel-map__find', texts.locate);
        find.type = 'button';
        // Under the field: next to it, the button would squeeze it in a narrow column.
        address.parentNode.insertAdjacentElement('afterend', find);
        find.addEventListener('click', function () {
            var query = address.value.trim();
            if (query === '' || find.disabled) {
                return;
            }
            find.disabled = true;
            status.textContent = texts.locating;
            var url = 'https://nominatim.openstreetmap.org/search?' + new URLSearchParams({
                q: query,
                format: 'jsonv2',
                limit: '1',
                'accept-language': document.documentElement.lang || 'en'
            }).toString();
            fetch(url, {headers: {Accept: 'application/json'}}).then(function (response) {
                return response.ok ? response.json() : [];
            }).then(function (results) {
                var found = Array.isArray(results) && results.length > 0 ? results[0] : null;
                if (!found) {
                    status.textContent = texts.notFound;
                    return;
                }
                var point = L.latLng(parseFloat(found.lat), parseFloat(found.lon));
                place(point, true);
                write(point);
                status.textContent = texts.found.replace('%s', String(found.display_name || query));
            }).catch(function () {
                status.textContent = texts.notFound;
            }).then(function () {
                // One search per second at most (usage policy of Nominatim).
                setTimeout(function () {
                    find.disabled = false;
                }, 1000);
            });
        });
    }
})();

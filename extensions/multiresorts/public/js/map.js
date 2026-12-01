/**
 * Maps of the front pages (Leaflet). Leaflet and the tiles are loaded only
 * when a map is opened (list of hotels) or comes near the screen (hotel
 * page), so that a visitor who does not look at a map asks nothing of the
 * provider of the tiles. The data come from MapView (JSON), and every text
 * is written as text.
 */
(function () {
    'use strict';

    var files = {};

    function file(url, style) {
        if (!files[url]) {
            files[url] = new Promise(function (resolve, reject) {
                var node = document.createElement(style ? 'link' : 'script');
                if (style) {
                    node.rel = 'stylesheet';
                    node.href = url;
                } else {
                    node.src = url;
                }
                node.onload = resolve;
                node.onerror = reject;
                document.head.appendChild(node);
            });
        }
        return files[url];
    }

    // Leaflet, and for a map of several hotels its plugin that groups the pins too close to each other.
    function load(urls, several) {
        var styles = [file(urls.css, true)];
        var scripts = file(urls.js, false);
        if (several) {
            styles.push(file(urls.clusterCss, true));
            scripts = scripts.then(function () {
                return file(urls.clusterJs, false);
            });
        }
        return Promise.all(styles.concat([scripts])).then(function () {
            return window.L;
        });
    }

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

    function credit(data) {
        var text = element('span', '', data.credit);
        if (!data.creditUrl) {
            return text.innerHTML;
        }
        var link = element('a', '', data.credit);
        link.href = data.creditUrl;
        link.target = '_blank';
        link.rel = 'noopener';
        return link.outerHTML;
    }

    function popup(point) {
        var box = element('div', 'mr-map-popup');
        if (point.image) {
            var image = element('img', 'mr-map-popup__image');
            image.src = point.image;
            image.alt = '';
            box.appendChild(image);
        }
        var body = element('div', 'mr-map-popup__body');
        if (point.stars > 0) {
            body.appendChild(element('span', 'mr-map-popup__stars', new Array(point.stars + 1).join('★')));
        }
        var title = element('a', 'mr-map-popup__title', point.title);
        title.href = point.url;
        body.appendChild(title);
        if (point.detail) {
            body.appendChild(element('span', 'mr-map-popup__detail', point.detail));
        }
        var action = element('a', 'mr-map-popup__action', point.action);
        action.href = point.url;
        body.appendChild(action);
        box.appendChild(body);
        return box;
    }

    function draw(container, data, L) {
        var map = L.map(container, {scrollWheelZoom: false, worldCopyJump: true});
        map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
        L.tileLayer(data.tiles, {maxZoom: 19, attribution: credit(data), detectRetina: false}).addTo(map);

        var bounds = [];
        var layer = map;
        if (data.points.length > 1 && typeof L.markerClusterGroup === 'function') {
            layer = L.markerClusterGroup({
                maxClusterRadius: 64,
                showCoverageOnHover: false,
                spiderfyOnMaxZoom: true,
                iconCreateFunction: function (cluster) {
                    return L.divIcon({html: element('span', 'mr-map-pin mr-map-pin--cluster', String(cluster.getChildCount())), className: 'mr-map-pin-anchor', iconSize: null});
                }
            });
            map.addLayer(layer);
        }
        data.points.forEach(function (point) {
            var marker;
            if (point.pin !== undefined) {
                var pin = element('span', 'mr-map-pin mr-map-pin--' + point.state, point.pin);
                marker = L.marker([point.lat, point.lng], {
                    icon: L.divIcon({html: pin, className: 'mr-map-pin-anchor', iconSize: null}),
                    title: point.title,
                    riseOnHover: true
                });
                marker.bindPopup(popup(point), {maxWidth: 260, minWidth: 220, className: 'mr-map-popup-wrap'});
            } else {
                marker = L.marker([point.lat, point.lng], {title: point.title, alt: point.title});
            }
            layer.addLayer(marker);
            bounds.push([point.lat, point.lng]);
        });
        if (bounds.length === 1) {
            map.setView(bounds[0], data.zoom || 13);
        } else {
            map.fitBounds(bounds, {padding: [40, 40], maxZoom: 13});
        }
        // The page scrolls; a click or a touch on the map lets the wheel zoom it.
        map.once('focus click', function () {
            map.scrollWheelZoom.enable();
        });
        return map;
    }

    function read(container) {
        var source = document.getElementById(container.getAttribute('data-mr-map-data'));
        try {
            return source ? JSON.parse(source.textContent) : null;
        } catch (error) {
            return null;
        }
    }

    function open(container) {
        if (container.mrMap) {
            container.mrMap.invalidateSize();
            return;
        }
        var data = read(container);
        if (!data || !data.points || data.points.length === 0) {
            return;
        }
        container.classList.add('is-loading');
        load(data.leaflet, data.points.length > 1).then(function (L) {
            container.classList.remove('is-loading');
            container.mrMap = draw(container, data, L);
        }, function () {
            container.classList.remove('is-loading');
            container.classList.add('is-failed');
        });
    }

    // Map of a list: opened and closed by its button.
    document.querySelectorAll('[data-mr-map-toggle]').forEach(function (button) {
        var container = document.getElementById(button.getAttribute('aria-controls'));
        if (!container) {
            return;
        }
        var label = button.querySelector('span');
        button.addEventListener('click', function () {
            var opening = container.hidden;
            container.hidden = !opening;
            button.setAttribute('aria-expanded', opening ? 'true' : 'false');
            label.textContent = button.getAttribute(opening ? 'data-hide' : 'data-show');
            if (opening) {
                open(container);
            }
        });
    });

    // Map of a hotel page: drawn when it comes near the screen.
    document.querySelectorAll('[data-mr-map="near"]').forEach(function (container) {
        if (!('IntersectionObserver' in window)) {
            open(container);
            return;
        }
        var observer = new IntersectionObserver(function (entries) {
            if (entries.some(function (entry) { return entry.isIntersecting; })) {
                observer.disconnect();
                open(container);
            }
        }, {rootMargin: '200px'});
        observer.observe(container);
    });
})();

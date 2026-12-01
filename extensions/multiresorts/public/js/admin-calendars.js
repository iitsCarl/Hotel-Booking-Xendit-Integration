/*
 * Calendars of a hotel shared with the platforms: hotel switch, copy of the
 * feed address, help and options of the platform chosen (recognised from the
 * address pasted), confirmation of the actions that cannot be undone.
 */
(function () {
    'use strict';

    var root = document.querySelector('.mr-calendars');
    if (!root) {
        return;
    }

    var hotel = root.querySelector('[data-mr-hotel-switch]');
    if (hotel) {
        hotel.addEventListener('change', function () {
            window.location.href = 'module=hotel&view=calendars&hotel=' + encodeURIComponent(hotel.value);
        });
    }

    root.querySelectorAll('[data-mr-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = root.querySelector(button.getAttribute('data-mr-copy'));
            if (!input) {
                return;
            }
            var done = function () {
                var label = button.querySelector('span');
                if (!label) {
                    return;
                }
                var previous = label.textContent;
                label.textContent = button.getAttribute('data-mr-copied') || previous;
                button.classList.add('btn-success');
                window.setTimeout(function () {
                    label.textContent = previous;
                    button.classList.remove('btn-success');
                }, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(done);
                return;
            }
            input.select();
            document.execCommand('copy');
            done();
        });
    });

    // Same hosts as CalendarPlatform::fromUrl().
    var hosts = [
        [/(^|\.)airbnb\.[a-z]{2,3}(\.[a-z]{2})?$/, 'airbnb'],
        [/(^|\.)booking\.com$/, 'booking'],
        [/(^|\.)(vrbo\.com|homeaway\.[a-z.]+|abritel\.fr|fewo-direkt\.de|stayz\.com\.au|bookabach\.co\.nz)$/, 'vrbo'],
        [/(^|\.)google\.com$/, 'google']
    ];
    var platformOf = function (address) {
        var host = '';
        try {
            host = new URL(address).hostname.toLowerCase();
        } catch (error) {
            return '';
        }
        for (var index = 0; index < hosts.length; index++) {
            if (hosts[index][0].test(host)) {
                return hosts[index][1];
            }
        }
        return '';
    };

    root.querySelectorAll('[data-mr-calendar-form]').forEach(function (form) {
        var select = form.querySelector('[data-mr-platform]');
        var url = form.querySelector('[data-mr-url]');
        var refresh = function () {
            form.querySelectorAll('[data-mr-help]').forEach(function (help) {
                help.hidden = help.getAttribute('data-mr-help') !== select.value;
            });
            var blocks = form.querySelector('[data-mr-blocks]');
            if (blocks) {
                blocks.hidden = select.value !== 'airbnb';
            }
        };
        select.addEventListener('change', refresh);
        url.addEventListener('input', function () {
            var platform = platformOf(url.value.trim());
            if (platform !== '' && platform !== select.value) {
                select.value = platform;
                refresh();
            }
        });
        refresh();
    });

    root.querySelectorAll('form[data-mr-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-mr-confirm'))) {
                event.preventDefault();
            }
        });
    });
})();

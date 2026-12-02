/*
 * Import of a DevCarl CMS 7 site: the page runs the steps one after the other,
 * one request each (a long step answers by slices), shows where it stands,
 * and reloads on the report. A failed step can be resumed; a closed page
 * resumes the import where it stopped. The requests go to the page itself,
 * as its forms do (mode same-origin): the administration answers the requests
 * of a script of a module (mode cors) with its handlers.
 */
(function () {
    'use strict';

    var panel = document.querySelector('[data-import-run]');
    if (!panel) {
        return;
    }
    var items = Array.prototype.slice.call(panel.querySelectorAll('[data-step]'));
    var errorBox = panel.querySelector('[data-import-error]');
    var resume = panel.querySelector('[data-import-resume]');
    var icon = panel.querySelector('[data-import-icon]');

    var mark = function (item, state) {
        var sign = item.querySelector('[data-mark]');
        item.setAttribute('data-state', state);
        sign.className = 'fa-light fa-fw ms-2 ' + (state === 'done'
            ? 'fa-circle-check text-success'
            : (state === 'current' ? 'fa-spinner fa-spin text-primary' : 'fa-hourglass-half text-muted'));
    };
    var current = function () {
        return items.filter(function (item) {
            return item.getAttribute('data-state') === 'current';
        })[0] || null;
    };
    var fail = function (message) {
        errorBox.textContent = message || panel.getAttribute('data-error');
        errorBox.classList.remove('d-none');
        resume.classList.remove('d-none');
        icon.className = 'fa-light fa-fw fa-triangle-exclamation text-danger';
        var item = current();
        if (item) {
            item.querySelector('[data-mark]').className = 'fa-light fa-fw ms-2 fa-triangle-exclamation text-danger';
        }
    };

    var next = function () {
        var item = current();
        if (item) {
            mark(item, 'current');
        }
        var body = new FormData();
        body.append('csrf_token', panel.getAttribute('data-token'));
        body.append('action', 'step');
        fetch(panel.getAttribute('data-url'), { method: 'POST', body: body, credentials: 'same-origin', mode: 'same-origin' })
            .then(function (response) {
                return response.json().catch(function () {
                    return { error: '' };
                });
            })
            .then(function (result) {
                if (!result || result.error !== undefined) {
                    var error = result ? result.error : '';
                    fail(error && typeof error === 'object' ? error.message : error);
                    return;
                }
                var running = current();
                if (running) {
                    running.querySelector('[data-progress]').textContent = result.progress || '';
                    if (result.done) {
                        mark(running, 'done');
                        var following = items[items.indexOf(running) + 1];
                        if (following) {
                            mark(following, 'current');
                        }
                    }
                }
                if (result.finished) {
                    window.location.reload();
                    return;
                }
                next();
            })
            .catch(function () {
                fail('');
            });
    };

    resume.addEventListener('click', function () {
        errorBox.classList.add('d-none');
        resume.classList.add('d-none');
        icon.className = 'fa-light fa-fw fa-spinner fa-spin';
        next();
    });
    next();
})();

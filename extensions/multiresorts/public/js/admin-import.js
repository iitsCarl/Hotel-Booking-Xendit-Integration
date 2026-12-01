/*
 * Import of a legacy site (module=legacy_import): a folder found beside the site
 * fills the field; the import runs step by step, each call to the server
 * doing a step or a batch of it, until the report is ready.
 */
(function () {
    'use strict';

    var path = document.getElementById('mr-import-path');
    document.querySelectorAll('[data-mr-import-path]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (path) {
                path.value = button.getAttribute('data-mr-import-path');
                path.focus();
            }
        });
    });

    var root = document.querySelector('[data-mr-import]');
    if (!root) {
        return;
    }
    var start = root.querySelector('[data-mr-import-start]');
    var confirm = document.querySelector('[data-mr-import-confirm]');
    var running = root.querySelector('[data-mr-import-running]');
    var paused = root.querySelector('[data-mr-import-paused]');
    var errorBox = root.querySelector('[data-mr-import-error]');
    var icons = {};
    root.querySelector('template[data-mr-import-icons]').content.querySelectorAll('[data-state]').forEach(function (icon) {
        icons[icon.getAttribute('data-state')] = icon.innerHTML;
    });

    // Leaving the page asks first while a step runs (it would go on at the next visit).
    window.addEventListener('beforeunload', function (event) {
        if (!running.classList.contains('d-none')) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    if (confirm) {
        confirm.addEventListener('change', function () {
            start.disabled = !confirm.checked;
        });
    }

    function item(step) {
        return root.querySelector('li[data-step="' + step + '"]');
    }

    function setState(li, state) {
        li.setAttribute('data-state', state);
        li.querySelector('.mr-import-step-icon').innerHTML = icons[state] || icons.waiting;
    }

    // The step the server runs next: the first one not done.
    function markNext() {
        var next = root.querySelector('li[data-step]:not([data-state="done"])');
        if (next) {
            setState(next, 'running');
        }
        return next;
    }

    function show(states, step, progress) {
        Object.keys(states || {}).forEach(function (name) {
            var li = item(name);
            if (li) {
                setState(li, states[name]);
            }
        });
        root.querySelectorAll('[data-mr-import-progress]').forEach(function (span) {
            span.textContent = '';
        });
        if (step && progress && progress.total > 0 && states[step] !== 'done') {
            item(step).querySelector('[data-mr-import-progress]').textContent =
                progress.done.toLocaleString() + ' / ' + progress.total.toLocaleString();
        }
    }

    function fail(li, message, detail) {
        running.classList.add('d-none');
        if (li) {
            setState(li, 'paused');
        }
        var label = li ? li.querySelector('.mr-import-step-label').textContent : '';
        errorBox.textContent = '';
        var title = document.createElement('strong');
        title.textContent = (root.getAttribute('data-text-failed') || '%s').replace('%s', label);
        errorBox.appendChild(title);
        errorBox.appendChild(document.createElement('br'));
        errorBox.appendChild(document.createTextNode(message || ''));
        if (detail) {
            var code = document.createElement('div');
            code.className = 'small font-monospace mt-2 text-break';
            code.textContent = detail;
            errorBox.appendChild(code);
        }
        errorBox.classList.remove('d-none');
        start.querySelector('[data-mr-import-label]').textContent = root.querySelector('[data-mr-import-retry]').textContent;
        start.disabled = false;
    }

    function run() {
        var li = markNext();
        fetch(root.getAttribute('data-xhr'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': root.getAttribute('data-csrf') || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ action: 'run', confirm: !confirm || confirm.checked })
        }).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (data) {
                if (!response.ok || !data || !data.success) {
                    var error = (data && data.error) || {};
                    if (error.code === 'locked') {
                        // The previous call still runs (the page was reloaded during a step): wait for it.
                        window.setTimeout(run, 3000);
                        return;
                    }
                    fail(li, error.message || response.statusText, error.detail || '');
                    return;
                }
                show(data.states, data.step, data.progress);
                if (data.finished) {
                    running.classList.add('d-none');
                    window.location.reload();
                    return;
                }
                run();
            });
        }).catch(function (error) {
            fail(li, error.message, '');
        });
    }

    start.addEventListener('click', function () {
        if (confirm && !confirm.checked) {
            return;
        }
        start.disabled = true;
        if (confirm) {
            confirm.disabled = true;
        }
        if (paused) {
            paused.classList.add('d-none');
        }
        errorBox.classList.add('d-none');
        running.classList.remove('d-none');
        run();
    });
})();

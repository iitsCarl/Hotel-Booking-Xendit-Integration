/*
 * Panda Multi Resorts - booking planning of the administration
 * (module=booking&view=planning): hotel and date navigation, booking
 * details on hover, and moves of a booking to another room of its type by
 * drag and drop through the mr_planning XHR endpoint. On a touch screen, a
 * long press takes a booking or starts choosing days, so that a swipe still
 * scrolls the planning.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-mr-planning]');

    document.querySelectorAll('[data-mr-autosubmit] select').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form.submit();
        });
    });
    document.querySelectorAll('[data-mr-goto]').forEach(function (input) {
        input.addEventListener('change', function () {
            if (/^\d{4}-\d{2}-\d{2}$/.test(input.value)) {
                window.location.href = input.getAttribute('data-mr-goto').replace('__DATE__', input.value);
            }
        });
    });

    if (!root) {
        return;
    }

    var tip = root.querySelector('.mr-pl-tip');
    var toast = root.querySelector('.mr-pl-toast');
    var toastTimer = null;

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

    // Details of a booking on hover and keyboard focus.
    function showTip(bar) {
        var data = bar.dataset;
        tip.textContent = '';
        tip.appendChild(element('strong', '', data.tipName));
        tip.appendChild(element('div', 'mr-pl-tip__muted', data.tipReference + ' · ' + data.tipStatus));
        tip.appendChild(element('div', '', data.tipDates));
        // The stays of a platform have neither guests nor amounts.
        if (data.tipGuests) {
            tip.appendChild(element('div', '', data.tipGuests));
        }
        if (data.tipTotal) {
            tip.appendChild(element('div', '', data.tipTotal));
        }
        if (data.tipBalance) {
            tip.appendChild(element('div', 'mr-pl-tip__due', data.tipBalance));
        }
        if (data.tipConflict) {
            tip.appendChild(element('div', 'mr-pl-tip__due', data.tipConflict));
        }
        tip.hidden = false;
        var box = bar.getBoundingClientRect();
        var width = tip.offsetWidth;
        var height = tip.offsetHeight;
        var left = Math.min(Math.max(8, box.left + box.width / 2 - width / 2), window.innerWidth - width - 8);
        var top = box.top - height - 8;
        if (top < 8) {
            top = box.bottom + 8;
        }
        tip.style.left = left + 'px';
        tip.style.top = top + 'px';
    }

    function hideTip() {
        tip.hidden = true;
    }

    root.addEventListener('mouseover', function (event) {
        var bar = event.target.closest('.mr-pl-bar');
        if (bar && !root.classList.contains('is-dragging')) {
            showTip(bar);
        }
    });
    root.addEventListener('mouseout', function (event) {
        var bar = event.target.closest('.mr-pl-bar');
        if (bar && !bar.contains(event.relatedTarget)) {
            hideTip();
        }
    });
    root.addEventListener('focusin', function (event) {
        var bar = event.target.closest('.mr-pl-bar');
        if (bar) {
            showTip(bar);
        }
    });
    root.addEventListener('focusout', hideTip);
    root.querySelector('.mr-planning__scroll').addEventListener('scroll', hideTip, { passive: true });

    function say(message, isError) {
        toast.textContent = message;
        toast.classList.toggle('is-error', !!isError);
        toast.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            toast.hidden = true;
        }, 3500);
    }

    // Moves: a booking goes to another room of the same type, free over its stay.
    var dragged = null;
    var target = null;

    function rowOf(node) {
        return node.getAttribute('data-row');
    }

    function barsOn(row) {
        return Array.prototype.filter.call(root.querySelectorAll('.mr-pl-bar'), function (bar) {
            return rowOf(bar) === row;
        });
    }

    function rowBackground(node) {
        var row = rowOf(node);
        return row ? root.querySelector('.mr-pl-rowbg[data-row="' + row + '"]') : null;
    }

    function isFree(background) {
        return barsOn(rowOf(background)).every(function (bar) {
            return bar === dragged || bar.dataset.departure <= dragged.dataset.arrival || bar.dataset.arrival >= dragged.dataset.departure;
        });
    }

    function clearTarget() {
        if (target) {
            target.classList.remove('is-drop-ok', 'is-drop-no');
            target = null;
        }
    }

    function startDrag(bar) {
        dragged = bar;
        hideTip();
        root.classList.add('is-dragging');
        bar.classList.add('is-dragging');
    }

    function endDrag() {
        if (dragged) {
            dragged.classList.remove('is-dragging');
        }
        root.classList.remove('is-dragging');
        dragged = null;
        clearTarget();
    }

    // The row under a node becomes the target, marked as free or not for the booking taken.
    function aimAt(node) {
        var row = node && node.closest ? node.closest('.mr-pl-rowbg, .mr-pl-bar, .mr-pl-label') : null;
        var background = row ? rowBackground(row) : null;
        if (background !== target) {
            clearTarget();
            target = background;
        }
        if (!background || !background.hasAttribute('data-drop') || background.dataset.unit === dragged.dataset.unit) {
            return false;
        }
        var free = background.dataset.room === dragged.dataset.room && isFree(background);
        background.classList.toggle('is-drop-ok', free);
        background.classList.toggle('is-drop-no', !free);
        return free;
    }

    root.addEventListener('dragstart', function (event) {
        var bar = event.target.closest('.mr-pl-bar[draggable="true"]');
        if (!bar) {
            return;
        }
        startDrag(bar);
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', bar.dataset.line);
    });

    root.addEventListener('dragend', endDrag);

    root.addEventListener('dragover', function (event) {
        if (dragged && aimAt(event.target)) {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
        }
    });

    // New booking: click and drag over free days of a room.
    var newUrl = root.getAttribute('data-new-url');
    var pick = root.querySelector('.mr-pl-pick');
    var first = root.getAttribute('data-first');
    var dayCount = parseInt(root.getAttribute('data-days'), 10);
    var picking = null;
    var selection = null;

    function addDays(date, days) {
        var parts = date.split('-');
        var time = Date.UTC(+parts[0], +parts[1] - 1, +parts[2] + days);
        return new Date(time).toISOString().slice(0, 10);
    }

    function shortDate(date) {
        try {
            return new Date(date + 'T12:00:00Z').toLocaleDateString(root.getAttribute('data-locale') || undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' });
        } catch (error) {
            return date;
        }
    }

    function dayAt(background, x) {
        var box = background.getBoundingClientRect();
        return Math.max(0, Math.min(dayCount - 1, Math.floor((x - box.left) / (box.width / dayCount))));
    }

    function clearPick() {
        if (selection) {
            selection.remove();
            selection = null;
        }
        picking = null;
        pick.hidden = true;
    }

    function drawPick() {
        var from = Math.min(picking.start, picking.end);
        var to = Math.max(picking.start, picking.end);
        if (!selection) {
            selection = document.createElement('div');
            selection.className = 'mr-pl-selection';
            picking.background.parentNode.appendChild(selection);
        }
        selection.style.gridRow = rowOf(picking.background);
        selection.style.gridColumn = (2 + from) + ' / ' + (3 + to);
        var arrival = addDays(first, from);
        var departure = addDays(first, to + 1);
        var free = barsOn(rowOf(picking.background)).every(function (bar) {
            return bar.dataset.departure <= arrival || bar.dataset.arrival >= departure;
        });
        selection.classList.toggle('is-taken', !free);
        return { arrival: arrival, departure: departure, free: free };
    }

    function startPick(background, x) {
        clearPick();
        var day = dayAt(background, x);
        picking = { background: background, start: day, end: day, active: true };
        drawPick();
    }

    function extendPick(x) {
        if (picking && picking.active) {
            picking.end = dayAt(picking.background, x);
            drawPick();
        }
    }

    // A touch fires mouse events after it: the touch has already been handled.
    var lastTouch = 0;
    function fromTouch() {
        return Date.now() - lastTouch < 800;
    }

    function finishPick() {
        if (!picking || !picking.active) {
            return false;
        }
        picking.active = false;
        var chosen = drawPick();
        if (!chosen.free) {
            say(root.getAttribute('data-text-taken'), true);
            clearPick();
            return false;
        }
        var background = picking.background;
        var link = pick.querySelector('[data-mr-pick-link]');
        link.href = newUrl.replace('__ROOM__', background.dataset.room).replace('__UNIT__', background.dataset.unit)
            .replace('__ARRIVAL__', chosen.arrival).replace('__DEPARTURE__', chosen.departure);
        link.querySelector('span').textContent = root.getAttribute('data-text-new') + ' · ' + background.dataset.name
            + ' · ' + shortDate(chosen.arrival) + ' → ' + shortDate(chosen.departure);
        pick.hidden = false;
        var box = selection.getBoundingClientRect();
        var width = pick.offsetWidth;
        pick.style.left = Math.min(Math.max(8, box.left + box.width / 2 - width / 2), window.innerWidth - width - 8) + 'px';
        pick.style.top = Math.min(box.bottom + 6, window.innerHeight - pick.offsetHeight - 8) + 'px';
        link.focus();
        return true;
    }

    if (newUrl) {
        root.addEventListener('mousedown', function (event) {
            var background = event.target.closest('.mr-pl-rowbg[data-drop]');
            if (event.button !== 0 || !background || fromTouch()) {
                return;
            }
            event.preventDefault();
            startPick(background, event.clientX);
        });
        document.addEventListener('mousemove', function (event) {
            extendPick(event.clientX);
        });
        document.addEventListener('mouseup', function (event) {
            if (!fromTouch() && finishPick()) {
                event.stopPropagation();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                clearPick();
            }
        });
        document.addEventListener('mousedown', function (event) {
            if (!fromTouch() && !event.target.closest('.mr-pl-pick') && !event.target.closest('.mr-pl-rowbg[data-drop]')) {
                clearPick();
            }
        });
        root.querySelector('.mr-planning__scroll').addEventListener('scroll', function () {
            if (picking && !picking.active) {
                clearPick();
            }
        }, { passive: true });
    }

    root.addEventListener('drop', function (event) {
        if (!dragged || !target || !target.classList.contains('is-drop-ok')) {
            return;
        }
        event.preventDefault();
        moveTo(dragged, target);
    });

    // A long press takes a booking or starts choosing days; moving before it is a scroll.
    var press = null;
    var pressed = false;

    function endPress() {
        if (press) {
            window.clearTimeout(press.timer);
        }
        press = null;
    }

    root.addEventListener('pointerdown', function (event) {
        if (event.pointerType === 'mouse' || !event.isPrimary) {
            return;
        }
        lastTouch = Date.now();
        pressed = false;
        var bar = event.target.closest('.mr-pl-bar[draggable="true"]');
        var background = !bar && newUrl ? event.target.closest('.mr-pl-rowbg[data-drop]') : null;
        if (!bar && !background) {
            return;
        }
        endPress();
        var current = { id: event.pointerId, x: event.clientX, y: event.clientY, started: false };
        current.timer = window.setTimeout(function () {
            current.started = true;
            pressed = true;
            if (bar) {
                startDrag(bar);
            } else {
                startPick(background, current.x);
            }
            if (navigator.vibrate) {
                navigator.vibrate(15);
            }
        }, 400);
        press = current;
    });

    document.addEventListener('pointermove', function (event) {
        if (!press || event.pointerId !== press.id) {
            return;
        }
        if (!press.started) {
            if (Math.abs(event.clientX - press.x) > 10 || Math.abs(event.clientY - press.y) > 10) {
                endPress();
            }
            return;
        }
        lastTouch = Date.now();
        if (dragged) {
            aimAt(document.elementFromPoint(event.clientX, event.clientY));
        } else {
            extendPick(event.clientX);
        }
    });

    function release(event) {
        if (!press || event.pointerId !== press.id) {
            return;
        }
        var started = press.started;
        endPress();
        if (!started) {
            return;
        }
        lastTouch = Date.now();
        if (dragged) {
            if (event.type === 'pointerup' && target && target.classList.contains('is-drop-ok')) {
                moveTo(dragged, target);
            }
            endDrag();
        } else if (event.type !== 'pointerup' || !finishPick()) {
            clearPick();
        }
    }
    document.addEventListener('pointerup', release);
    document.addEventListener('pointercancel', release);

    // While a booking is taken, the finger neither scrolls nor opens the menu of a long press.
    document.addEventListener('touchmove', function (event) {
        if (press && press.started) {
            event.preventDefault();
        }
    }, { passive: false });
    root.addEventListener('contextmenu', function (event) {
        if (press || pressed) {
            event.preventDefault();
        }
    });
    // The end of a long press on a booking does not open it.
    root.addEventListener('click', function (event) {
        if (pressed) {
            pressed = false;
            if (event.target.closest('.mr-pl-bar')) {
                event.preventDefault();
            }
        }
    }, true);

    function moveTo(bar, background) {
        var previousRow = rowOf(bar);
        var previousUnit = bar.dataset.unit;
        // Moved at once, put back if the server refuses.
        bar.style.gridRowStart = rowOf(background);
        bar.setAttribute('data-row', rowOf(background));
        bar.dataset.unit = background.dataset.unit;
        fetch(root.getAttribute('data-xhr'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': root.getAttribute('data-csrf') || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ action: 'move', line: parseInt(bar.dataset.line, 10), unit: parseInt(background.dataset.unit, 10) })
        }).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (data) {
                if (!response.ok || !data || !data.success) {
                    throw new Error((data && data.error && data.error.message) || root.getAttribute('data-text-error'));
                }
                say(data.message);
            });
        }).catch(function (error) {
            bar.style.gridRowStart = previousRow;
            bar.setAttribute('data-row', previousRow);
            bar.dataset.unit = previousUnit;
            say(error.message, true);
        });
    }
})();

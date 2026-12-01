/*
 * Panda Multi Resorts - booking form of the administration
 * (module=booking&view=edit): rooms, services and activities added or
 * removed, room numbers and offers of the room chosen, sessions of the stay
 * of the activity chosen, and the amounts recomputed by the mr_booking_edit
 * XHR endpoint after each change. Nothing is saved before the form is sent.
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-mr-edit]');
    if (!form) {
        return;
    }

    var rooms = JSON.parse(form.getAttribute('data-rooms') || '{}');
    var plans = JSON.parse(form.getAttribute('data-plans') || '{}');
    var summary = form.querySelector('[data-mr-summary]');
    var warnings = form.querySelector('[data-mr-warnings]');
    var warningList = form.querySelector('[data-mr-warning-list]');
    var datesChanged = form.querySelector('[data-mr-dates-changed]');
    var initialDates = form.elements.arrival.value + '|' + form.elements.departure.value;
    var timer = null;
    var sequence = 0;
    var dirty = false;

    function option(value, label, selected) {
        var node = document.createElement('option');
        node.value = value;
        node.textContent = label;
        node.selected = !!selected;
        return node;
    }

    // Room numbers and offers of the room type chosen on a line.
    function fillRoom(line) {
        var type = line.querySelector('[data-mr-room-type]');
        var unit = line.querySelector('[data-mr-room-unit]');
        var plan = line.querySelector('[data-mr-room-plan]');
        var room = rooms[type.value] || { units: {}, plans: [] };
        var unitValue = unit.value;
        var planValue = plan.value;
        unit.textContent = '';
        unit.appendChild(option('auto', form.getAttribute('data-text-auto'), unitValue === 'auto'));
        Object.keys(room.units).forEach(function (number) {
            unit.appendChild(option(number, room.units[number], unitValue === number));
        });
        unit.appendChild(option('none', form.getAttribute('data-text-none'), unitValue === 'none'));
        if (!unit.value) {
            unit.value = 'auto';
        }
        plan.textContent = '';
        [0].concat(room.plans).forEach(function (id) {
            plan.appendChild(option(String(id), plans[id] || '#' + id, String(id) === planValue));
        });
        if (!plan.value) {
            plan.value = '0';
        }
    }

    // Lines keep consecutive indexes, as the server reads them in order.
    function renumber(kind) {
        form.querySelectorAll('[data-mr-lines="' + kind + '"] [data-mr-line]').forEach(function (line, index) {
            line.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(new RegExp('^' + kind + '\\[[^\\]]*\\]'), kind + '[' + index + ']');
            });
        });
    }

    function lines(kind) {
        return Array.prototype.slice.call(form.querySelectorAll('[data-mr-lines="' + kind + '"] [data-mr-line]'));
    }

    function add(kind) {
        var template = form.querySelector('[data-mr-template="' + kind + '"]');
        var holder = form.querySelector('[data-mr-lines="' + kind + '"]');
        var fragment = template.content.cloneNode(true);
        var line = fragment.querySelector('[data-mr-line]');
        holder.appendChild(fragment);
        if (kind === 'rooms') {
            fillRoom(line);
        }
        if (kind === 'services') {
            toggleTitle(line);
        }
        if (kind === 'activities') {
            // Its first session with places, once the sessions of the stay are known.
            line.setAttribute('data-mr-autoselect', '');
        }
        renumber(kind);
        var first = line.querySelector('select, input:not([type="hidden"])');
        if (first) {
            first.focus();
        }
        changed();
    }

    function toggleTitle(line) {
        var select = line.querySelector('[data-mr-service]');
        var title = line.querySelector('[data-mr-service-title]');
        if (select && title) {
            title.hidden = select.value !== '0';
        }
    }

    function showErrors(errors) {
        form.querySelectorAll('.is-invalid[data-mr-live-error]').forEach(function (field) {
            field.classList.remove('is-invalid');
            field.removeAttribute('data-mr-live-error');
            var next = field.closest('.mr-edit-field, [class*="col-"]');
            var message = next ? next.querySelector('.invalid-feedback[data-mr-live-error]') : null;
            if (message) {
                message.remove();
            }
        });
        Object.keys(errors).forEach(function (key) {
            // Live errors only on the prices and rooms, not on fields being typed.
            if (!/^(rooms|services|activities)\.|^(discount|due_now|departure)$/.test(key)) {
                return;
            }
            var parts = key.split('.');
            var name = parts.length === 3 ? parts[0] + '[' + parts[1] + '][' + parts[2] + ']' : parts[0];
            var field = form.querySelector('[name="' + name + '"]');
            if (!field || field.classList.contains('is-invalid')) {
                return;
            }
            field.classList.add('is-invalid');
            field.setAttribute('data-mr-live-error', '');
            var message = document.createElement('div');
            message.className = 'invalid-feedback d-block';
            message.setAttribute('data-mr-live-error', '');
            message.textContent = errors[key];
            var group = field.closest('.input-group') || field;
            group.insertAdjacentElement('afterend', message);
        });
    }

    function refresh() {
        var current = ++sequence;
        var data = new FormData(form);
        form.classList.add('is-busy');
        fetch(form.getAttribute('data-xhr'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': form.getAttribute('data-csrf') || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: data
        }).then(function (response) {
            return response.json();
        }).then(function (result) {
            if (current !== sequence || !result || result.error) {
                return;
            }
            lines('rooms').forEach(function (line, index) {
                var info = result.rooms[index];
                if (!info) {
                    return;
                }
                line.querySelector('[data-mr-amount]').placeholder = info.placeholder;
                line.querySelector('[data-mr-hint]').innerHTML = info.hint;
            });
            lines('services').forEach(function (line, index) {
                var info = result.services[index];
                if (info) {
                    line.querySelector('[data-mr-amount]').placeholder = info.placeholder;
                }
            });
            lines('activities').forEach(function (line, index) {
                var info = (result.activities || [])[index];
                var slot = line.querySelector('[data-mr-activity-slot]');
                if (!info || !slot) {
                    return;
                }
                line.querySelector('[data-mr-amount]').placeholder = info.placeholder;
                var value = slot.value;
                var empty = slot.options[0];
                slot.textContent = '';
                slot.appendChild(empty);
                info.sessions.forEach(function (choice) {
                    var node = option(choice.value, choice.label, choice.value === value);
                    node.setAttribute('data-full', choice.full ? '1' : '0');
                    slot.appendChild(node);
                });
                if (!slot.value && line.hasAttribute('data-mr-autoselect')) {
                    line.removeAttribute('data-mr-autoselect');
                    var open = info.sessions.filter(function (choice) {
                        return !choice.full;
                    })[0];
                    if (open) {
                        slot.value = open.value;
                        changed();
                    }
                }
            });
            summary.innerHTML = result.summary;
            warningList.textContent = '';
            result.warnings.forEach(function (text) {
                var item = document.createElement('li');
                item.textContent = text;
                warningList.appendChild(item);
            });
            warnings.hidden = result.warnings.length === 0;
            showErrors(result.errors || {});
        }).catch(function () {
            // The amounts are computed again on save.
        }).then(function () {
            if (current === sequence) {
                form.classList.remove('is-busy');
            }
        });
    }

    function changed() {
        dirty = true;
        window.clearTimeout(timer);
        timer = window.setTimeout(refresh, 350);
    }

    form.addEventListener('input', function (event) {
        if (event.target.matches('textarea, [name="firstname"], [name="lastname"], [name="company"], [name="address"], [name="postcode"], [name="city"], [name="country"], [name="phone"]')) {
            dirty = true;
            return;
        }
        if (event.target.matches('[data-mr-email]')) {
            var notify = form.querySelector('[data-mr-notify]');
            notify.disabled = !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(event.target.value.trim());
            if (notify.disabled) {
                notify.checked = false;
            }
            dirty = true;
            return;
        }
        changed();
    });

    form.addEventListener('change', function (event) {
        var target = event.target;
        if (target.matches('[data-mr-room-type]')) {
            fillRoom(target.closest('[data-mr-line]'));
        }
        if (target.matches('[data-mr-service]')) {
            toggleTitle(target.closest('[data-mr-line]'));
            target.closest('[data-mr-line]').querySelector('[data-mr-amount]').value = '';
        }
        if (target.matches('[data-mr-activity]')) {
            var activityLine = target.closest('[data-mr-line]');
            activityLine.querySelector('[data-mr-amount]').value = '';
            activityLine.querySelector('[data-mr-activity-slot]').value = '';
            activityLine.setAttribute('data-mr-autoselect', '');
        }
        if (target.matches('[name="arrival"], [name="departure"]')) {
            var typed = form.querySelectorAll('[data-mr-lines="rooms"] [data-mr-amount]');
            var anyTyped = Array.prototype.some.call(typed, function (field) {
                return field.value.trim() !== '';
            });
            datesChanged.hidden = !anyTyped || form.elements.arrival.value + '|' + form.elements.departure.value === initialDates;
        }
        if (target.matches('select, input[type="date"], input[type="number"], input[type="checkbox"]:not([name="notify"]):not([name="confirm_overbooking"])')) {
            changed();
        }
    });

    form.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button) {
            return;
        }
        if (button.hasAttribute('data-mr-add')) {
            add(button.getAttribute('data-mr-add'));
        } else if (button.hasAttribute('data-mr-remove')) {
            var line = button.closest('[data-mr-line]');
            var kind = line.getAttribute('data-mr-line');
            line.remove();
            renumber(kind);
            changed();
        } else if (button.hasAttribute('data-mr-apply-rate')) {
            button.closest('[data-mr-line]').querySelector('[data-mr-amount]').value = '';
            changed();
        } else if (button.hasAttribute('data-mr-reprice')) {
            form.querySelectorAll('[data-mr-lines="rooms"] [data-mr-amount], [data-mr-lines="services"] [data-mr-amount]').forEach(function (field) {
                field.value = '';
            });
            datesChanged.hidden = true;
            changed();
        }
    });

    var hotel = form.querySelector('[data-mr-hotel]');
    if (hotel) {
        hotel.addEventListener('change', function () {
            window.location.href = hotel.getAttribute('data-mr-hotel').replace('__HOTEL__', hotel.value);
        });
    }

    form.addEventListener('submit', function () {
        dirty = false;
        renumber('rooms');
        renumber('services');
        renumber('activities');
    });
    window.addEventListener('beforeunload', function (event) {
        if (dirty) {
            event.preventDefault();
            event.returnValue = form.getAttribute('data-text-leave');
        }
    });
})();

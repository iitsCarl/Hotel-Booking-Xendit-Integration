/*
 * Panda Multi Resorts - rates screen of the administration
 * (module=rate&view=list): selection in the calendar, side panel, season
 * copy and occupancy pricing forms. Every write goes through the mr_rates
 * XHR endpoint, then the page reloads.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-mr-rates]');
    if (!root) {
        return;
    }

    document.querySelectorAll('[data-mr-autosubmit] select').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form.submit();
        });
    });

    var configNode = document.getElementById('mr-rates-config');
    if (!configNode) {
        return;
    }
    var config = JSON.parse(configNode.textContent);
    var canEdit = root.classList.contains('is-editable');
    var FLASH_KEY = 'mr-rates-flash';
    var HISTORY_KEY = 'mr-rates-history';
    var FALLBACK = { people: 2, extra_adult: '0', extra_child: null, children: [] };
    var FIELDS = ['people', 'extra_adult', 'extra_child', 'children'];

    /* Texts, dates and amounts */

    function t(key, fallback) {
        var value = config.texts[key];
        return value && value !== key ? value : (fallback || key);
    }

    function sprintf(template) {
        var values = Array.prototype.slice.call(arguments, 1);
        var index = 0;
        return String(template).replace(/%(?:(\d+)\$)?[sd]/g, function (match, position) {
            var value = position ? values[position - 1] : values[index++];
            return value === undefined ? '' : String(value);
        });
    }

    function toDate(ymd) {
        return new Date(Date.UTC(+ymd.slice(0, 4), +ymd.slice(5, 7) - 1, +ymd.slice(8, 10)));
    }

    function toYmd(date) {
        return date.toISOString().slice(0, 10);
    }

    function addDays(ymd, days) {
        var date = toDate(ymd);
        date.setUTCDate(date.getUTCDate() + days);
        return toYmd(date);
    }

    function daysBetween(from, to) {
        return Math.round((toDate(to) - toDate(from)) / 86400000);
    }

    function isoWeekday(ymd) {
        return ((toDate(ymd).getUTCDay() + 6) % 7) + 1;
    }

    function isYmd(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value || '') && !isNaN(toDate(value));
    }

    var shortDate = new Intl.DateTimeFormat(config.locale, { day: 'numeric', month: 'short', timeZone: 'UTC' });
    var longDate = new Intl.DateTimeFormat(config.locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

    function formatRange(start, end) {
        if (start === end) {
            return longDate.format(toDate(start));
        }
        return (start.slice(0, 4) === end.slice(0, 4) ? shortDate.format(toDate(start)) : longDate.format(toDate(start)))
            + ' – ' + longDate.format(toDate(end));
    }

    function nightsText(count) {
        return sprintf(count > 1 ? t('MR_NIGHTS', '%d nights') : t('MR_NIGHT', '%d night'), count);
    }

    var decimalSeparator = (1.5).toLocaleString(config.locale).charAt(1) || '.';

    function inputAmount(value) {
        if (value === null || value === undefined || value === '') {
            return '';
        }
        var cents = Math.round(parseFloat(value) * 100);
        if (isNaN(cents)) {
            return '';
        }
        var text = cents % 100 === 0 ? String(cents / 100) : (cents / 100).toFixed(2);
        return text.replace('.', decimalSeparator);
    }

    function money(value) {
        var amount = inputAmount(value);
        if (amount === '') {
            return '';
        }
        return config.currency.after ? amount + ' ' + config.currency.sign : config.currency.sign + amount;
    }

    function brackets(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }
        if (typeof value === 'string') {
            try {
                value = JSON.parse(value);
            } catch (error) {
                return null;
            }
        }
        return Array.isArray(value) ? value : null;
    }

    function bracketsText(list) {
        if (!list || list.length === 0) {
            return t('MR_NO_CHILD_PRICES', 'No age bracket: children beyond the guests included pay the extra child price.');
        }
        return list.map(function (bracket) {
            return bracket.min + '–' + bracket.max + ' ' + t('MR_YEARS', 'years') + ' : ' + money(bracket.price);
        }).join(' · ');
    }

    function roomById(id) {
        for (var i = 0; i < config.rooms.length; i++) {
            if (config.rooms[i].id === id) {
                return config.rooms[i];
            }
        }
        return null;
    }

    function roomTitle(id) {
        var room = roomById(id);
        return room ? room.title : '#' + id;
    }

    /**
     * Occupancy pricing resolved through the given levels, the most specific
     * first, then the defaults.
     */
    function resolvePricing(levels) {
        var resolved = {};
        FIELDS.forEach(function (field) {
            resolved[field] = FALLBACK[field];
            for (var i = 0; i < levels.length; i++) {
                var value = levels[i] ? levels[i][field] : null;
                if (field === 'children') {
                    value = brackets(value);
                }
                if (value !== null && value !== undefined && value !== '') {
                    resolved[field] = value;
                    break;
                }
            }
        });
        return resolved;
    }

    /* Messages and requests */

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function showError(container, message) {
        var box = container.querySelector('[data-mr-error]');
        if (!box) {
            window.alert(message);
            return;
        }
        box.textContent = message;
        box.classList.toggle('d-none', !message);
        if (message) {
            box.scrollIntoView({ block: 'nearest' });
        }
    }

    function toast(message) {
        var node = el('div', 'mr-toast', message);
        node.setAttribute('role', 'status');
        document.body.appendChild(node);
        window.setTimeout(function () {
            node.classList.add('is-visible');
        }, 20);
        window.setTimeout(function () {
            node.classList.remove('is-visible');
            window.setTimeout(function () {
                node.remove();
            }, 400);
        }, 3500);
    }

    try {
        var flash = window.sessionStorage.getItem(FLASH_KEY);
        if (flash) {
            window.sessionStorage.removeItem(FLASH_KEY);
            toast(flash);
        }
    } catch (error) {
        // Storage unavailable: no confirmation message.
    }

    function reloadWith(message, url) {
        try {
            window.sessionStorage.setItem(FLASH_KEY, message);
        } catch (error) {
            // Storage unavailable: no confirmation message.
        }
        if (url) {
            window.location.href = url;
        } else {
            window.location.reload();
        }
    }

    function send(payload) {
        payload.hotel = config.hotel;
        return fetch(config.baseUrl + '/xhr/' + config.xhr, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': root.getAttribute('data-csrf') || '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        }).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (data) {
                if (!response.ok || !data || !data.success) {
                    throw new Error((data && data.error && data.error.message) || t('MR_ERROR_SAVE', 'The changes could not be saved.'));
                }
                return data;
            });
        });
    }

    function busy(button, state) {
        if (button) {
            button.disabled = state;
            button.classList.toggle('is-busy', state);
        }
    }

    /* Age brackets editor */

    function childrenEditor(container) {
        var inheritable = container.getAttribute('data-inheritable') === '1';
        var own = !inheritable;
        var inherited = [];
        var uid = 'mr-children-' + Math.random().toString(36).slice(2, 8);
        container.innerHTML = '';

        var head = el('div', 'd-flex align-items-center gap-2 mb-1');
        var toggle = null;
        if (inheritable) {
            var check = el('div', 'form-check mb-0');
            toggle = el('input', 'form-check-input');
            toggle.type = 'checkbox';
            toggle.id = uid;
            var label = el('label', 'form-check-label small fw-semibold', t('MR_OWN_CHILD_PRICES_LABEL', 'Own child prices by age'));
            label.htmlFor = uid;
            check.appendChild(toggle);
            check.appendChild(label);
            head.appendChild(check);
        } else {
            head.appendChild(el('span', 'small fw-semibold', t('MR_CHILD_PRICES', 'Child prices by age')));
        }
        var summary = el('p', 'form-text mt-0 mb-1');
        var list = el('div', 'mr-brackets');
        var add = el('button', 'btn btn-sm btn-link px-0', '+ ' + t('MR_ADD_BRACKET', 'Add an age bracket'));
        add.type = 'button';
        container.appendChild(head);
        container.appendChild(summary);
        container.appendChild(list);
        container.appendChild(add);

        function addRow(bracket) {
            var row = el('div', 'mr-bracket');
            var min = el('input', 'form-control form-control-sm');
            var max = el('input', 'form-control form-control-sm');
            [min, max].forEach(function (input) {
                input.type = 'number';
                input.min = '0';
                input.max = String(config.maxChildAge);
            });
            min.setAttribute('aria-label', t('MR_FROM_AGE', 'From age'));
            max.setAttribute('aria-label', t('MR_TO_AGE', 'To age'));
            var price = el('input', 'form-control form-control-sm');
            price.type = 'text';
            price.inputMode = 'decimal';
            price.setAttribute('aria-label', t('MR_EXTRA_CHILD', 'Extra child / night'));
            var remove = el('button', 'btn btn-sm btn-outline-secondary');
            remove.type = 'button';
            remove.title = t('MR_REMOVE', 'Remove');
            remove.innerHTML = '<i class="fa-light fa-xmark" aria-hidden="true"></i>';
            remove.addEventListener('click', function () {
                row.remove();
                refresh();
                container.dispatchEvent(new Event('input', { bubbles: true }));
            });
            if (bracket) {
                min.value = bracket.min;
                max.value = bracket.max;
                price.value = inputAmount(bracket.price);
            }
            row.appendChild(min);
            row.appendChild(el('span', 'text-muted', '–'));
            row.appendChild(max);
            row.appendChild(el('span', 'text-muted small', t('MR_YEARS', 'years')));
            var group = el('div', 'input-group input-group-sm');
            group.appendChild(price);
            group.appendChild(el('span', 'input-group-text', config.currency.sign));
            row.appendChild(group);
            row.appendChild(remove);
            list.appendChild(row);
        }

        function refresh() {
            list.hidden = !own;
            add.hidden = !own;
            if (!own) {
                summary.textContent = t('MR_INHERITED', 'Inherited') + ' : ' + (inherited === false ? t('MR_SEVERAL_VALUES', 'several values') : bracketsText(inherited));
            } else {
                summary.textContent = list.children.length === 0 ? bracketsText([]) : '';
            }
        }

        if (toggle) {
            toggle.addEventListener('change', function () {
                own = toggle.checked;
                if (own && list.children.length === 0 && inherited) {
                    inherited.forEach(addRow);
                }
                refresh();
            });
        }
        add.addEventListener('click', function () {
            addRow(null);
            refresh();
            list.lastChild.querySelector('input').focus();
        });

        return {
            /**
             * @param {Array|null} values Own brackets, null when inherited.
             * @param {Array|false} parent Inherited brackets, false when they differ.
             */
            set: function (values, parent) {
                inherited = parent === undefined ? [] : parent;
                list.innerHTML = '';
                own = !inheritable || values !== null;
                (values || []).forEach(addRow);
                if (toggle) {
                    toggle.checked = own;
                }
                refresh();
            },
            setInherited: function (parent) {
                inherited = parent;
                refresh();
            },
            value: function () {
                if (!own) {
                    return null;
                }
                var values = [];
                list.querySelectorAll('.mr-bracket').forEach(function (row) {
                    var inputs = row.querySelectorAll('input');
                    if (inputs[0].value !== '' || inputs[1].value !== '' || inputs[2].value !== '') {
                        values.push({ min: inputs[0].value, max: inputs[1].value, price: inputs[2].value });
                    }
                });
                return values;
            },
            disable: function () {
                container.querySelectorAll('input, button').forEach(function (node) {
                    node.disabled = true;
                });
            }
        };
    }

    /* Occupancy tab */

    root.querySelectorAll('[data-mr-profile]').forEach(function (profile) {
        var room = profile.getAttribute('data-room') === '' ? null : +profile.getAttribute('data-room');
        var editor = childrenEditor(profile.querySelector('[data-mr-children-editor]'));
        var own = brackets(profile.getAttribute('data-children'));
        editor.set(room === null ? (own || []) : own, resolvePricing([config.hotelPricing]).children);
        if (!canEdit) {
            editor.disable();
            return;
        }

        profile.addEventListener('submit', function (event) {
            event.preventDefault();
            var button = profile.querySelector('[type="submit"]');
            showError(profile, '');
            busy(button, true);
            send({
                action: 'save_profile',
                room: room,
                occupancy: {
                    people: profile.elements.people.value,
                    extra_adult: profile.elements.extra_adult.value,
                    extra_child: profile.elements.extra_child.value,
                    children: editor.value()
                }
            }).then(function () {
                reloadWith(t('MR_SAVED', 'Saved'));
            }).catch(function (error) {
                showError(profile, error.message);
                busy(button, false);
            });
        });
    });

    /* Seasons tab: history */

    var historyToggle = root.querySelector('[data-mr-history]');
    if (historyToggle) {
        try {
            historyToggle.checked = window.localStorage.getItem(HISTORY_KEY) === '1';
        } catch (error) {
            historyToggle.checked = false;
        }
        root.classList.toggle('mr-show-history', historyToggle.checked);
        historyToggle.addEventListener('change', function () {
            root.classList.toggle('mr-show-history', historyToggle.checked);
            try {
                window.localStorage.setItem(HISTORY_KEY, historyToggle.checked ? '1' : '0');
            } catch (error) {
                // Preference not kept.
            }
        });
    }

    var monthInput = root.querySelector('[data-mr-month]');
    if (monthInput) {
        monthInput.addEventListener('change', function () {
            if (/^\d{4}-\d{2}$/.test(monthInput.value)) {
                window.location.href = monthInput.getAttribute('data-mr-month').replace('__MONTH__', monthInput.value);
            }
        });
    }

    if (!canEdit) {
        return;
    }

    /* Side panel */

    var panelNode = document.getElementById('mr-panel');
    var form = document.getElementById('mr-panel-form');
    var panel = panelNode && window.bootstrap ? window.bootstrap.Offcanvas.getOrCreateInstance(panelNode) : null;
    var state = { mode: 'period', id: 0 };
    var sections = {};
    var panelEditor = null;
    var existing = form ? form.querySelector('[data-mr-existing]') : null;
    var roomBoxes = form ? Array.prototype.slice.call(form.querySelectorAll('input[name="rooms"]')) : [];
    var allRooms = config.rooms.map(function (room) {
        return room.id;
    });

    function selectedRooms() {
        return roomBoxes.filter(function (box) {
            return box.checked;
        }).map(function (box) {
            return +box.value;
        });
    }

    function sectionOn(name) {
        var section = sections[name];
        return !section.node.hidden && section.toggle.checked;
    }

    function setSection(name, on) {
        sections[name].toggle.checked = on;
        sections[name].node.classList.toggle('is-on', on);
    }

    function daysField(rule) {
        var box = form.querySelector('[data-mr-days="' + rule + '"]');
        return {
            mode: box.querySelector('[data-mr-days-mode]'),
            list: box.querySelector('[data-mr-days-list]'),
            chips: Array.prototype.slice.call(box.querySelectorAll('[data-mr-days-list] input'))
        };
    }

    function setDays(rule, days) {
        var field = daysField(rule);
        field.mode.value = days === null || days === undefined ? 'inherit' : (days.length === 0 ? 'any' : 'some');
        field.chips.forEach(function (chip) {
            chip.checked = Array.isArray(days) && days.indexOf(+chip.value) !== -1;
        });
        field.list.classList.toggle('d-none', field.mode.value !== 'some');
    }

    function daysValue(rule) {
        var field = daysField(rule);
        if (field.mode.value === 'inherit') {
            return null;
        }
        if (field.mode.value === 'any') {
            return [];
        }
        return field.chips.filter(function (chip) {
            return chip.checked;
        }).map(function (chip) {
            return +chip.value;
        });
    }

    /**
     * Same value in every selected calendar cell, false when they differ,
     * null when none is known.
     */
    function commonCellValue(rooms, start, end, read) {
        if (!config.cells || !isYmd(start) || !isYmd(end)) {
            return null;
        }
        var value;
        var found = false;
        for (var r = 0; r < rooms.length; r++) {
            var cells = config.cells[rooms[r]];
            if (!cells) {
                continue;
            }
            for (var date = start; date <= end; date = addDays(date, 1)) {
                if (!(date in cells)) {
                    continue;
                }
                var current = read(cells[date]);
                if (!found) {
                    value = current;
                    found = true;
                } else if (current !== value) {
                    return false;
                }
            }
        }
        return found ? value : null;
    }

    function placeholder(input, value) {
        input.placeholder = value === false ? t('MR_SEVERAL_VALUES', 'several values') : (value === null || value === undefined ? '' : String(value));
    }

    function refreshPlaceholders() {
        var rooms = state.mode === 'rate' ? [config.rates[state.id].room] : selectedRooms();
        var start = form.elements.start.value;
        var end = form.elements.end.value;

        if (state.mode === 'period') {
            var price = commonCellValue(rooms, start, end, function (cell) {
                return cell.price;
            });
            placeholder(form.elements.price, price === false ? false : (price === null ? '' : inputAmount(price / 100)));
            var minStay = commonCellValue(rooms, start, end, function (cell) {
                return cell.rules.min_stay;
            });
            placeholder(form.elements.min_stay, minStay === null ? '1' : minStay);
            var maxStay = commonCellValue(rooms, start, end, function (cell) {
                return cell.rules.max_stay;
            });
            placeholder(form.elements.max_stay, maxStay === null ? '∞' : maxStay);
        } else {
            placeholder(form.elements.price, '');
            placeholder(form.elements.min_stay, '');
            placeholder(form.elements.max_stay, '');
        }

        // Values a period inherits from the selected rooms.
        var resolved = rooms.map(function (roomId) {
            var room = roomById(roomId);
            return resolvePricing([room ? room.pricing : null, config.hotelPricing]);
        });
        var common = {};
        FIELDS.forEach(function (field) {
            common[field] = resolved.length === 0 ? FALLBACK[field] : resolved[0][field];
            for (var i = 1; i < resolved.length; i++) {
                if (JSON.stringify(resolved[i][field]) !== JSON.stringify(common[field])) {
                    common[field] = false;
                    break;
                }
            }
        });
        placeholder(form.elements.people, common.people);
        placeholder(form.elements.extra_adult, common.extra_adult === false ? false : inputAmount(common.extra_adult));
        placeholder(form.elements.extra_child, common.extra_child === false ? false : (common.extra_child === null ? t('MR_AS_ADULT', 'as adult') : inputAmount(common.extra_child)));
        panelEditor.inherited = common.children;

        var stock = 1;
        rooms.forEach(function (roomId) {
            var room = roomById(roomId);
            stock = Math.max(stock, room ? room.stock : 1);
        });
        form.elements.quantity.max = String(stock);
    }

    function refreshNights() {
        var start = form.elements.start.value;
        var end = form.elements.end.value;
        var node = form.querySelector('[data-mr-nights]');
        if (isYmd(start) && isYmd(end) && end >= start) {
            node.textContent = formatRange(start, end) + ' · ' + nightsText(daysBetween(start, end) + 1)
                + ' · ' + sprintf(t('MR_LAST_DEPARTURE', 'last departure %s'), shortDate.format(toDate(addDays(end, 1))));
        } else {
            node.textContent = '';
        }
    }

    function ruleChips(rule) {
        var chips = [];
        var days = function (list) {
            return list.map(function (day) {
                return config.weekdays[day];
            }).join(', ');
        };
        if (rule.min_stay !== null) {
            chips.push(sprintf(t('MR_RULE_MIN_STAY', 'Min. %d nights'), rule.min_stay));
        }
        if (rule.max_stay !== null) {
            chips.push(rule.max_stay > 0 ? sprintf(t('MR_RULE_MAX_STAY', 'Max. %d nights'), rule.max_stay) : t('MR_RULE_NO_MAX_STAY', 'No maximum stay'));
        }
        if (rule.closed_arrival !== null) {
            chips.push(rule.closed_arrival.length ? sprintf(t('MR_RULE_NO_ARRIVAL', 'No arrival: %s'), days(rule.closed_arrival)) : t('MR_RULE_ARRIVAL_ANY', 'Arrivals every day'));
        }
        if (rule.closed_departure !== null) {
            chips.push(rule.closed_departure.length ? sprintf(t('MR_RULE_NO_DEPARTURE', 'No departure: %s'), days(rule.closed_departure)) : t('MR_RULE_DEPARTURE_ANY', 'Departures every day'));
        }
        if (rule.stop_sell !== null) {
            chips.push(rule.stop_sell ? t('MR_STOP_SELL', 'Closed to sale') : t('MR_OPEN_SALE', 'Open to sale'));
        }
        return chips.join(' · ');
    }

    function actionButton(icon, title, attributes, danger) {
        var button = el('button', 'btn btn-sm ' + (danger ? 'btn-outline-danger' : 'btn-outline-secondary'));
        button.type = 'button';
        button.title = title;
        button.innerHTML = '<i class="fa-light fa-fw fa-' + icon + '" aria-hidden="true"></i>';
        Object.keys(attributes).forEach(function (name) {
            button.setAttribute(name, attributes[name]);
        });
        return button;
    }

    /**
     * Rates, rules and closings already set on the selected rooms and dates.
     */
    function refreshExisting() {
        existing.innerHTML = '';
        var start = form.elements.start.value;
        var end = form.elements.end.value;
        if (state.mode !== 'period' || !isYmd(start) || !isYmd(end) || end < start) {
            return;
        }
        var rooms = selectedRooms();
        var overlaps = function (item) {
            return item.start <= end && item.end >= start;
        };
        var byStart = function (a, b) {
            return a.start < b.start ? -1 : (a.start > b.start ? 1 : a.id - b.id);
        };
        var items = [];
        Object.keys(config.rates).map(function (id) {
            return config.rates[id];
        }).filter(function (rate) {
            return rooms.indexOf(rate.room) !== -1 && overlaps(rate);
        }).sort(byStart).forEach(function (rate) {
            items.push({
                icon: 'coins',
                item: rate,
                text: roomTitle(rate.room) + ' · ' + money(rate.price),
                edit: { 'data-mr-edit-rate': rate.id },
                type: 'rate'
            });
        });
        Object.keys(config.rules).map(function (id) {
            return config.rules[id];
        }).filter(function (rule) {
            return overlaps(rule) && (rule.rooms.length === 0 || rule.rooms.some(function (id) {
                return rooms.indexOf(id) !== -1;
            }));
        }).sort(byStart).forEach(function (rule) {
            items.push({
                icon: 'sliders',
                item: rule,
                text: (rule.rooms.length === 0 ? t('MR_ALL_ROOMS', 'All rooms') : rule.rooms.map(roomTitle).join(', ')) + ' · ' + ruleChips(rule),
                edit: { 'data-mr-edit-rule': rule.id },
                type: 'rule'
            });
        });
        Object.keys(config.closings).map(function (id) {
            return config.closings[id];
        }).filter(function (closing) {
            return rooms.indexOf(closing.room) !== -1 && overlaps(closing);
        }).sort(byStart).forEach(function (closing) {
            items.push({
                icon: 'door-closed',
                item: closing,
                text: roomTitle(closing.room) + ' · ' + sprintf(t('MR_ROOMS_CLOSED', '%d closed'), closing.quantity) + (closing.note ? ' · ' + closing.note : ''),
                edit: null,
                type: 'closing'
            });
        });
        if (items.length === 0) {
            return;
        }

        existing.appendChild(el('h3', 'h6 text-muted text-uppercase small mb-2', t('MR_ON_SELECTION', 'Already set on these dates')));
        var list = el('ul', 'list-unstyled mb-0');
        items.forEach(function (entry) {
            var line = el('li', 'mr-existing-item');
            var icon = el('i', 'fa-light fa-fw fa-' + entry.icon + ' text-muted');
            icon.setAttribute('aria-hidden', 'true');
            var body = el('div', 'flex-fill');
            body.appendChild(el('div', 'small fw-semibold', formatRange(entry.item.start, entry.item.end)));
            body.appendChild(el('div', 'small text-muted', entry.text));
            line.appendChild(icon);
            line.appendChild(body);
            if (entry.edit) {
                line.appendChild(actionButton('pen', t('MR_EDIT', 'Edit'), entry.edit, false));
            }
            line.appendChild(actionButton('trash-can', t('MR_DELETE', 'Delete'), { 'data-mr-delete': entry.type, 'data-ids': String(entry.item.id) }, true));
            list.appendChild(line);
        });
        existing.appendChild(list);
    }

    function refreshPanel() {
        refreshNights();
        refreshPlaceholders();
        panelEditor.editor.setInherited(panelEditor.inherited);
        refreshExisting();
    }

    /**
     * @param {string} mode period (selection or new period), rate or rule.
     */
    function openPanel(mode, options) {
        if (!panel) {
            return;
        }
        state = { mode: mode, id: options.id || 0 };
        form.reset();
        showError(form, '');
        form.querySelectorAll('details').forEach(function (details) {
            details.open = false;
        });

        roomBoxes.forEach(function (box) {
            box.checked = options.rooms.indexOf(+box.value) !== -1;
            box.disabled = mode === 'rate';
        });
        form.elements.start.value = options.start || '';
        form.elements.end.value = options.end || '';

        sections.price.node.hidden = mode === 'rule';
        sections.rules.node.hidden = mode === 'rate';
        sections.closing.node.hidden = mode !== 'period';
        Object.keys(sections).forEach(function (name) {
            sections[name].toggle.parentNode.hidden = mode !== 'period';
            setSection(name, (mode === 'rate' && name === 'price') || (mode === 'rule' && name === 'rules'));
        });
        setDays('closed_arrival', null);
        setDays('closed_departure', null);

        var title = t('MR_NEW_PERIOD', 'New period');
        var children = null;
        if (mode === 'period' && options.fromSelection) {
            title = t('MR_EDIT_SELECTION', 'Change the selection');
        } else if (mode === 'rate') {
            var rate = config.rates[state.id];
            title = t('MR_EDIT_RATE', 'Edit the rate');
            form.elements.price.value = inputAmount(rate.price);
            var weekdays = rate.weekdays || {};
            var hasWeekdays = false;
            for (var day = 1; day <= 7; day++) {
                form.elements['weekday_' + day].value = inputAmount(weekdays[day]);
                hasWeekdays = hasWeekdays || (weekdays[day] !== undefined && weekdays[day] !== null);
            }
            form.querySelector('[data-mr-weekdays-details]').open = hasWeekdays;
            form.elements.people.value = rate.occupancy.people === null ? '' : rate.occupancy.people;
            form.elements.extra_adult.value = inputAmount(rate.occupancy.extra_adult);
            form.elements.extra_child.value = inputAmount(rate.occupancy.extra_child);
            children = brackets(rate.occupancy.children);
            form.querySelector('[data-mr-occupancy-details]').open = rate.occupancy.people !== null || rate.occupancy.extra_adult !== null
                || rate.occupancy.extra_child !== null || children !== null;
        } else if (mode === 'rule') {
            var rule = config.rules[state.id];
            title = t('MR_EDIT_RULE', 'Edit the stay rule');
            form.elements.min_stay.value = rule.min_stay === null ? '' : rule.min_stay;
            form.elements.max_stay.value = rule.max_stay === null ? '' : rule.max_stay;
            setDays('closed_arrival', rule.closed_arrival);
            setDays('closed_departure', rule.closed_departure);
            form.elements.stop_sell.value = rule.stop_sell === null ? '' : (rule.stop_sell ? '1' : '0');
        }
        panelNode.querySelector('.offcanvas-title').textContent = title;
        panelEditor.editor.set(children, []);
        refreshPanel();
        panel.show();
    }

    function priceValue() {
        var weekdays = {};
        for (var day = 1; day <= 7; day++) {
            var value = form.elements['weekday_' + day].value.trim();
            if (value !== '') {
                weekdays[day] = value;
            }
        }
        return { price: form.elements.price.value, weekdays: weekdays };
    }

    function occupancyValue() {
        return {
            people: form.elements.people.value,
            extra_adult: form.elements.extra_adult.value,
            extra_child: form.elements.extra_child.value,
            children: panelEditor.editor.value()
        };
    }

    function rulesValue() {
        var stop = form.elements.stop_sell.value;
        return {
            min_stay: form.elements.min_stay.value,
            max_stay: form.elements.max_stay.value,
            closed_arrival: daysValue('closed_arrival'),
            closed_departure: daysValue('closed_departure'),
            stop_sell: stop === '' ? null : stop === '1'
        };
    }

    if (form && panel) {
        form.querySelectorAll('[data-mr-section]').forEach(function (node) {
            var name = node.getAttribute('data-mr-section');
            var toggle = node.querySelector('[data-mr-toggle]');
            sections[name] = { node: node, toggle: toggle };
            toggle.addEventListener('change', function () {
                node.classList.toggle('is-on', toggle.checked);
            });
            // Typing in a section applies it.
            var body = node.querySelector('.mr-section-body');
            ['input', 'change'].forEach(function (type) {
                body.addEventListener(type, function () {
                    if (!toggle.checked) {
                        setSection(name, true);
                    }
                });
            });
        });
        panelEditor = { editor: childrenEditor(form.querySelector('[data-mr-children-editor]')), inherited: [] };

        form.querySelectorAll('[data-mr-days-mode]').forEach(function (select) {
            select.addEventListener('change', function () {
                select.parentNode.querySelector('[data-mr-days-list]').classList.toggle('d-none', select.value !== 'some');
            });
        });
        roomBoxes.forEach(function (box) {
            box.addEventListener('change', refreshPanel);
        });
        [form.elements.start, form.elements.end].forEach(function (input) {
            input.addEventListener('change', function () {
                if (input === form.elements.start && isYmd(input.value) && (!isYmd(form.elements.end.value) || form.elements.end.value < input.value)) {
                    form.elements.end.value = input.value;
                }
                refreshPanel();
            });
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            showError(form, '');
            var payload = { start: form.elements.start.value, end: form.elements.end.value };
            if (state.mode === 'period') {
                if (!sectionOn('price') && !sectionOn('rules') && !sectionOn('closing')) {
                    showError(form, t('MR_ERROR_NOTHING', 'Choose what to change: price, stay rules or closing.'));
                    return;
                }
                payload.action = 'save_period';
                payload.rooms = selectedRooms();
                payload.price = sectionOn('price') ? priceValue() : null;
                payload.occupancy = sectionOn('price') ? occupancyValue() : null;
                payload.rules = sectionOn('rules') ? rulesValue() : null;
                payload.closing = sectionOn('closing') ? { quantity: form.elements.quantity.value, note: form.elements.note.value } : null;
            } else if (state.mode === 'rate') {
                payload.action = 'update_rate';
                payload.id = state.id;
                payload.price = priceValue();
                payload.occupancy = occupancyValue();
            } else {
                payload.action = 'update_rule';
                payload.id = state.id;
                payload.rooms = selectedRooms();
                payload.rules = rulesValue();
            }
            if (state.mode !== 'rate' && payload.rooms.length === 0) {
                showError(form, t('MR_ERROR_ROOMS', 'Select at least one room of the hotel.'));
                return;
            }

            var button = panelNode.querySelector('[data-mr-save]');
            busy(button, true);
            send(payload).then(function () {
                reloadWith(t('MR_SAVED', 'Saved'));
            }).catch(function (error) {
                showError(form, error.message);
                busy(button, false);
            });
        });
    }

    /* Calendar selection */

    var table = root.querySelector('[data-mr-calendar]');
    var anchor = null;
    var focus = null;
    var dragging = false;

    if (table && panel) {
        var bodyRows = Array.prototype.slice.call(table.tBodies[0].rows);
        var dates = Array.prototype.slice.call(table.tHead.querySelectorAll('th[data-date]')).map(function (th) {
            return th.getAttribute('data-date');
        });
        var lastCol = dates.length - 1;
        var lastRow = bodyRows.length - 1;

        var bounds = function () {
            return {
                r1: Math.min(anchor.row, focus.row),
                r2: Math.max(anchor.row, focus.row),
                c1: Math.min(anchor.col, focus.col),
                c2: Math.max(anchor.col, focus.col)
            };
        };
        var paint = function () {
            table.querySelectorAll('.is-selected').forEach(function (node) {
                node.classList.remove('is-selected');
            });
            if (!anchor || !focus) {
                return;
            }
            var b = bounds();
            for (var r = b.r1; r <= b.r2; r++) {
                for (var c = b.c1; c <= b.c2; c++) {
                    bodyRows[r].cells[c + 1].classList.add('is-selected');
                }
            }
        };
        var openSelection = function () {
            var b = bounds();
            openPanel('period', {
                rooms: bodyRows.slice(b.r1, b.r2 + 1).map(function (row) {
                    return +row.getAttribute('data-room');
                }),
                start: dates[b.c1],
                end: dates[b.c2],
                fromSelection: true
            });
        };
        var cellPosition = function (cell) {
            return { row: +cell.getAttribute('data-row'), col: +cell.getAttribute('data-col') };
        };

        table.addEventListener('pointerdown', function (event) {
            if (event.button !== 0) {
                return;
            }
            var cell = event.target.closest('td[data-col]');
            if (cell) {
                if (event.shiftKey && anchor) {
                    focus = cellPosition(cell);
                } else {
                    anchor = focus = cellPosition(cell);
                }
                dragging = true;
                paint();
                if (event.pointerType === 'mouse') {
                    event.preventDefault();
                }
                return;
            }
            var roomHead = event.target.closest('th[data-row]');
            var dayHead = event.target.closest('th[data-col]');
            if (roomHead) {
                var row = +roomHead.getAttribute('data-row');
                anchor = { row: event.shiftKey && anchor ? anchor.row : row, col: 0 };
                focus = { row: row, col: lastCol };
            } else if (dayHead) {
                var col = +dayHead.getAttribute('data-col');
                anchor = { row: 0, col: event.shiftKey && anchor ? anchor.col : col };
                focus = { row: lastRow, col: col };
            } else {
                return;
            }
            paint();
            openSelection();
        });
        document.addEventListener('pointermove', function (event) {
            if (!dragging || event.pointerType !== 'mouse') {
                return;
            }
            var target = document.elementFromPoint(event.clientX, event.clientY);
            var cell = target && target.closest ? target.closest('td[data-col]') : null;
            if (cell && table.contains(cell)) {
                var position = cellPosition(cell);
                if (position.row !== focus.row || position.col !== focus.col) {
                    focus = position;
                    paint();
                }
            }
        });
        document.addEventListener('pointerup', function () {
            if (dragging) {
                dragging = false;
                openSelection();
            }
        });
        document.addEventListener('pointercancel', function () {
            if (dragging) {
                dragging = false;
                anchor = focus = null;
                paint();
            }
        });
        panelNode.addEventListener('hidden.bs.offcanvas', function () {
            anchor = focus = null;
            paint();
        });
    }

    /* Buttons of the lists and of the panel */

    document.addEventListener('click', function (event) {
        var target = event.target;
        var remove = target.closest('[data-mr-delete]');
        if (remove) {
            event.preventDefault();
            var message = remove.getAttribute('data-confirm') === 'season'
                ? t('MR_CONFIRM_DELETE_SEASON', 'Delete the rates of all rooms for these dates?')
                : t('MR_CONFIRM_DELETE', 'Delete this item?');
            if (!window.confirm(message)) {
                return;
            }
            busy(remove, true);
            send({
                action: 'delete',
                type: remove.getAttribute('data-mr-delete'),
                ids: remove.getAttribute('data-ids').split(',').map(Number)
            }).then(function () {
                reloadWith(t('MR_DELETED', 'Deleted'));
            }).catch(function (error) {
                window.alert(error.message);
                busy(remove, false);
            });
            return;
        }

        var editRate = target.closest('[data-mr-edit-rate]');
        if (editRate) {
            var rate = config.rates[editRate.getAttribute('data-mr-edit-rate')];
            if (rate) {
                openPanel('rate', { id: rate.id, rooms: [rate.room], start: rate.start, end: rate.end });
            }
            return;
        }

        var editRule = target.closest('[data-mr-edit-rule]');
        if (editRule) {
            var rule = config.rules[editRule.getAttribute('data-mr-edit-rule')];
            if (rule) {
                openPanel('rule', { id: rule.id, rooms: rule.rooms.length ? rule.rooms : allRooms, start: rule.start, end: rule.end });
            }
            return;
        }

        if (target.closest('[data-mr-new-period]')) {
            var start = config.today;
            if (table) {
                var first = table.tHead.querySelector('th[data-date]').getAttribute('data-date');
                start = first > start ? first : start;
            }
            openPanel('period', { rooms: allRooms, start: start, end: addDays(start, 6) });
            return;
        }

        var copyButton = target.closest('[data-mr-copy-open]');
        if (copyButton) {
            openCopy(+copyButton.getAttribute('data-year'));
        }
    });

    /* Season copy */

    var copyNode = document.getElementById('mr-copy');
    var copyForm = copyNode ? copyNode.querySelector('[data-mr-copy-form]') : null;
    var copyModal = copyNode && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(copyNode) : null;

    function copyRooms() {
        return Array.prototype.slice.call(copyForm.querySelectorAll('input[name="rooms"]:checked')).map(function (box) {
            return +box.value;
        });
    }

    function alignTarget() {
        var source = copyForm.elements.source_start.value;
        var target = copyForm.elements.target_start.value;
        if (!copyForm.elements.align.checked || !isYmd(source) || !isYmd(target)) {
            return;
        }
        var shift = (isoWeekday(source) - isoWeekday(target) + 7) % 7;
        if (shift > 3) {
            shift -= 7;
        }
        if (shift !== 0) {
            copyForm.elements.target_start.value = addDays(target, shift);
        }
    }

    function refreshCopy() {
        var from = copyForm.elements.source_start.value;
        var to = copyForm.elements.source_end.value;
        var target = copyForm.elements.target_start.value;
        var preview = copyForm.querySelector('[data-mr-copy-preview]');
        if (!isYmd(from) || !isYmd(to) || !isYmd(target) || to < from) {
            preview.textContent = '';
            return;
        }
        var targetEnd = addDays(to, daysBetween(from, target));
        var rooms = copyRooms();
        var count = Object.keys(config.rates).filter(function (id) {
            var rate = config.rates[id];
            return rooms.indexOf(rate.room) !== -1 && rate.start <= to && rate.end >= from;
        }).length;
        preview.textContent = sprintf(t('MR_COPY_PREVIEW', 'New dates: %1$s · %2$d rate periods to copy'), formatRange(target, targetEnd), count);
        preview.classList.toggle('text-danger', count === 0);
    }

    function openCopy(year) {
        if (!copyModal) {
            return;
        }
        copyForm.reset();
        showError(copyForm, '');
        copyForm.elements.source_start.value = year + '-01-01';
        copyForm.elements.source_end.value = year + '-12-31';
        // 52 weeks later: same weekdays.
        copyForm.elements.target_start.value = addDays(year + '-01-01', 364);
        refreshCopy();
        copyModal.show();
    }

    if (copyForm) {
        ['source_start', 'target_start', 'align'].forEach(function (name) {
            copyForm.elements[name].addEventListener('change', function () {
                alignTarget();
                refreshCopy();
            });
        });
        copyForm.elements.source_end.addEventListener('change', refreshCopy);
        copyForm.querySelectorAll('input[name="rooms"]').forEach(function (box) {
            box.addEventListener('change', refreshCopy);
        });

        copyForm.addEventListener('submit', function (event) {
            event.preventDefault();
            showError(copyForm, '');
            var target = copyForm.elements.target_start.value;
            var button = copyForm.querySelector('[type="submit"]');
            busy(button, true);
            send({
                action: 'copy_season',
                source_start: copyForm.elements.source_start.value,
                source_end: copyForm.elements.source_end.value,
                target_start: target,
                rooms: copyRooms(),
                percent: copyForm.elements.percent.value || 0,
                rounding: copyForm.elements.rounding.value,
                rules: copyForm.elements.rules.checked,
                replace: copyForm.elements.replace.checked
            }).then(function (data) {
                var result = data.result || {};
                reloadWith(
                    sprintf(t('MR_COPY_DONE', '%1$d rate periods and %2$d stay rules copied'), result.rates || 0, result.rules || 0),
                    'module=rate&view=list&hotel=' + config.hotel + '&tab=seasons&year=' + target.slice(0, 4)
                );
            }).catch(function (error) {
                showError(copyForm, error.message);
                busy(button, false);
            });
        });
    }
})();

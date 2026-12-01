/*
 * Panda Multi Resorts front script. Every page works without it; the script
 * adds a range calendar to the stay dates, one age field per child, photo
 * galleries, and, on a hotel page, the choice of rooms with their guests,
 * priced again by the server at each change.
 */
(function () {
    'use strict';

    function format(text, value) {
        return String(text).replace(/%(d|s)/, value);
    }

    function pad(number) {
        return (number < 10 ? '0' : '') + number;
    }

    // Calendar dates are "Y-m-d" strings, read and written in local time.
    function toYmd(date) {
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    }

    function fromYmd(ymd) {
        return new Date(+ymd.slice(0, 4), +ymd.slice(5, 7) - 1, +ymd.slice(8, 10));
    }

    function addDays(ymd, days) {
        var date = fromYmd(ymd);
        date.setDate(date.getDate() + days);
        return toYmd(date);
    }

    function nightsBetween(from, to) {
        return Math.round((Date.UTC(+to.slice(0, 4), +to.slice(5, 7) - 1, +to.slice(8, 10))
            - Date.UTC(+from.slice(0, 4), +from.slice(5, 7) - 1, +from.slice(8, 10))) / 86400000);
    }

    function isYmd(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value || '');
    }

    function option(value, label, selected) {
        var element = document.createElement('option');
        element.value = String(value);
        element.textContent = label;
        element.selected = !!selected;
        return element;
    }

    function ageSelect(name, maxAge, placeholder, yearsText, value) {
        var select = document.createElement('select');
        if (name) {
            select.name = name;
        }
        select.required = true;
        select.appendChild(option('', placeholder, value === null));
        for (var age = 0; age <= maxAge; age++) {
            select.appendChild(option(age, format(yearsText, age), value === age));
        }
        return select;
    }

    /* Stay dates: one field with a range calendar ------------------------ */

    function initDates(block) {
        var arrival = block.querySelector('[data-mr-arrival]');
        var departure = block.querySelector('[data-mr-departure]');
        var pair = block.querySelector('.mr-field__pair');
        if (!window.flatpickr || !arrival || !departure || !pair) {
            return;
        }
        var language = (block.getAttribute('data-locale') || 'en').slice(0, 2).toLowerCase();
        var dateFormat;
        try {
            dateFormat = new Intl.DateTimeFormat(block.getAttribute('data-locale') || undefined, { weekday: 'short', day: 'numeric', month: 'short' });
        } catch (error) {
            dateFormat = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
        }
        var display = document.createElement('input');
        display.type = 'text';
        display.readOnly = true;
        display.className = 'mr-field__range';
        display.placeholder = block.getAttribute('data-placeholder') || '';
        display.id = arrival.id;
        arrival.removeAttribute('id');
        arrival.type = 'hidden';
        departure.type = 'hidden';
        pair.hidden = true;
        pair.parentNode.insertBefore(display, pair.nextSibling);
        block.classList.add('is-enhanced');

        function describe(dates) {
            if (dates.length === 0) {
                return '';
            }
            var start = toYmd(dates[0]);
            if (dates.length === 1) {
                return dateFormat.format(dates[0]) + ' → …';
            }
            var end = toYmd(dates[1]);
            if (end <= start) {
                end = addDays(start, 1);
            }
            var nights = nightsBetween(start, end);
            return dateFormat.format(fromYmd(start)) + ' → ' + dateFormat.format(fromYmd(end)) + ' · '
                + format(nights > 1 ? block.getAttribute('data-nights') : block.getAttribute('data-night'), nights);
        }

        function current() {
            return isYmd(arrival.value) && isYmd(departure.value) ? [arrival.value, departure.value] : [];
        }

        // Nights of the hotel that cannot be booked (hotel page): marked, not disabled, since a guest may leave that day.
        var marked = {};
        [['data-full-nights', 'is-full', 'data-full'], ['data-closed-nights', 'is-closed', 'data-closed']].forEach(function (kind) {
            var nights = [];
            try {
                nights = JSON.parse(block.getAttribute(kind[0]) || '[]');
            } catch (error) {
            }
            nights.forEach(function (night) {
                marked[night] = [kind[1], block.getAttribute(kind[2]) || ''];
            });
        });
        var hasMarks = Object.keys(marked).length > 0;

        var picker = window.flatpickr(display, {
            mode: 'range',
            onDayCreate: function (selected, value, instance, day) {
                var mark = hasMarks && day.dateObj ? marked[toYmd(day.dateObj)] : null;
                if (mark) {
                    day.classList.add('mr-night', mark[0]);
                    day.title = mark[1];
                }
            },
            onReady: function (selected, value, instance) {
                if (hasMarks && block.getAttribute('data-legend')) {
                    var legend = document.createElement('p');
                    legend.className = 'mr-calendar-legend';
                    var full = document.createElement('span');
                    full.className = 'mr-calendar-legend__full';
                    full.textContent = block.getAttribute('data-full') || '';
                    var closed = document.createElement('span');
                    closed.className = 'mr-calendar-legend__closed';
                    closed.textContent = block.getAttribute('data-closed') || '';
                    var note = document.createElement('small');
                    note.textContent = block.getAttribute('data-legend');
                    legend.appendChild(full);
                    legend.appendChild(closed);
                    legend.appendChild(note);
                    instance.calendarContainer.appendChild(legend);
                }
            },
            minDate: isYmd(arrival.min) ? arrival.min : 'today',
            defaultDate: current(),
            showMonths: window.matchMedia('(min-width: 768px)').matches ? 2 : 1,
            locale: window.flatpickr.l10ns && window.flatpickr.l10ns[language] ? language : 'default',
            disableMobile: true,
            onValueUpdate: function (dates) {
                display.value = describe(dates);
            },
            onChange: function (dates) {
                if (dates.length === 2) {
                    var start = toYmd(dates[0]);
                    var end = toYmd(dates[1]);
                    arrival.value = start;
                    departure.value = end > start ? end : addDays(start, 1);
                }
            },
            onClose: function (dates) {
                // A half-chosen range keeps the previous stay.
                if (dates.length < 2) {
                    picker.setDate(current(), false);
                }
                display.value = describe(picker.selectedDates);
            }
        });
        display.value = describe(picker.selectedDates);
    }

    /* Video (hotel, destination) ------------------------------------- */

    // The player of the provider only once the visitor plays the video.
    function initVideo(figure) {
        var button = figure.querySelector('[data-mr-video-play]');
        var embed = figure.getAttribute('data-mr-video') || '';
        if (!button || !/^https:\/\/(www\.youtube-nocookie\.com|player\.vimeo\.com)\//.test(embed)) {
            return;
        }
        button.addEventListener('click', function () {
            var frame = document.createElement('iframe');
            frame.src = embed + (embed.indexOf('?') >= 0 ? '&' : '?') + 'autoplay=1';
            frame.title = figure.getAttribute('data-title') || '';
            frame.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
            frame.allowFullscreen = true;
            frame.referrerPolicy = 'strict-origin-when-cross-origin';
            frame.className = 'mr-video__frame';
            button.replaceWith(frame);
            figure.classList.add('is-playing');
        });
    }

    /* Search form ------------------------------------------------------ */

    function initSearch(form) {
        var children = form.querySelector('[data-mr-children]');
        var ages = form.querySelector('[data-mr-ages]');
        var arrival = form.querySelector('[data-mr-arrival]');
        var departure = form.querySelector('[data-mr-departure]');

        // Without the calendar, the departure follows the arrival.
        if (arrival && departure) {
            arrival.addEventListener('change', function () {
                if (!isYmd(arrival.value)) {
                    return;
                }
                var next = addDays(arrival.value, 1);
                departure.min = next;
                if (!isYmd(departure.value) || departure.value < next) {
                    departure.value = next;
                }
            });
        }

        if (children && ages) {
            children.addEventListener('change', function () {
                var count = parseInt(children.value, 10) || 0;
                var fields = ages.querySelectorAll('.mr-search__age');
                for (var index = fields.length; index < count; index++) {
                    var label = document.createElement('label');
                    label.className = 'mr-search__age';
                    var text = document.createElement('span');
                    text.className = 'visually-hidden';
                    text.textContent = format(ages.getAttribute('data-label'), index + 1);
                    label.appendChild(text);
                    label.appendChild(ageSelect('ages[]', parseInt(ages.getAttribute('data-max-age'), 10), ages.getAttribute('data-placeholder'), ages.getAttribute('data-years') || '%d', null));
                    ages.appendChild(label);
                }
                for (var extra = fields.length - 1; extra >= count; extra--) {
                    fields[extra].remove();
                }
                ages.classList.toggle('d-none', count === 0);
                var first = ages.querySelector('select:invalid');
                if (first && count > fields.length) {
                    first.focus();
                }
            });
        }

        form.querySelectorAll('[data-mr-autosubmit]').forEach(function (field) {
            field.addEventListener('change', function () {
                if (form.requestSubmit) {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            });
        });
    }

    /* Rows of cards scrolled sideways (widgets) ---------------------------- */

    function initTrack(track) {
        var nav = document.querySelector('[data-mr-track-nav="' + track.id + '"]');
        if (!nav) {
            return;
        }
        var previous = nav.querySelector('[data-mr-track-prev]');
        var next = nav.querySelector('[data-mr-track-next]');
        var smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

        // As many whole cards as the row shows.
        function step() {
            var item = track.firstElementChild;
            var gap = parseFloat(window.getComputedStyle(track).columnGap) || 0;
            var width = item ? item.getBoundingClientRect().width + gap : track.clientWidth;
            return Math.max(1, Math.floor((track.clientWidth + gap) / width)) * width;
        }

        function update() {
            var end = track.scrollWidth - track.clientWidth;
            nav.hidden = end <= 2;
            // A row that does not scroll is centred.
            track.classList.toggle('is-static', end <= 2);
            previous.disabled = track.scrollLeft <= 2;
            next.disabled = track.scrollLeft >= end - 2;
        }

        previous.addEventListener('click', function () {
            track.scrollBy({left: -step(), behavior: smooth ? 'smooth' : 'auto'});
        });
        next.addEventListener('click', function () {
            track.scrollBy({left: step(), behavior: smooth ? 'smooth' : 'auto'});
        });
        track.addEventListener('scroll', update, {passive: true});
        window.addEventListener('resize', update);
        track.classList.add('is-ready');
        update();
    }

    /* Photo galleries ----------------------------------------------------- */

    function initGalleries() {
        var $ = window.jQuery;
        if (!$ || !$.fn || !$.fn.magnificPopup) {
            return;
        }
        $('[data-mr-gallery]').each(function () {
            $(this).magnificPopup({
                delegate: 'a',
                type: 'image',
                gallery: { enabled: true, preload: [0, 1] },
                image: { titleSrc: 'title' },
                mainClass: 'mfp-fade'
            });
        });
    }

    /* Room choice on a hotel page -------------------------------------- */

    function Selection(form) {
        this.form = form;
        this.url = form.getAttribute('data-url');
        this.csrf = form.getAttribute('data-csrf');
        this.texts = JSON.parse(form.getAttribute('data-texts') || '{}');
        this.maxAge = parseInt(form.getAttribute('data-max-age'), 10) || 17;
        this.partyAges = JSON.parse(form.getAttribute('data-ages') || '[]');
        this.sequence = 0;
        this.timer = null;
        this.loading = false;
        this.failed = false;
        this.bookable = !form.querySelector('[data-mr-book][disabled]');

        var self = this;
        form.addEventListener('change', function (event) {
            var target = event.target;
            if (target.matches('[data-mr-qty]')) {
                self.setQuantity(target);
            } else if (target.matches('[data-mr-children]')) {
                self.setChildren(target.closest('[data-mr-unit]'), parseInt(target.value, 10) || 0);
            } else if (!target.matches('[data-mr-adults], [data-mr-age]')) {
                return;
            }
            self.limit();
            self.schedule();
        });
        form.addEventListener('submit', function (event) {
            if (self.missingAges()) {
                event.preventDefault();
                var first = form.querySelector('[data-mr-age]:invalid');
                if (first) {
                    first.focus();
                }
            }
        });
        document.body.classList.add('has-mr-bar');
        this.limit();
    }

    Selection.prototype.units = function () {
        return Array.prototype.slice.call(this.form.querySelectorAll('[data-mr-unit]'));
    };

    Selection.prototype.room = function (element) {
        var card = element.closest('[data-mr-room]');
        return {
            units: parseInt(card.getAttribute('data-units'), 10) || 0,
            maxAdults: parseInt(card.getAttribute('data-max-adults'), 10) || 1,
            maxChildren: parseInt(card.getAttribute('data-max-children'), 10) || 0,
            maxPeople: parseInt(card.getAttribute('data-max-people'), 10) || 1
        };
    };

    // Rooms added or removed from the end of the rooms of an offer. The new
    // ones get their guests from the server.
    Selection.prototype.setQuantity = function (select) {
        var offer = select.closest('[data-mr-offer]');
        var container = offer.querySelector('[data-mr-units]');
        var units = container.querySelectorAll('[data-mr-unit]');
        var wanted = parseInt(select.value, 10) || 0;
        for (var index = units.length; index < wanted; index++) {
            container.appendChild(this.pendingUnit(offer));
        }
        for (var extra = units.length - 1; extra >= wanted; extra--) {
            units[extra].remove();
        }
        this.renumber();
    };

    Selection.prototype.pendingUnit = function (offer) {
        var unit = document.createElement('div');
        unit.className = 'mr-unit is-pending';
        unit.setAttribute('data-mr-unit', '');
        unit.setAttribute('data-auto', '1');
        unit.innerHTML = '<input type="hidden" data-field="room"><input type="hidden" data-field="plan">'
            + '<span class="mr-unit__label"><i class="fa-light fa-bed" aria-hidden="true"></i> </span>'
            + '<span class="mr-unit__loading" aria-hidden="true"><i class="fa-light fa-spinner-third fa-spin"></i></span>';
        unit.querySelector('[data-field="room"]').value = offer.getAttribute('data-room');
        unit.querySelector('[data-field="plan"]').value = offer.getAttribute('data-plan');
        return unit;
    };

    // Room numbers and field names follow the order of the page.
    Selection.prototype.renumber = function () {
        var self = this;
        this.units().forEach(function (unit, index) {
            var name = 'units[' + index + ']';
            var label = unit.querySelector('.mr-unit__label');
            if (label && label.lastChild && label.lastChild.nodeType === 3) {
                label.lastChild.nodeValue = ' ' + format(self.texts.room, index + 1);
            }
            unit.querySelectorAll('input[type="hidden"]').forEach(function (input) {
                var field = input.getAttribute('data-field') || (input.name.match(/\[(room|plan)\]$/) || [])[1];
                if (field) {
                    input.setAttribute('data-field', field);
                    input.name = name + '[' + field + ']';
                }
            });
            var adults = unit.querySelector('[data-mr-adults]');
            if (adults) {
                adults.name = name + '[adults]';
            }
            unit.querySelectorAll('[data-mr-age]').forEach(function (select) {
                select.name = name + '[ages][]';
            });
        });
    };

    Selection.prototype.setChildren = function (unit, count) {
        var ages = unit.querySelector('[data-mr-ages]');
        var selects = ages.querySelectorAll('[data-mr-age]');
        var free = this.freeAges();
        for (var index = selects.length; index < count; index++) {
            // A child of the search without a room keeps the age given.
            var select = ageSelect('', this.maxAge, this.texts.age, this.texts.ageYears, free.length ? free.shift() : null);
            select.setAttribute('data-mr-age', '');
            select.setAttribute('aria-label', this.texts.age);
            ages.appendChild(select);
        }
        for (var extra = selects.length - 1; extra >= count; extra--) {
            selects[extra].remove();
        }
        this.renumber();
        var empty = ages.querySelector('[data-mr-age]:invalid');
        if (empty) {
            empty.focus();
        }
    };

    // Ages of the searched children not given to a room yet.
    Selection.prototype.freeAges = function () {
        var free = this.partyAges.slice();
        this.form.querySelectorAll('[data-mr-age]').forEach(function (select) {
            var position = select.value === '' ? -1 : free.indexOf(parseInt(select.value, 10));
            if (position >= 0) {
                free.splice(position, 1);
            }
        });
        return free;
    };

    Selection.prototype.missingAges = function () {
        return !!this.form.querySelector('[data-mr-age]:invalid');
    };

    // A room type cannot be chosen more times than it has rooms left, and a
    // room cannot host more guests than it allows.
    Selection.prototype.limit = function () {
        var self = this;
        this.form.querySelectorAll('[data-mr-room]').forEach(function (card) {
            var selects = card.querySelectorAll('[data-mr-qty]');
            var available = parseInt(card.getAttribute('data-units'), 10) || 0;
            var total = 0;
            selects.forEach(function (select) {
                total += parseInt(select.value, 10) || 0;
            });
            selects.forEach(function (select) {
                var allowed = available - (total - (parseInt(select.value, 10) || 0));
                Array.prototype.forEach.call(select.options, function (item) {
                    item.disabled = parseInt(item.value, 10) > allowed;
                });
            });
        });
        this.units().forEach(function (unit) {
            var adults = unit.querySelector('[data-mr-adults]');
            var children = unit.querySelector('[data-mr-children]');
            if (!adults || !children) {
                return;
            }
            var room = self.room(unit);
            Array.prototype.forEach.call(adults.options, function (item) {
                item.disabled = parseInt(item.value, 10) + (parseInt(children.value, 10) || 0) > room.maxPeople;
            });
            Array.prototype.forEach.call(children.options, function (item) {
                item.disabled = parseInt(item.value, 10) + (parseInt(adults.value, 10) || 0) > room.maxPeople;
            });
        });
    };

    Selection.prototype.payload = function () {
        return {
            hotel: parseInt(this.form.getAttribute('data-hotel'), 10),
            arrival: this.form.getAttribute('data-arrival'),
            departure: this.form.getAttribute('data-departure'),
            adults: parseInt(this.form.getAttribute('data-adults'), 10),
            ages: this.partyAges,
            units: this.units().map(function (unit) {
                var auto = unit.hasAttribute('data-auto');
                return {
                    room: parseInt(unit.querySelector('[data-field="room"], input[name$="[room]"]').value, 10),
                    plan: parseInt(unit.querySelector('[data-field="plan"], input[name$="[plan]"]').value, 10),
                    adults: auto ? null : parseInt(unit.querySelector('[data-mr-adults]').value, 10),
                    ages: auto ? null : Array.prototype.map.call(unit.querySelectorAll('[data-mr-age]'), function (select) {
                        return parseInt(select.value, 10);
                    })
                };
            })
        };
    };

    Selection.prototype.schedule = function () {
        var self = this;
        window.clearTimeout(this.timer);
        this.setLoading(true);
        this.timer = window.setTimeout(function () {
            self.send();
        }, 200);
    };

    Selection.prototype.send = function () {
        var self = this;
        if (this.missingAges()) {
            // Prices depend on the age of each child: nothing to price yet.
            this.setLoading(false);
            this.refreshState();
            return;
        }
        var sequence = ++this.sequence;
        window.fetch(this.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': this.csrf
            },
            body: JSON.stringify(this.payload())
        }).then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok || !data || !Array.isArray(data.units)) {
                    throw new Error(data && data.error ? data.error : 'error');
                }
                return data;
            });
        }).then(function (data) {
            if (sequence === self.sequence) {
                self.failed = false;
                self.render(data);
                self.setLoading(false);
            }
        }).catch(function () {
            if (sequence === self.sequence) {
                // The booking page prices the rooms again anyway.
                self.failed = true;
                self.setLoading(false);
                self.refreshState();
            }
        });
    };

    Selection.prototype.setLoading = function (loading) {
        this.loading = loading;
        this.form.classList.toggle('is-loading', loading);
        this.refreshState();
    };

    Selection.prototype.refreshState = function () {
        var count = this.units().length;
        var missing = this.missingAges();
        var warning = this.form.querySelector('[data-mr-summary-unplaced]');
        var disabled = this.loading || missing || count === 0 || (!this.failed && !this.bookable);
        this.form.querySelectorAll('[data-mr-book]').forEach(function (button) {
            button.disabled = disabled;
        });
        if (warning && (missing || this.failed)) {
            warning.querySelector('span').textContent = missing ? this.texts.agesMissing : this.texts.error;
            warning.hidden = false;
        } else if (warning && this.unplaced !== undefined) {
            warning.querySelector('span').textContent = this.unplaced;
            warning.hidden = this.unplaced === '';
        }
    };

    Selection.prototype.render = function (data) {
        var self = this;
        var units = this.units();
        var same = units.length === data.units.length && data.units.every(function (unit, index) {
            var element = units[index];
            return +element.querySelector('[data-field="room"], input[name$="[room]"]').value === unit.room
                && +element.querySelector('[data-field="plan"], input[name$="[plan]"]').value === unit.plan;
        });

        if (same) {
            data.units.forEach(function (unit, index) {
                var element = units[index];
                if (element.hasAttribute('data-auto')) {
                    element.replaceWith(self.buildUnit(unit, element));
                } else {
                    self.fillUnit(element, unit);
                }
            });
        } else {
            // The server dropped rooms: the page shows what it priced.
            this.form.querySelectorAll('[data-mr-units]').forEach(function (container) {
                container.innerHTML = '';
            });
            data.units.forEach(function (unit) {
                var offer = self.form.querySelector('[data-mr-offer="' + unit.room + ':' + unit.plan + '"]');
                if (offer) {
                    offer.querySelector('[data-mr-units]').appendChild(self.buildUnit(unit, offer));
                }
            });
            this.form.querySelectorAll('[data-mr-offer]').forEach(function (offer) {
                offer.querySelector('[data-mr-qty]').value = String(offer.querySelectorAll('[data-mr-unit]').length);
            });
        }
        this.renumber();
        this.limit();

        this.form.querySelectorAll('[data-mr-summary-total]').forEach(function (element) {
            element.innerHTML = data.count > 0 ? data.total : '–';
        });
        this.form.querySelectorAll('[data-mr-summary-rooms]').forEach(function (element) {
            element.textContent = data.count > 0 ? data.rooms + ' · ' + data.guests : self.texts.noRoom;
        });
        var taxes = this.form.querySelector('[data-mr-summary-taxes]');
        if (taxes) {
            taxes.innerHTML = '';
            data.taxes.forEach(function (tax) {
                var item = document.createElement('li');
                var label = document.createElement('span');
                label.textContent = tax.label;
                var amount = document.createElement('span');
                amount.innerHTML = tax.amount;
                item.appendChild(label);
                item.appendChild(document.createTextNode(' '));
                item.appendChild(amount);
                taxes.appendChild(item);
            });
        }
        this.unplaced = data.unplaced;
        this.bookable = !!data.bookable;
    };

    // Guests, price and error of a room, from the server.
    Selection.prototype.fillUnit = function (element, unit) {
        element.querySelector('[data-mr-price]').innerHTML = unit.price;
        var error = element.querySelector('[data-mr-error]');
        error.textContent = unit.error || '';
        error.hidden = !unit.error;
        element.classList.toggle('has-error', !!unit.error);
    };

    Selection.prototype.buildUnit = function (unit, reference) {
        var room = this.room(reference);
        var texts = this.texts;
        var element = document.createElement('div');
        element.className = 'mr-unit';
        element.setAttribute('data-mr-unit', '');

        var roomInput = document.createElement('input');
        roomInput.type = 'hidden';
        roomInput.setAttribute('data-field', 'room');
        roomInput.value = unit.room;
        var planInput = document.createElement('input');
        planInput.type = 'hidden';
        planInput.setAttribute('data-field', 'plan');
        planInput.value = unit.plan;
        element.appendChild(roomInput);
        element.appendChild(planInput);

        var label = document.createElement('span');
        label.className = 'mr-unit__label';
        label.innerHTML = '<i class="fa-light fa-bed" aria-hidden="true"></i> ';
        label.appendChild(document.createTextNode(''));
        element.appendChild(label);

        var adultsField = document.createElement('label');
        adultsField.className = 'mr-unit__field';
        var adults = document.createElement('select');
        adults.setAttribute('data-mr-adults', '');
        for (var count = 1; count <= Math.max(1, room.maxAdults); count++) {
            adults.appendChild(option(count, String(count), count === unit.adults));
        }
        adultsField.appendChild(adults);
        adultsField.appendChild(document.createTextNode(' '));
        adultsField.appendChild(Object.assign(document.createElement('span'), { textContent: texts.adults }));
        element.appendChild(adultsField);

        var childrenField = document.createElement('label');
        childrenField.className = 'mr-unit__field';
        var children = document.createElement('select');
        children.setAttribute('data-mr-children', '');
        for (var number = 0; number <= Math.max(0, room.maxChildren); number++) {
            children.appendChild(option(number, String(number), number === unit.ages.length));
        }
        childrenField.appendChild(children);
        childrenField.appendChild(document.createTextNode(' '));
        childrenField.appendChild(Object.assign(document.createElement('span'), { textContent: texts.children }));
        element.appendChild(childrenField);

        var ages = document.createElement('span');
        ages.className = 'mr-unit__ages';
        ages.setAttribute('data-mr-ages', '');
        unit.ages.forEach(function (age) {
            var select = ageSelect('', this.maxAge, texts.age, texts.ageYears, age);
            select.setAttribute('data-mr-age', '');
            select.setAttribute('aria-label', texts.age);
            ages.appendChild(select);
        }, this);
        element.appendChild(ages);

        var price = document.createElement('strong');
        price.className = 'mr-unit__price';
        price.setAttribute('data-mr-price', '');
        element.appendChild(price);
        var error = document.createElement('span');
        error.className = 'mr-unit__error';
        error.setAttribute('data-mr-error', '');
        element.appendChild(error);

        this.fillUnit(element, unit);
        return element;
    };

    /* Booking form: services and payment method ------------------------ */

    // The chosen payment option is highlighted and the button says what happens.
    function syncPayment(form) {
        var checked = form.querySelector('input[name="payment"]:checked');
        form.querySelectorAll('.mr-payment-option').forEach(function (option) {
            option.classList.toggle('is-selected', !!checked && option.contains(checked));
        });
        var label = form.querySelector('[data-mr-submit] span');
        if (label && checked && checked.getAttribute('data-button')) {
            label.textContent = checked.getAttribute('data-button');
        }
    }

    function initPayment(form) {
        form.addEventListener('change', function (event) {
            if (event.target.matches('input[name="payment"]')) {
                syncPayment(form);
            }
        });
    }

    // Services, activities and promo code are sent at once; the activities,
    // the summary and the payment amounts are rendered again. Without script,
    // their forms reload the page.
    function initCheckout(summary) {
        var booking = document.querySelector('.mr-guest-form');
        var payment = document.querySelector('[data-mr-checkout-payment]');
        var extras = document.querySelector('[data-mr-extras]');
        var activities = document.querySelector('[data-mr-activities]');
        var total = document.querySelector('[data-mr-expected-total]');
        var timer = null;
        var sequence = 0;
        if (!window.fetch || !booking || !payment) {
            return;
        }

        function send(payload, fallback) {
            var chosen = booking.querySelector('input[name="payment"]:checked');
            var current = ++sequence;
            payload.payment = chosen ? chosen.value : '';
            summary.classList.add('is-loading');
            window.fetch(summary.getAttribute('data-url'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': summary.getAttribute('data-csrf')
                },
                body: JSON.stringify(payload)
            }).then(function (response) {
                return response.ok ? response.json() : Promise.reject(response.status);
            }).then(function (data) {
                if (current !== sequence) {
                    return;
                }
                summary.innerHTML = data.summary;
                payment.innerHTML = data.payment;
                if (activities && typeof data.activities === 'string') {
                    activities.innerHTML = data.activities;
                    if (data.error) {
                        var message = document.createElement('p');
                        message.className = 'mr-activities__error';
                        message.setAttribute('role', 'alert');
                        message.textContent = data.error;
                        activities.insertBefore(message, activities.querySelector('.mr-activities-list'));
                    }
                }
                if (total) {
                    total.value = String(data.total);
                }
                syncPayment(booking);
                summary.classList.remove('is-loading');
                var error = summary.querySelector('.mr-coupon__error');
                if (error && payload.coupon !== undefined) {
                    summary.querySelector('#mr-coupon-code').focus();
                }
            }).catch(function () {
                fallback.submit();
            });
        }

        if (extras) {
            extras.addEventListener('change', function (event) {
                var field = event.target.closest('[data-mr-extra]');
                if (!field) {
                    return;
                }
                var item = field.closest('.mr-extra');
                if (item) {
                    item.classList.toggle('is-chosen', field.type === 'checkbox' ? field.checked : parseInt(field.value, 10) > 0);
                }
                window.clearTimeout(timer);
                timer = window.setTimeout(function () {
                    var quantities = {};
                    extras.querySelectorAll('[data-mr-extra]').forEach(function (input) {
                        quantities[input.getAttribute('data-mr-extra')] = input.type === 'checkbox' ? (input.checked ? 1 : 0) : (parseInt(input.value, 10) || 0);
                    });
                    send({ extras: quantities }, extras);
                }, 150);
            });
        }

        if (activities) {
            activities.addEventListener('submit', function (event) {
                var form = event.target;
                if (form.matches('[data-mr-activity-form]')) {
                    event.preventDefault();
                    send({
                        activity_add: {
                            activity: form.querySelector('[name="activity"]').value,
                            slot: form.querySelector('[name="slot"]').value,
                            adults: form.querySelector('[name="adults"]') ? form.querySelector('[name="adults"]').value : 0,
                            children: form.querySelector('[name="children"]') ? form.querySelector('[name="children"]').value : 0
                        }
                    }, form);
                } else if (form.matches('[data-mr-activity-remove]')) {
                    event.preventDefault();
                    send({ activity_remove: form.querySelector('[name="key"]').value }, form);
                }
            });
        }

        summary.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.matches('[data-mr-coupon], [data-mr-coupon-remove]')) {
                return;
            }
            event.preventDefault();
            var input = form.querySelector('[name="coupon"]');
            send({ coupon: input ? input.value : '' }, form);
        });
    }

    // reCAPTCHA v3: the token is asked for when the form is sent, and the form
    // then sent again. Without an answer within a few seconds (script blocked,
    // slow network), it is sent without one and the server says why.
    var recaptchaLoading = false;

    function loadRecaptcha(key) {
        if (recaptchaLoading || window.grecaptcha) {
            return;
        }
        recaptchaLoading = true;
        var script = document.createElement('script');
        script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
        script.async = true;
        document.head.appendChild(script);
    }

    function whenRecaptcha(callback, attempts) {
        if (window.grecaptcha && typeof window.grecaptcha.ready === 'function') {
            window.grecaptcha.ready(callback);
        } else if (attempts > 0) {
            window.setTimeout(function () {
                whenRecaptcha(callback, attempts - 1);
            }, 100);
        }
    }

    function initRecaptcha(form) {
        var key = form.getAttribute('data-mr-recaptcha-key') || '';
        var action = form.getAttribute('data-mr-recaptcha') || '';
        var field = form.querySelector('input[name="mr_recaptcha"]');
        if (key === '' || !field) {
            return;
        }
        // Loaded at the first interaction, not on every page view.
        ['focusin', 'pointerdown'].forEach(function (type) {
            form.addEventListener(type, function () {
                loadRecaptcha(key);
            }, { once: true });
        });
        form.addEventListener('submit', function (event) {
            if (form.getAttribute('data-mr-recaptcha-done') === '1') {
                return;
            }
            event.preventDefault();
            loadRecaptcha(key);
            var submitter = event.submitter && event.submitter.form === form ? event.submitter : null;
            var sent = false;
            var send = function (token) {
                if (sent) {
                    return;
                }
                sent = true;
                field.value = typeof token === 'string' ? token : '';
                form.setAttribute('data-mr-recaptcha-done', '1');
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter || undefined);
                } else {
                    form.submit();
                }
            };
            window.setTimeout(send, 8000);
            whenRecaptcha(function () {
                window.grecaptcha.execute(key, { action: action }).then(send, function () {
                    send('');
                });
            }, 60);
        });
    }

    // A booking or a payment is sent once: sent again (double click, slow
    // network), it would find the cart already emptied by the booking.
    function sendOnce(form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }
            if (form.getAttribute('data-mr-sent') === '1') {
                event.preventDefault();
                return;
            }
            form.setAttribute('data-mr-sent', '1');
            form.setAttribute('aria-busy', 'true');
        });
    }

    // The places left of the session chosen on the booking form of an activity page.
    function initActivitySlot(select) {
        var hint = select.form ? select.form.querySelector('[data-mr-slot-left]') : null;
        if (!hint) {
            return;
        }
        var update = function () {
            var option = select.options[select.selectedIndex];
            var left = option ? parseInt(option.getAttribute('data-left') || '', 10) : NaN;
            hint.textContent = isNaN(left) || left < 1 ? '' : (hint.getAttribute('data-format') || '%d').replace('%d', String(left));
        };
        select.addEventListener('change', update);
        update();
    }

    // Back from the payment page, the page may come from the cache of the browser: its forms can be sent again.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            document.querySelectorAll('[data-mr-sent]').forEach(function (form) {
                form.removeAttribute('data-mr-sent');
                form.removeAttribute('aria-busy');
            });
            // A token is valid two minutes and once: a form sent again asks for another.
            document.querySelectorAll('[data-mr-recaptcha-done]').forEach(function (form) {
                form.removeAttribute('data-mr-recaptcha-done');
            });
        }
    });

    function init() {
        // Before sendOnce: the token is asked for first, then the form sent once.
        document.querySelectorAll('form[data-mr-recaptcha]').forEach(initRecaptcha);
        document.querySelectorAll('.mr-guest-form, .mr-pay-form').forEach(sendOnce);
        document.querySelectorAll('.mr-guest-form').forEach(initPayment);
        document.querySelectorAll('[data-mr-checkout-summary]').forEach(initCheckout);
        document.querySelectorAll('[data-mr-dates]').forEach(initDates);
        document.querySelectorAll('[data-mr-search]').forEach(initSearch);
        document.querySelectorAll('[data-mr-video]').forEach(initVideo);
        document.querySelectorAll('[data-mr-track]').forEach(initTrack);
        document.querySelectorAll('[data-mr-book-slot]').forEach(initActivitySlot);
        document.querySelectorAll('.mr-activity-book').forEach(sendOnce);
        document.querySelectorAll('[data-mr-selection]').forEach(function (form) {
            if (window.fetch && window.JSON) {
                new Selection(form);
            }
        });
        initGalleries();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

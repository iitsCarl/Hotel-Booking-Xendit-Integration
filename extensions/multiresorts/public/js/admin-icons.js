/*
 * Panda Multi Resorts administration: the icon of a facility is chosen in a
 * grid of the icons shipped by the extension, grouped by theme; the list of
 * facilities shows each icon. The select of the form stays the value sent.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    var options = JSON.parse((script && script.getAttribute('data-options')) || '{"groups":[]}');

    function icon(name) {
        var element = document.createElement('i');
        element.className = 'fa-light fa-fw fa-' + name;
        element.setAttribute('aria-hidden', 'true');
        return element;
    }

    function picker(select) {
        var grid = document.createElement('div');
        grid.className = 'mr-icon-picker admin-scroll';
        var buttons = [];

        function refresh() {
            buttons.forEach(function (button) {
                var active = button.getAttribute('data-icon') === select.value;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        function button(name, label) {
            var element = document.createElement('button');
            element.type = 'button';
            element.className = 'mr-icon-picker__icon';
            element.setAttribute('data-icon', name);
            element.title = label;
            element.setAttribute('aria-label', label);
            if (name === '') {
                element.classList.add('mr-icon-picker__none');
                element.textContent = '–';
            } else {
                element.appendChild(icon(name));
            }
            element.addEventListener('click', function () {
                select.value = name;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                refresh();
            });
            buttons.push(element);
            return element;
        }

        options.groups.forEach(function (group, index) {
            var title = document.createElement('div');
            title.className = 'mr-icon-picker__group';
            title.textContent = group.label;
            grid.appendChild(title);
            var row = document.createElement('div');
            row.className = 'mr-icon-picker__icons';
            if (index === 0) {
                row.appendChild(button('', options.none));
            }
            group.icons.forEach(function (name) {
                row.appendChild(button(name, name));
            });
            grid.appendChild(row);
        });

        select.classList.add('mr-icon-picker__select');
        // The grid takes the whole width of the form row, under the select.
        var column = select.closest('[class*="col-"]');
        if (column && column.parentNode.classList.contains('row')) {
            var wrapper = document.createElement('div');
            wrapper.className = 'col-12';
            wrapper.appendChild(grid);
            column.parentNode.insertBefore(wrapper, column.nextSibling);
        } else {
            select.parentNode.insertBefore(grid, select.nextSibling);
        }
        select.addEventListener('change', refresh);
        refresh();
    }

    function init() {
        document.querySelectorAll('select[name^="facility_icon_"], select[name^="service_icon_"]').forEach(function (select) {
            if (select.multiple || select.closest('.mr-icon-picker')) {
                return;
            }
            picker(select);
        });

        // List: the name of the icon gets its picture.
        document.querySelectorAll('table td').forEach(function (cell) {
            var name = cell.textContent.trim();
            if (cell.children.length === 0 && /^[a-z0-9-]+$/.test(name) && options.groups.some(function (group) {
                return group.icons.indexOf(name) >= 0;
            })) {
                cell.insertBefore(document.createTextNode(' '), cell.firstChild);
                cell.insertBefore(icon(name), cell.firstChild);
                cell.classList.add('mr-icon-cell');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

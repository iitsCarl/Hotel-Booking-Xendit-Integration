/**
 * Applications of hotel owners: accepting one asks for a confirmation first.
 */
(function () {
    'use strict';

    document.querySelectorAll('.mr-owners form[data-mr-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-mr-confirm'))) {
                event.preventDefault();
            }
        });
    });
})();

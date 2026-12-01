/*
 * Reviews of the hotels (module=hotel_review): confirmation of a deletion,
 * which cannot be undone.
 */
(function () {
    'use strict';

    var root = document.querySelector('.mr-reviews-admin');
    if (!root) {
        return;
    }

    root.querySelectorAll('form[data-mr-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-mr-confirm'))) {
                event.preventDefault();
            }
        });
    });
})();

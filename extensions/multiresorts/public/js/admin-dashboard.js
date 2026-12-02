/**
 * Dashboard of the administration: the card that starts the catalogue of a site without property
 * (AdminLinks::catalogStart()) comes first, under the messages of the screen. DevCarl CMS writes the
 * blocks of the extensions at the end of its dashboard, where an administrator who has just enabled
 * the extension would not look.
 */
(function () {
    var card = document.querySelector('.mr-catalog-start');
    var messages = document.querySelector('main .alert-container');
    if (!card || !messages) {
        return;
    }
    messages.parentNode.insertBefore(card, messages.nextSibling);
    card.classList.remove('mt-4');
    card.classList.add('mb-4');
})();

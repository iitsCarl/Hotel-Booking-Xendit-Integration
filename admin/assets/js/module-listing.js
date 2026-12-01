/*
 * Wide module listings: a scrollbar mirrored above the table, in sync with
 * the one below it, and the state classes that show the shadow of the pinned
 * Actions column while columns are hidden underneath (layout.css).
 */
(function () {
    'use strict';

    function initListingScroll(body) {
        var wrap = body.querySelector('.table-responsive');
        var top = body.querySelector('.module-listing-scroll-top');
        if (!wrap || !top || !top.firstElementChild) {
            return;
        }
        var spacer = top.firstElementChild;
        var table = wrap.querySelector('table');

        function update() {
            var maxScroll = wrap.scrollWidth - wrap.clientWidth;
            var hasOverflow = maxScroll > 1;
            spacer.style.width = wrap.scrollWidth + 'px';
            body.classList.toggle('has-overflow', hasOverflow);
            body.classList.toggle('is-at-end', !hasOverflow || wrap.scrollLeft >= maxScroll - 1);
        }

        wrap.addEventListener('scroll', function () {
            if (Math.abs(top.scrollLeft - wrap.scrollLeft) > 1) {
                top.scrollLeft = wrap.scrollLeft;
            }
            update();
        }, { passive: true });

        top.addEventListener('scroll', function () {
            if (Math.abs(wrap.scrollLeft - top.scrollLeft) > 1) {
                wrap.scrollLeft = top.scrollLeft;
            }
        }, { passive: true });

        if (window.ResizeObserver) {
            // The table widens when its thumbnails load, the container when the window changes.
            var observer = new ResizeObserver(update);
            observer.observe(wrap);
            if (table) {
                observer.observe(table);
            }
        } else {
            window.addEventListener('resize', update);
            window.addEventListener('load', update);
        }
        update();
    }

    function init() {
        document.querySelectorAll('.module-listing-card .card-body').forEach(initListingScroll);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

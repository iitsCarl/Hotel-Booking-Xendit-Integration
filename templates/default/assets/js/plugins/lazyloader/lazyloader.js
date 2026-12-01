(function ($) {
    'use strict';

    var instanceCounter = 0;

    $.lazyLoader = {
        defaults: {
            loader: 'get_data.php',
            total: 0,
            limit: 50,
            mode: 'scroll',
            more_caption: 'Load more',
            retry_caption: 'Retry',
            error_caption: 'Unable to load content.',
            finished_caption: 'All content has been loaded.',
            variables: '',
            isIsotope: false,
            start_page: 1,
            has_initial_content: false
        }
    };

    $.fn.extend({
        lazyLoader: function (settings) {
            return this.each(function () {
                var options = $.extend({}, $.lazyLoader.defaults, settings);
                options.more_caption = options.more_caption || $.lazyLoader.defaults.more_caption;
                options.retry_caption = options.retry_caption || $.lazyLoader.defaults.retry_caption;
                options.error_caption = options.error_caption || $.lazyLoader.defaults.error_caption;
                options.finished_caption = typeof options.finished_caption === 'string'
                    ? options.finished_caption
                    : $.lazyLoader.defaults.finished_caption;
                options.isIsotope = options.isIsotope === true || options.isIsotope === 'true';
                options.has_initial_content = options.has_initial_content === true
                    || options.has_initial_content === 'true';
                var $element = $(this);
                var limit = Math.max(1, parseInt(options.limit, 10) || 1);
                var total = Math.max(0, parseInt(options.total, 10) || 0);
                var totalPages = Math.ceil(total / limit);
                var offset = Math.max(1, parseInt(options.start_page, 10) || 1);
                var mode = options.mode === 'click' ? 'click' : 'scroll';
                var namespace = '.lazyLoader' + (++instanceCounter);
                var loading = false;
                var finished = totalPages === 0 || offset > totalPages;

                var $liveRegion = $('<span>', {
                    'class': 'visually-hidden',
                    'aria-live': 'polite'
                }).appendTo($element);
                var $moreWrapper = $('<div>', {
                    'class': 'lazy-more-wrapper'
                }).appendTo($element);
                var $spinner = $('<div>', {
                    'class': 'lazy-img-loading',
                    'aria-hidden': 'true'
                }).appendTo($moreWrapper);
                var $error = $('<div>', {
                    'class': 'lazy-load-error alert alert-warning py-2 mb-2',
                    'role': 'alert'
                }).hide().appendTo($moreWrapper);
                var $moreButton = $('<button>', {
                    'class': 'lazy-more-btn btn btn-secondary',
                    'type': 'button',
                    'text': options.more_caption
                }).appendTo($moreWrapper);

                function loadPlugins() {
                    var $imageLinks = $element.find('a.image-link');
                    if ($imageLinks.length && $.fn.magnificPopup) {
                        $imageLinks.magnificPopup({
                            type: 'image',
                            mainClass: 'mfp-with-zoom',
                            gallery: {
                                enabled: true
                            },
                            zoom: {
                                enabled: true
                            }
                        });
                    }

                    var $imageContainers = $element.find('.img-container');
                    if ($imageContainers.length && $.fn.imagefill) {
                        $imageContainers.imagefill();
                    }
                }

                function stopScrollListener() {
                    $(window).off('scroll' + namespace);
                }

                function markFinished() {
                    finished = true;
                    loading = false;
                    stopScrollListener();
                    $element.removeClass('loading has-more').attr('aria-busy', 'false');
                    $moreWrapper.remove();
                    $liveRegion.text(options.finished_caption);
                }

                function showNextControl() {
                    if (finished || offset > totalPages) {
                        markFinished();
                        return;
                    }

                    $error.hide().empty();
                    $moreButton.text(options.more_caption).prop('disabled', false);
                    $spinner.toggle(mode === 'scroll' && loading);
                    $element.toggleClass('has-more', mode === 'click').removeClass('loading');
                    $moreWrapper.toggle(mode === 'click');
                }

                function showError() {
                    loading = false;
                    $element.removeClass('loading').addClass('has-more').attr('aria-busy', 'false');
                    $spinner.hide();
                    $error.text(options.error_caption).show();
                    $moreButton.text(options.retry_caption).prop('disabled', false).show();
                    $moreWrapper.show();
                    $liveRegion.text(options.error_caption);
                }

                function insertContent(html) {
                    var $items = $(html);
                    if (!$items.length) {
                        markFinished();
                        return;
                    }

                    if (options.isIsotope && $.fn.isotope) {
                        $items.insertBefore($moreWrapper);
                        $items.imagesLoaded(function () {
                            if ($element.data('isotope-ready')) {
                                $element.isotope('appended', $items).isotope('layout');
                            }
                            loadPlugins();
                        });
                    } else {
                        $items.hide().insertBefore($moreWrapper).fadeIn(300);
                        loadPlugins();
                    }

                    offset++;
                    loading = false;
                    $element.attr('aria-busy', 'false');

                    if (offset > totalPages) {
                        markFinished();
                    } else {
                        showNextControl();
                    }
                }

                function loadContent() {
                    if (loading || finished || offset > totalPages) {
                        return;
                    }

                    loading = true;
                    $error.hide().empty();
                    $moreButton.prop('disabled', true);
                    $spinner.show();
                    $moreWrapper.show();
                    $element.addClass('loading').removeClass('has-more').attr('aria-busy', 'true');

                    var requestData = 'offset=' + encodeURIComponent(offset)
                        + '&limit=' + encodeURIComponent(limit)
                        + '&ajax=1';
                    if (options.variables) {
                        requestData += '&' + String(options.variables).replace(/^&+/, '');
                    }

                    $.ajax({
                        url: options.loader,
                        type: 'post',
                        data: requestData,
                        dataType: 'json'
                    }).done(function (data) {
                        if (!data || typeof data.html !== 'string') {
                            showError();
                            return;
                        }

                        if ($.trim(data.html) === '') {
                            markFinished();
                            return;
                        }

                        insertContent(data.html);
                    }).fail(function () {
                        showError();
                    });
                }

                function checkScrollPosition() {
                    if (mode !== 'scroll' || loading || finished) {
                        return;
                    }

                    var viewportBottom = $(window).scrollTop() + $(window).height();
                    var elementBottom = $element.offset().top + $element.outerHeight();
                    if (viewportBottom >= elementBottom) {
                        loadContent();
                    }
                }

                $moreButton.on('click', function () {
                    loadContent();
                });

                if (finished) {
                    markFinished();
                    return;
                }

                if (mode === 'scroll') {
                    $(window).on('scroll' + namespace, checkScrollPosition);
                }

                if (options.has_initial_content) {
                    loadPlugins();
                    showNextControl();
                    if (mode === 'scroll') {
                        checkScrollPosition();
                    }
                } else {
                    loadContent();
                }
            });
        }
    });
})(jQuery);

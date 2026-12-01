/* =================================================================
* Scrolling
*/
$(window).on('onscroll scrollstart touchmove', function(){
    $(window).trigger('scroll');
});
$(window).on('resize', function(){
    setTimeout(function(){
        $(window).trigger('scroll');
    }, 500);
});

function loadBackgroundImage($obj) {
    const screenWidth = $(window).width();
    let backgroundImage;

    if (screenWidth <= 768) {
        backgroundImage = $obj.attr('data-bg-small') || $obj.attr('data-bg');
    } else if (screenWidth <= 1600) {
        backgroundImage = $obj.attr('data-bg-medium') || $obj.attr('data-bg');
    } else {
        backgroundImage = $obj.attr('data-bg');
    }

    if (backgroundImage) {
        $obj.css('background-image', 'url(' + backgroundImage + ')');
    }
}

(function($) {
    "use strict";

    var isMobile = false;

    function checkIfMobile() {
        const userAgent = navigator.userAgent || navigator.vendor || window.opera;
        const mobileRegex = /android|webos|iphone|ipad|ipod|blackberry|iemobile|opera mini/i;
        const isMobileWidth = window.innerWidth <= 768;
        isMobile = mobileRegex.test(userAgent) || isMobileWidth;
        return isMobile;
    }

    isMobile = checkIfMobile();

    $(document).ready(function(){
        'use strict';
        
        /* =================================================================
        * Scroll
        */
        $('a#toTop').on('click', function(e){
            e.defaultPrevented;
            $('html, body').animate({scrollTop: '0px'});
            return false;
        });
        $('body').bind('touchmove', function(e){
            $(window).trigger('scroll');
        });
        $(window).on('onscroll scrollstart touchmove', function(){
            $(window).trigger('scroll');
        });
        $(window).scroll(function(){
            var scroll_1 = $('html, body').scrollTop();
            var scroll_2 = $('body').scrollTop();
            var scrolltop = scroll_1;
            if(scroll_1 == 0) scrolltop = scroll_2;
            
            if(scrolltop >= 200) $('a#toTop').css({bottom: '30px'});
            else $('a#toTop').css({bottom: '-40px'});
            if(scrolltop > 100) $('.navbar-fixed-top').addClass('fixed');
            else $('.navbar-fixed-top').removeClass('fixed');
        });
        $(window).trigger('scroll');
        
        /* =================================================================
        * TEXT-CENTER
        */
        $('[style*="text-align"]').each(function() {
            const style = (this.getAttribute('style') || '').replace(/\s+/g, '');
            if (style.includes('text-align:center')) 
                this.classList.add('text-center');
        });

        /* =================================================================
        * COOKIES
        */

        var COOKIE_NAME = 'consent_prefs';
        var COOKIE_DAYS = 180;
        var COOKIE_PATH = '/';
        var COOKIE_DOMAIN = window.location.hostname;
        var COOKIE_SECURE = (location.protocol === 'https:');
        // In the frame of another site (the live preview of a marketplace), a cookie is only kept
        // marked None and kept apart for that site: Safari and private windows refuse the others,
        // and the banner would come back on every page.
        var COOKIE_FRAMED = COOKIE_SECURE && window.self !== window.top;
        var defaultPrefs = { necessary: true, analytics: false, marketing: false };

        function savePrefs(prefs) {
            Cookies.set(COOKIE_NAME, JSON.stringify(prefs), {
                expires: COOKIE_DAYS,
                path: COOKIE_PATH,
                domain: COOKIE_DOMAIN,
                sameSite: COOKIE_FRAMED ? 'None' : 'Lax',
                secure: COOKIE_SECURE,
                partitioned: COOKIE_FRAMED
            });
        }

        function getPrefs() {
            var raw = Cookies.get(COOKIE_NAME);
            try { return raw ? JSON.parse(raw) : null; }
            catch (e) { return null; }
        }

        function applyPrefs(prefs) {
            $('script[type="text/plain"][data-consent]').each(function () {
                var need = $(this).attr('data-consent');
                if (need && prefs[need] === true) {
                    var s = document.createElement('script');
                    var src = $(this).attr('data-src') || $(this).attr('src');
                    if (src) { s.src = src; }
                    else { s.text = $(this).text(); }
                    var asyncAttr = $(this).attr('data-async'); if (asyncAttr) s.async = (asyncAttr !== 'false');
                    var deferAttr = $(this).attr('data-defer'); if (deferAttr) s.defer = (deferAttr !== 'false');

                    this.parentNode.insertBefore(s, this.nextSibling);
                    $(this).attr('type', 'text/loaded');
                }
            });
        }

        function openBanner() { $('#cookie-banner').removeClass('d-none'); }
        function closeBanner() { $('#cookie-banner').addClass('d-none'); }
        function openModal() { $('#cookie-modal').removeClass('d-none'); }
        function closeModal() { $('#cookie-modal').addClass('d-none'); }
        function showOpener() { $('#cookie-open').removeClass('d-none'); }

        var prefs = getPrefs();
        if (!prefs) {
            openBanner();
        } else {
            applyPrefs(prefs);
            showOpener();
        }

        $('#cookie-accept-all').on('click', function () {
            var p = { necessary: true, analytics: true, marketing: true };
            savePrefs(p);
            applyPrefs(p);
            closeBanner();
            showOpener();
        });

        $('#cookie-reject-all').on('click', function () {
            var p = { necessary: true, analytics: false, marketing: false };
            savePrefs(p);
            closeBanner();
            showOpener();
        });

        $('#cookie-customize').on('click', function () {
            var p = getPrefs() || defaultPrefs;
            $('#consent-analytics').prop('checked', !!p.analytics);
            $('#consent-marketing').prop('checked', !!p.marketing);
            closeBanner();
            openModal();
        });

        $('#cookie-save').on('click', function () {
            var p = {
                necessary: true,
                analytics: $('#consent-analytics').is(':checked'),
                marketing: $('#consent-marketing').is(':checked')
            };
            savePrefs(p);
            applyPrefs(p);
            closeModal();
            showOpener();
        });

        $('#cookie-cancel').on('click', function () {
            closeModal();
            if (!getPrefs()) openBanner();
        });

        $('#cookie-open').on('click', function () {
            var p = getPrefs() || defaultPrefs;
            $('#consent-analytics').prop('checked', !!p.analytics);
            $('#consent-marketing').prop('checked', !!p.marketing);
            openModal();
        });

        /* =================================================================
        * Mobile Menu
        */
        if($('#mobile-menu').length){
            $('#mobile-menu').meanmenu({
                meanMenuContainer: '.mobile-menu',
                meanScreenWidth: '1199',
                meanExpand: ['<i class="fal fa-plus"></i>'],
                meanContract: ['<i class="fal fa-minus"></i>'],
            });
            var appendSecondaryMenuToMobile = function () {
                var $mobileList = $('.mobile-menu .mean-nav > ul').first();
                var $secondaryItems = $('#secondary-menu > ul > li').clone();

                if ($mobileList.length && $secondaryItems.length && !$mobileList.find('.menu-item-secondary').length) {
                    $secondaryItems.addClass('menu-item-secondary');
                    $mobileList.append($secondaryItems);
                }
            };

            $(window).on('load', function () {
                appendSecondaryMenuToMobile();
            });

            $(window).on('resize', function () {
                appendSecondaryMenuToMobile();
            });
        }

        /* =================================================================
        * Sidebar
        */
        $('.sidebar-toggle-btn').on('click', function() {
            $('.sidebar__area').addClass('sidebar-opened');
            $('.body-overlay').addClass('opened');
        });
        $('.sidebar__close-btn').on('click', function() {
            $('.sidebar__area').removeClass('sidebar-opened');
            $('.body-overlay').removeClass('opened');
        });

        /* =================================================================
        * Side Info
        */
        $('.side-info-close,.offcanvas-overlay').on('click', function() {
            $('.side-info').removeClass('info-open');
            $('.offcanvas-overlay').removeClass('overlay-open');
        });
        $('.side-toggle').on('click', function() {
            $('.side-info').addClass('info-open');
            $('.offcanvas-overlay').addClass('overlay-open');
        });

        $('.offset__btn').on('click', function() {
            $('.offset-content-wrapper').addClass('offset-show');
        });
        $('.offset-content-close').on('click', function() {
            $('.offset-content-wrapper').removeClass('offset-show');
        });

        /* =================================================================
        * Search
        */
        $('.search-open-btn').on('click', function() {
            $('.search__popup').addClass('search-opened');
        });
        $('.search-close-btn').on('click', function() {
            $('.search__popup').removeClass('search-opened');
        });

        /* =================================================================
        * Sticky Menu
        */
        var stickyActive = false;

        function getHeader() {
            return document.querySelector('header.header-wrap');
        }

        function updateStickyState() {
            var header = getHeader();
            if (!header) return;

            var shouldBeSticky = window.innerWidth > 767 && window.scrollY > 100;
            var isSticky = header.classList.contains('sticky');

            if (shouldBeSticky && !isSticky) {
                header.classList.add('sticky');
                stickyActive = true;
            } else if (!shouldBeSticky && isSticky) {
                header.classList.remove('sticky');
                stickyActive = false;
            }
        }

        window.addEventListener('scroll', function () {
            updateStickyState();
        });

        $('.search-btn').on('click', function() {
            $('.search-box').toggleClass('show');
        });

        /* =================================================================
        * OUTGOING LINKS
        */
        $(document).on('click', 'a[href]', function (e) 
        {
            const link = this;
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.which === 2) return;
            if (link.target && link.target !== '_self') return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) {
                return;
            }
            const url = new URL(href, window.location.origin);
            if (url.hostname !== window.location.hostname) {
                e.preventDefault();
                window.open(url.href, '_blank', 'noopener,noreferrer');
            }
        });

        /* =================================================================
        * ISOTOPE
        */
        if($('.isotope').length && $.fn.isotope){
            $('.isotope').each(function () {
                var $container = $(this);
                var columns = Math.max(1, parseInt($container.attr('data-cols'), 10) || 1);
                var $scope = $container.closest('.articles-grid-widget');
                if (!$scope.length) {
                    $scope = $container.parent();
                }

                $container.imagesLoaded(function() {
                    $container.addClass('loaded').isotope({
                        layoutMode: 'masonry',
                        itemSelector: '.isotopeItem',
                        resizable: false,
                        masonry: {
                            columnWidth: $container.width() / columns
                        }
                    }).data('isotope-ready', true);
                    $container.on('arrangeComplete', function(){
                        $('.img-container', $container).imagefill();
                    });
                    $('.isotope-filter button', $scope).on('click', function(e){
                        e.preventDefault();
                        $('.isotope-filter button', $scope)
                            .removeClass('active')
                            .attr('aria-pressed', 'false');
                        $(this)
                            .addClass('active')
                            .attr('aria-pressed', 'true');
                        $container.isotope({
                            filter: $(this).attr('data-filter'),
                            animationOptions: {
                                duration: 300,
                                easing: 'easeOutQuart'
                            }
                        });
                    });
                });
            });
        }
        
        /* =================================================================
        * PARALLAX
        */
        if($('.parallax-wrap').length){
            $('.parallax-wrap').each(function(index) {
                var $el = $(this);
                var background = $el.data('background');
                var eventNamespace = '.parallax' + index;
                var isBound = false;
                // Size of the photo, to know how far it may travel without uncovering the section.
                var photo = null;
                var probe = new Image();
                probe.onload = function () {
                    photo = {width: probe.naturalWidth, height: probe.naturalHeight};
                };
                probe.src = background;

                // Create an intersection observer
                var observer = new IntersectionObserver(function(entries) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            // Element is in the viewport
                            let ticking = false;

                            const updateBackgroundPosition = () => {
                                var scrollTop = $(window).scrollTop();
                                var windowHeight = $(window).height();
                                var elementTop = $el.offset().top;
                                var elementHeight = $el.outerHeight();
                                // From the entry of the section at the bottom of the window (0) to its exit at the top (1).
                                var progress = Math.min(1, Math.max(0, (scrollTop + windowHeight - elementTop) / (windowHeight + elementHeight)));
                                // The photo travels over what it has beyond the section: covering it, or at its own size (small screens).
                                var drawnHeight = elementHeight;
                                if (photo) {
                                    drawnHeight = $el.css('background-size') === 'cover'
                                        ? Math.max(elementHeight, photo.height * $el.outerWidth() / photo.width)
                                        : photo.height;
                                }
                                var backgroundPositionY = -progress * Math.max(0, drawnHeight - elementHeight);

                                $el.css({
                                    'background-image': 'url(' + background + ')',
                                    'background-position': '50% ' + backgroundPositionY + 'px'
                                });

                                ticking = false;
                            };

                            const onScroll = () => {
                                if (!ticking) {
                                    requestAnimationFrame(updateBackgroundPosition);
                                    ticking = true;
                                }
                            };

                            if (!isBound) {
                                $(window).on('scroll' + eventNamespace, onScroll);
                                isBound = true;
                                // Drawn at once, without waiting for the next scroll.
                                onScroll();
                            }
                        } else {
                            $(window).off('scroll' + eventNamespace);
                            isBound = false;
                        }
                    });
                }, {
                    root: null,
                    threshold: 0
                });
    
                // Observe the element
                observer.observe($el[0]);
            });   
        }
        
        /* =================================================================
        * MATCH HEIGHT
        */
        if($('.matchHeight').length){
            $('.matchHeight').matchHeight();
        }
        
        /* =================================================================
        * MAGNIFIC POPUP (MODAL)
        */
        if($('.popup-modal').length){
            $('.popup-modal').magnificPopup({
                type: 'inline',
                preloader: false,
                closeBtnInside: false,
                callbacks: {
                    open: function(){
                        
                        var content = $(this.content);
                        
                        if($('.owl-carousel', content).length){
                            $('.owl-carousel', content).each(function(){
                                $(this).addClass('owlWrapper').owlCarousel({
                                    items: $(this).data('items'),
                                    nav: $(this).data('nav'),
                                    dots: $(this).data('dots'),
                                    autoplay: $(this).data('autoplay'),
                                    mouseDrag: $(this).data('mousedrag'),
                                    rtl: document.documentElement.dir === 'rtl',
                                    responsive : {
                                        0 : {
                                            items: 1
                                        },
                                        992 : {
                                            items: $(this).data('items')
                                        }
                                    }
                                });
                            });
                        }
                    }
                }
            });
            $(document).on('click', '.popup-modal-dismiss', function(e){
                e.defaultPrevented;
                $.magnificPopup.close();
            });
            $('.popup-modal').on('click', function(e){
                e.defaultPrevented;
            });
            $('.popup-modal.hide').trigger('click');
        }
        if($('.ajax-popup-link').length){
            $('.ajax-popup-link').each(function(){
                $(this).magnificPopup({
                    type: 'ajax',
                    ajax: {
                        settings: {
                            method: 'POST',
                            data: $(this).data('params')
                        }
                    }
                });
            });
        }

        /* =================================================================
        * IMAGE FILL
        */
        if($('.img-container').not('.lazyload').length){
            $('.img-container').not('.lazyload').imagefill();
        }

        /* =================================================================
        * LOAZYLOAD IMAGES
        */
        if($('.lazy:not(.img-container)').length){
            $('.lazy').Lazy();
        }
        if ($('.img-container.lazy').length) {
            var $lazyImgs = $('.img-container.lazy img');
            $lazyImgs.Lazy({
                afterLoad: function ($el) {
                    var $ctn = $el.closest('.img-container');
                    if ($ctn.length) $ctn.imagefill();
                }
            });
        }

        /* =================================================================
        * OWL CAROUSEL
        */
        if($('.owl-carousel').length){
            $('.owlWrapper').each(function(){

                var $owl = $(this);

                if ($owl.hasClass('owl-loaded')) {
                    return;
                }

                var items = parseInt($owl.data('items'), 10) || 3;
                var totalSlides = $owl.children().length;

                var enableLoop = totalSlides > items;
                var enableAutoplay = enableLoop ? $owl.data('autoplay') : false;
                var dotLabel = String($owl.attr('data-dot-label') || 'Item');

                function loadOwlImages() {
                    $owl.find('img[data-src]').each(function(){
                        var $img = $(this);
                        var src = $img.attr('data-src');

                        if (src && !$img.attr('src')) {
                            $img.attr('src', src);
                        }
                    });
                }

                $owl.on('initialized.owl.carousel translated.owl.carousel refreshed.owl.carousel changed.owl.carousel', function(){
                    loadOwlImages();
                });

                $owl.owlCarousel({
                    items: items,
                    nav: $owl.data('nav'),
                    dots: $owl.data('dots'),
                    autoplay: enableAutoplay,
                    mouseDrag: $owl.data('mousedrag'),
                    rtl: document.documentElement.dir === 'rtl',
                    margin: $owl.data('margin'),
                    stagePadding: $owl.data('stagepadding'),
                    loop: enableLoop,
                    responsive: {
                        0: {
                            items: 1
                        },
                        992: {
                            items: items
                        }
                    },
                    onInitialized: function (event) {
                        $(event.target).find('.owl-dot').each(function (index) {
                            $(this).attr({
                                'aria-label': dotLabel + ' ' + (index + 1),
                                'type': 'button'
                            });
                        });
                    }
                });

                loadOwlImages();
            });

            /**
             *  Main slider ********************************
             */
            if (!isMobile) {
                
                $('.hero-1 .hero-contents h1, .hero-1 .hero-contents h2, .hero-1 .hero-contents h3, .hero-1 .hero-contents p').addClass('animated-text');
                $('.hero-1 .hero-contents .btn, .hero-1 .hero-contents .plus-text-btn').addClass('animated-text animated-btn');
                const $sliderDelay = 8000;
                const $heroElement = $('.hero-1 .hero-slider-active');
                const heroRtl = document.documentElement.dir === 'rtl';
                // The labels come from the texts of the site (PREV, NEXT); the arrows follow the direction of the page.
                const heroLabel = function (name, fallback) {
                    return $('<span>').text($heroElement.data(name) || fallback).html();
                };
                // Whole class names: tools/icons/build.py keeps in the font of the theme the names it finds.
                const heroArrows = heroRtl ? ['fa-long-arrow-right', 'fa-long-arrow-left'] : ['fa-long-arrow-left', 'fa-long-arrow-right'];
                const $heroSlider = $heroElement.owlCarousel({
                    items: 1,
                    dots: false,
                    loop: true,
                    autoplayTimeout: $sliderDelay,
                    autoplay: true,
                    nav: true,
                    rtl: heroRtl,
                    // Buttons (owl.carousel makes them presentations), named by their label, drawn with their arrow only.
                    navElement: 'button type="button"',
                    navText: [
                        '<i class="fal ' + heroArrows[0] + '" aria-hidden="true"></i><span class="visually-hidden">' + heroLabel('prev', 'Prev') + '</span>',
                        '<i class="fal ' + heroArrows[1] + '" aria-hidden="true"></i><span class="visually-hidden">' + heroLabel('next', 'Next') + '</span>'
                    ],
                });

                $heroSlider.on('changed.owl.carousel', function(event) {
                    const $currentOwlItem = $heroSlider.find('.owl-item').eq(event.item.index);
                    const $currentSlide = $currentOwlItem.find('.single-slide');
                    loadBackgroundImage($currentSlide);
                    $heroSlider.trigger('stop.owl.autoplay');
                    $heroSlider.trigger('play.owl.autoplay', [$sliderDelay]);
                });

                $heroSlider.on("initialized.owl.carousel", () => {
                    setTimeout(() => {
                        $heroSlider.find(".owl-item.active .animated-text").addClass("is-initial is-transitioned");

                        $heroSlider.trigger('stop.owl.autoplay');
                        $heroSlider.trigger('play.owl.autoplay', [$sliderDelay]);

                        if(!isMobile || $(window).width() > 768) {
                            const $firstSlide = $heroSlider.find('.owl-item.active .single-slide');
                            loadBackgroundImage($firstSlide);
                        }
                    }, 50);
                });

                $heroSlider.on("changed.owl.carousel", e => {
                    $heroSlider.find(".animated-text").removeClass("is-transitioned is-initial");

                    const $currentOwlItem = $heroSlider.find(".owl-item").eq(e.item.index);
                    $currentOwlItem.find(".animated-text").addClass("is-transitioned");
                });

                $heroSlider.trigger('initialized.owl.carousel');
            }
        }

        /* =================================================================
        * LAZY LOADER
        */
        if($('.lazy-wrapper').length){
            $('.lazy-wrapper').each(function(){
                var $lazyWrapper = $(this);
                $lazyWrapper.lazyLoader({
                    loader: $lazyWrapper.data('loader'),
                    mode: $lazyWrapper.data('mode'),
                    limit: $lazyWrapper.data('limit'),
                    total: $lazyWrapper.data('total'),
                    variables: $lazyWrapper.data('variables'),
                    isIsotope: $lazyWrapper.data('is_isotope'),
                    more_caption: $lazyWrapper.data('more_caption'),
                    error_caption: $lazyWrapper.data('error_caption'),
                    retry_caption: $lazyWrapper.data('retry_caption'),
                    finished_caption: $lazyWrapper.data('finished_caption'),
                    start_page: $lazyWrapper.attr('data-start-page') || 1,
                    has_initial_content: $lazyWrapper.attr('data-has-initial-content') === 'true'
                });
            });
        }

        if($('.lazy-video').length){
            const $lazyVideos = $('.lazy-video');
            const reduceMotion = window.matchMedia
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            if (reduceMotion) {
                $lazyVideos.each(function () {
                    this.pause();
                    $(this).removeAttr('autoplay').attr('data-reduced-motion', 'true');
                });
            } else if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver(function(entries, observer) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            const $video = $(entry.target);
                            const $source = $video.find('source[data-src]');
                            const sourceUrl = $source.data('src');
                            if (sourceUrl) {
                                $source.attr('src', sourceUrl);
                                $video[0].load();
                                const playPromise = $video[0].play();
                                if (playPromise && typeof playPromise.catch === 'function') {
                                    playPromise.catch(function () {});
                                }
                            }
                            observer.unobserve(entry.target);
                        }
                    });
                });

                $lazyVideos.each(function() {
                    observer.observe(this);
                });
            } else {
                $lazyVideos.each(function () {
                    const $video = $(this);
                    const $source = $video.find('source[data-src]');
                    const sourceUrl = $source.data('src');
                    if (sourceUrl) {
                        $source.attr('src', sourceUrl);
                        this.load();
                    }
                });
            }
        }
        
        $('[data-bg], [data-bg-medium], [data-bg-small]').each(function() {
            var $obj = $(this);
    
            var backgroundImage = $obj.css('background-image');
    
            if (!backgroundImage || backgroundImage === 'none') {
                loadBackgroundImage($obj);
            }
        });

        /* =====================================================================
        * APPEAR ANIMATION
        */
        $('[data-anim]').each(function() {
            var obj = $(this);
    
            if (!isMobile) {
                // Bind appear event directly to the elements
                obj.appear();
    
                obj.on('appear', function() {
                    var delay = obj.data('delay') ? obj.data('delay') : 1;
                    var animation = obj.data('anim') ? obj.data('anim') : 'animate__fadeIn';
    
                    if (delay > 1) obj.css('animation-delay', delay + 'ms');
    
                    // Add Animate.css classes
                    obj.addClass('animate__animated').addClass(animation);
    
                    setTimeout(function() {
                        obj.removeClass('appear').addClass('appear-visible');
                    }, delay);
                });
            } else {
                obj.removeClass('appear').addClass('appear-visible');
            }
            
            $(window).trigger('scroll');
        });

        /* =====================================================================
        * SHARE BUTTONS
        */
        if($('.share-block').length){
            $('.share-block').each(function () {
                var $shareBlock = $(this);
                $shareBlock.cShare({
                    description: $shareBlock.data('text'),
                    show_buttons: ['fb','twitter','pinterest','email']
                });
            });
        }
        
        /*==================================================================
        * RECAPTCHA V3
        */
        if ($('#g-recaptcha-response').length) {
            var pKey = $('meta[name="recaptcha_pkey"]').attr('content');
            
            var s = document.createElement('script');
            s.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(pKey);
            document.head.appendChild(s);
            
            $('#g-recaptcha-response').parents('form').on('submit', function(e) {
                e.preventDefault();
                // Function to initialize reCAPTCHA
                grecaptcha.ready(function() {
                    grecaptcha.execute(pKey, { action: 'homepage' }).then(function(token) {
                        $('#g-recaptcha-response').val(token);
                        e.target.submit();
                    });
                });
            });
        }

        /*==================================================================
        * GOOGLE MAP
        */
        if ($('#contact-map-wrap').length) {
            var apiKey = $('meta[name="gmaps_api_key"]').attr('content');
            if (!apiKey) {
                console.error('API key not found');
                return;
            }
            // Add the Google Maps script with async and defer
            (g => {
                var h, a, k, p = 'The Google Maps JavaScript API',
                    c = 'google', l = 'importLibrary', q = '__ib__',
                    m = document, b = window;
                b = b[c] || (b[c] = {});
                var d = b.maps || (b.maps = {}),
                    r = new Set, e = new URLSearchParams,
                    u = () => h || (h = new Promise(async (f, n) => {
                        await (a = m.createElement('script'));
                        e.set('libraries', [...r] + '');
                        for (k in g) e.set(k.replace(/[A-Z]/g, t => "_" + t[0].toLowerCase()), g[k]);
                        e.set('callback', c + ".maps." + q);
                        a.src = `https://maps.${c}apis.com/maps/api/js?` + e;
                        d[q] = f;
                        a.onerror = () => h = n(Error(p + ' could not load.'));
                        a.nonce = m.querySelector('script[nonce]')?.nonce || "";
                        m.head.append(a);
                    }));
                d[l] ? console.warn(p + ' only loads once. Ignoring:', g) : d[l] = (f, ...n) => r.add(f) && u().then(() => d[l](f, ...n));
            })({ key: apiKey, v: 'weekly' });
            
            initMap();
        }
    });

    let map;
    async function initMap() {
        const gmaps_id = 'contact-map-wrap';
        if ($('#' + gmaps_id).length) {
            const overlayTitle = 'Agencies';
    
            const { Map, InfoWindow, LatLngBounds } = await google.maps.importLibrary('maps');
            const { AdvancedMarkerElement } = await google.maps.importLibrary('marker');
            const { Geocoder } = await google.maps.importLibrary('geocoding');
    
            map = new Map(document.getElementById(gmaps_id), {
                mapId: "DEMO_MAP_ID",
                mapTypeId: google.maps.MapTypeId.ROADMAP,
                scrollwheel: false,
                zoomControl: true,
                zoomControlOptions: {
                    style: google.maps.ZoomControlStyle.LARGE,
                    position: google.maps.ControlPosition.RIGHT_CENTER
                },
                streetViewControl: true,
                scaleControl: false,
                zoom: 12
            });
    
            const bounds = new LatLngBounds();
            const infowindow = new InfoWindow({ content: 'loading...' });
            let markerCount = 0;

            const placeMarker = function (position, content) {
                const marker = new AdvancedMarkerElement({
                    map,
                    position,
                    title: overlayTitle
                });

                marker.addListener('click', function () {
                    infowindow.setContent(content);
                    infowindow.open({ map, anchor: marker });
                });

                markerCount++;
                bounds.extend(position);
                if (markerCount > 1) {
                    map.fitBounds(bounds);
                } else {
                    map.setCenter(position);
                }
            };

            for (let i = 0; i < pms_locations.length; i++) {
                const info = pms_locations[i][0];
                const address = pms_locations[i][1];
                const content = '<div class="infoWindow">' + info + '<br>' + address + '</div>';
                const latitude = Number(pms_locations[i][2]);
                const longitude = Number(pms_locations[i][3]);
                const hasCoordinates = pms_locations[i][2] !== null
                    && pms_locations[i][3] !== null
                    && Number.isFinite(latitude)
                    && Number.isFinite(longitude)
                    && latitude >= -90
                    && latitude <= 90
                    && longitude >= -180
                    && longitude <= 180;

                if (hasCoordinates) {
                    placeMarker({ lat: latitude, lng: longitude }, content);
                } else {
                    const geocoderInstance = new Geocoder();
                    geocoderInstance.geocode({ address }, function (results, status) {
                        if (status !== 'OK' || !results || !results[0]) {
                            return;
                        }
                        placeMarker(results[0].geometry.location, content);
                    });
                }
            }
        }
    }
})(jQuery); // End jQuery

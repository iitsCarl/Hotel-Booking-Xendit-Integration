<?php

return [
    'asset_packages' => [
        'lazyloader' => [
            'css' => ['assets/js/plugins/lazyloader/lazyloader.css'],
            'js' => ['assets/js/plugins/lazyloader/lazyloader.js'],
        ],
        'isotope' => [
            'js' => ['assets/vendor/isotope/isotope-3.0.6.pkgd.min.js'],
        ],
        'owl_carousel' => [
            'css' => [
                'assets/vendor/owl-carousel/owl.carousel-2.3.4.min.css',
                'assets/vendor/owl-carousel/owl.theme.default-2.3.4.min.css',
            ],
            'js' => ['assets/vendor/owl-carousel/owl.carousel-2.3.4.min.js'],
        ],
    ],
    'slots' => [
        'hero' => ['label' => '[WIDGET_SLOT_HERO]', 'rendered' => true],
        'main_before' => ['label' => '[WIDGET_SLOT_MAIN_BEFORE]', 'rendered' => true],
        'main_after' => ['label' => '[WIDGET_SLOT_MAIN_AFTER]', 'rendered' => true],
        'main_restricted' => ['label' => '[WIDGET_SLOT_MAIN_RESTRICTED]', 'rendered' => true],
        'left' => ['label' => '[WIDGET_SLOT_LEFT]', 'rendered' => true],
        'right' => ['label' => '[WIDGET_SLOT_RIGHT]', 'rendered' => true],
        'footer_col_1' => ['label' => '[WIDGET_SLOT_FOOTER_COL_1]', 'rendered' => true],
        'footer_col_2' => ['label' => '[WIDGET_SLOT_FOOTER_COL_2]', 'rendered' => true],
        'footer_col_3' => ['label' => '[WIDGET_SLOT_FOOTER_COL_3]', 'rendered' => true],
        'footer_col_4' => ['label' => '[WIDGET_SLOT_FOOTER_COL_4]', 'rendered' => true],
    ],
    'types' => [
        'articles_grid' => [
            'label' => '[WIDGET_TYPE_ARTICLES_GRID]',
            'assets' => ['lazyloader', 'isotope'],
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['main_before', 'main_after'],
        ],
        'banner_full_width' => [
            'label' => '[WIDGET_TYPE_BANNER_FULL_WIDTH]',
            'capabilities' => ['content', 'main_image'],
            'allowed_slots' => ['main_before', 'main_after'],
        ],
        'blog_side' => [
            'label' => '[WIDGET_TYPE_BLOG_SIDE]',
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['right'],
        ],
        'check_list' => [
            'label' => '[WIDGET_TYPE_CHECK_LIST]',
            'capabilities' => ['content'],
        ],
        'contact_informations' => [
            'label' => '[WIDGET_TYPE_CONTACT_INFORMATIONS]',
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['footer_col_1', 'footer_col_2', 'footer_col_3', 'footer_col_4'],
        ],
        'custom_widget' => [
            'label' => '[WIDGET_TYPE_CUSTOM_WIDGET]',
            'capabilities' => ['content'],
        ],
        'featured_home' => [
            'label' => '[WIDGET_TYPE_FEATURED_HOME]',
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['main_before', 'main_after'],
        ],
        'featured_home_single' => [
            'label' => '[WIDGET_TYPE_FEATURED_HOME_SINGLE]',
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['main_before', 'main_after'],
        ],
        'footer_menu' => [
            'label' => '[WIDGET_TYPE_FOOTER_MENU]',
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['footer_col_1', 'footer_col_2', 'footer_col_3', 'footer_col_4'],
        ],
        'google_reviews' => [
            'label' => '[WIDGET_TYPE_GOOGLE_REVIEWS]',
            'assets' => ['owl_carousel'],
            'capabilities' => ['external_content'],
            'requirements' => [
                'files' => ['templates/default/assets/js/plugins/google-reviews/google_reviews_init.js'],
            ],
        ],
        'images_carousel' => [
            'label' => '[WIDGET_TYPE_IMAGES_CAROUSEL]',
            'assets' => ['owl_carousel'],
            'capabilities' => ['images'],
        ],
        'latest_articles' => [
            'label' => '[WIDGET_TYPE_LATEST_ARTICLES]',
            'capabilities' => ['dynamic_content'],
        ],
        'pages_list' => [
            'label' => '[WIDGET_TYPE_PAGES_LIST]',
            'capabilities' => ['dynamic_content'],
        ],
        'parallax_home' => [
            'label' => '[WIDGET_TYPE_PARALLAX_HOME]',
            'capabilities' => ['content', 'main_image'],
            'allowed_slots' => ['main_before', 'main_after'],
        ],
        'slideshow' => [
            'label' => '[WIDGET_TYPE_SLIDESHOW]',
            'assets' => ['owl_carousel'],
            'capabilities' => ['dynamic_content'],
            'allowed_slots' => ['hero'],
        ],
        'testimonials' => [
            'label' => '[WIDGET_TYPE_TESTIMONIALS]',
            'assets' => ['owl_carousel'],
            'capabilities' => ['content'],
        ],
        'video_background' => [
            'label' => '[WIDGET_TYPE_VIDEO_BACKGROUND]',
            'capabilities' => ['content', 'main_file'],
            'allowed_slots' => ['main_before', 'main_after'],
        ],
    ],
];

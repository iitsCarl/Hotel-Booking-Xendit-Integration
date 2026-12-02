<?php

/**
 * Content of the website of Panda Resort installed in place of the samples of DevCarl CMS (see
 * src/Demo/DemoSite.php): the same structure as demo/site.php, which it replaces in the archive of Panda Resort,
 * for one hotel on the caldera of Santorini. In English and French; other languages take the English text. Photos
 * are keys of demo/photos. The fragments of the samples of DevCarl CMS are those of demo/site.php (a test checks it).
 */
return [
    // Text of the home page, below its blocks, and its title and description for search engines.
    'home' => [
        // A fragment of the sample of DevCarl CMS: lorem ipsum before 8.1.1, its English and French texts since.
        'sample' => ['Suspendisse dictum mi quis lacus iaculis', 'DevCarl CMS runs professional websites', 'DevCarl CMS fait tourner des sites professionnels'],
        'en' => [
            'subtitle' => 'Welcome',
            'title' => 'A hotel on the edge of the caldera',
            'title_tag' => 'Panda Resort, boutique hotel in Santorini, booked direct',
            'descr' => 'Rooms and suites facing the volcano of Santorini, a pool above the sea and breakfast on the terrace. Book directly at the best price, taxes included.',
            'text' => '<p>Panda Resort stands on the cliff of Santorini, facing the volcano and the sunsets of the Aegean Sea. Choose your room or suite, see the real price with taxes included, and book directly with us in a few clicks: the best rate is always here.</p>'
        ],
        'fr' => [
            'subtitle' => 'Bienvenue',
            'title' => 'Un hôtel au bord de la caldeira',
            'title_tag' => 'Panda Resort, hôtel de charme à Santorin, réservé en direct',
            'descr' => 'Des chambres et des suites face au volcan de Santorin, une piscine au-dessus de la mer et le petit-déjeuner en terrasse. Réservez en direct au meilleur prix, taxes comprises.',
            'text' => '<p>Panda Resort se tient sur la falaise de Santorin, face au volcan et aux couchers de soleil de la mer Égée. Choisissez votre chambre ou votre suite, voyez le vrai prix, taxes comprises, et réservez en direct en quelques clics : le meilleur tarif est toujours ici.</p>'
        ]
    ],
    'slides' => [
        [
            'photo' => 'slide-4',
            'en' => '<h1>Your island escape starts here<br><small>A boutique hotel facing the Aegean Sea</small></h1><p>Rooms and suites on the cliff, a pool above the sea and the sunsets of Santorini: choose your dates and book in a few clicks.</p>',
            'fr' => '<h1>Votre évasion commence ici<br><small>Un hôtel de charme face à la mer Égée</small></h1><p>Des chambres et des suites sur la falaise, une piscine au-dessus de la mer et les couchers de soleil de Santorin : choisissez vos dates et réservez en quelques clics.</p>'
        ],
        [
            'photo' => 'slide-2',
            'en' => '<h2 class="h1">Rooms with a view<br><small>Suites with private terraces and pools</small></h2><p>Wake up to the blue of the sea and end the day on your own terrace, high above the water.</p>',
            'fr' => '<h2 class="h1">Des chambres avec vue<br><small>Suites avec terrasse et piscine privées</small></h2><p>Réveillez-vous face au bleu de la mer et terminez la journée sur votre terrasse, au-dessus des flots.</p>'
        ],
        [
            'photo' => 'slide-3',
            'en' => '<h2 class="h1">Book direct, pay less<br><small>The best rate is always here</small></h2><p>Free cancellation on many offers, breakfast included or not: secure the view you dream of at the best price.</p>',
            'fr' => '<h2 class="h1">Réservez en direct, payez moins<br><small>Le meilleur tarif est toujours ici</small></h2><p>Annulation gratuite sur de nombreuses offres, petit-déjeuner compris ou non : assurez-vous la vue dont vous rêvez au meilleur prix.</p>'
        ]
    ],
    // Widgets of DevCarl CMS, found by their type and a fragment of their sample content.
    'widgets' => [
        'about' => [
            'type' => '',
            'sample' => ['Vestibulum eget auctor ipsum', 'This text is a widget of the footer', 'Ce texte est un widget du pied de page'],
            'en' => ['title' => 'About us', 'content' => '<p>Panda Resort is a boutique hotel on the caldera of Santorini, run by a team who loves the island. Book directly with us for the best rate and a personal welcome, from the first click to the last day of your stay.</p>'],
            'fr' => ['title' => 'Qui sommes-nous ?', 'content' => '<p>Panda Resort est un hôtel de charme sur la caldeira de Santorin, tenu par une équipe qui aime son île. Réservez en direct pour le meilleur tarif et un accueil attentionné, du premier clic au dernier jour de votre séjour.</p>']
        ],
        'promise' => [
            'type' => 'check_list',
            'sample' => ['Lorem ipsum</h4>', 'Simple to manage</h4>', 'Simple à gérer</h4>'],
            'en' => [
                'title' => 'Why book direct',
                'subtitle' => 'Our promise',
                'content' => '<h4><i class="fa-light fa-badge-check"></i> Best rate guarantee</h4><p>The price you see is the price you pay, taxes and mandatory fees included, and never lower elsewhere.</p>'
                    . '<hr><h4><i class="fa-light fa-calendar-check"></i> Flexible bookings</h4><p>Many offers can be cancelled free of charge until a few days before your arrival.</p>'
                    . '<hr><h4><i class="fa-light fa-lock"></i> Secure payment</h4><p>Pay by card, with PayPal or at the hotel. Your card details never pass through our servers.</p>'
                    . '<hr><h4><i class="fa-light fa-comments"></i> A team at your service</h4><p>We answer your questions before and during your stay, and help you plan your days on the island.</p>'
            ],
            'fr' => [
                'title' => 'Pourquoi réserver en direct',
                'subtitle' => 'Notre promesse',
                'content' => '<h4><i class="fa-light fa-badge-check"></i> Meilleur tarif garanti</h4><p>Le prix affiché est celui que vous payez, taxes et frais obligatoires compris, et jamais moins cher ailleurs.</p>'
                    . '<hr><h4><i class="fa-light fa-calendar-check"></i> Réservation flexible</h4><p>De nombreuses offres s’annulent gratuitement jusqu’à quelques jours avant votre arrivée.</p>'
                    . '<hr><h4><i class="fa-light fa-lock"></i> Paiement sécurisé</h4><p>Payez par carte, par PayPal ou à l’hôtel. Vos données bancaires ne passent jamais par nos serveurs.</p>'
                    . '<hr><h4><i class="fa-light fa-comments"></i> Une équipe à votre écoute</h4><p>Nous répondons à vos questions avant et pendant votre séjour, et vous aidons à organiser vos journées sur l’île.</p>'
            ]
        ],
        'events' => [
            'type' => 'banner_full_width',
            'sample' => ['Your content here...', 'Your message, full width', 'Votre message, sur toute la largeur'],
            'photo' => 'widget-banner',
            'en' => ['content' => '<h2 style="text-align:center;">Weddings and celebrations by the sea</h2><p style="text-align:center;">Our terrace facing the caldera hosts your weddings, anniversaries and seminars: private dinners, group rates and a team to organise everything. Tell us about your project, we answer within a day.</p>'],
            'fr' => ['content' => '<h2 style="text-align:center;">Mariages et fêtes face à la mer</h2><p style="text-align:center;">Notre terrasse face à la caldeira accueille vos mariages, anniversaires et séminaires : dîners privés, tarifs de groupe et une équipe pour tout organiser. Parlez-nous de votre projet, nous vous répondons dans la journée.</p>']
        ],
        'activities' => [
            'type' => 'parallax_home',
            'sample' => ['Your content here...', 'Ready to build your site?', 'Prêt à construire votre site ?'],
            'photo' => 'widget-parallax',
            'en' => ['content' => '<h2 style="text-align:center;">Slow down, you are on holiday</h2><p style="text-align:center;">Cooking classes, walks through Oia, dinners at sunset: add our activities to your stay, or book them on their own.</p>'],
            'fr' => ['content' => '<h2 style="text-align:center;">Prenez le temps, vous êtes en vacances</h2><p style="text-align:center;">Cours de cuisine, balades dans Oia, dîners au coucher du soleil : ajoutez nos activités à votre séjour, ou réservez-les seules.</p>']
        ]
    ],
    // Widgets of DevCarl CMS that a hotel website has no content for: unpublished.
    'hidden' => [
        // Advertising banner (banner-min.png in older copies of DevCarl CMS, banner-ad.jpg now).
        ['type' => '', 'sample' => 'uploads/66ab91d3d587b/banner-'],
        ['type' => 'video_background', 'sample' => ['Video background is a great way', 'Bring your pages to life', 'Donnez vie à vos pages']]
    ],
    // Colors of the theme (config/config.php), when the site has none: the navy of "RESORT" and the blue of "PANDA" in
    // the logo, where Multi Resorts keeps the navy and lavender of the theme.
    'colors' => [
        'PMS_MAIN_COLOR' => '#0f2557',
        'PMS_HIGHLIGHT_COLOR' => '#3b6bc3'
    ],
    // Contact details of the hotel (config/config.php), when the site has none.
    // The numbers are those Ofcom keeps for fiction: they never ring anyone.
    'contact' => [
        'PMS_OWNER' => 'Panda Resort',
        'PMS_ADDRESS' => 'Santorini 847 00, Greece',
        'PMS_PHONE' => '+44 20 7946 0000',
        'PMS_MOBILE' => '+44 7700 900077'
    ],
    // Sample articles of DevCarl CMS (aliases in any language), rewritten as the blog of the hotel.
    'sample_articles' => ['my-first-article', 'mon-premier-article', 'lorem-ipsum-dolor-sit-amet-consectetur', 'nullam-molestie-nunc-eu-consequat', 'donec-gravida-eget-velit-eget-pulvinar',
        'manage-your-content', 'gerer-vos-contenus', 'extensions', 'languages', 'langues', 'design'],
    'articles' => [
        [
            'photo' => 'article-1',
            'en' => [
                'title' => 'Santorini in three days',
                'subtitle' => 'Villages, beaches and sunsets',
                'alias' => 'santorini-in-three-days',
                'short_text' => 'Three days are enough to fall in love with the island: here is how to share them between the villages of the caldera, the black sand beaches and the best viewpoints.',
                'text' => '<p>Three days are enough to fall in love with Santorini, provided you leave the busiest hours to others. Here is how we like to share them.</p>'
                    . '<h2>Day one: the villages of the caldera</h2><p>Start early in Fira, when the lanes are still quiet, then follow the path along the cliff to Imerovigli and Firostefani. The walk takes about an hour and offers the finest views of the volcano.</p>'
                    . '<h2>Day two: the south of the island</h2><p>Rent a car or a quad and head for the Red Beach, then Perissa and its black sand. End the day in Pyrgos, a hilltop village far from the crowds, for dinner on a terrace.</p>'
                    . '<h2>Day three: Oia at your own pace</h2><p>Oia is famous for its sunset, and the whole island knows it. Visit in the morning, have lunch by the sea in Ammoudi, and watch the sun go down from the hotel terrace rather than from the castle.</p>'
                    . '<p>Our tip: book a room with a view of the caldera. You will spend more time on your terrace than you think.</p>'
            ],
            'fr' => [
                'title' => 'Santorin en trois jours',
                'subtitle' => 'Villages, plages et couchers de soleil',
                'alias' => 'santorin-en-trois-jours',
                'short_text' => 'Trois jours suffisent pour tomber amoureux de l’île : voici comment les partager entre les villages de la caldeira, les plages de sable noir et les plus beaux points de vue.',
                'text' => '<p>Trois jours suffisent pour tomber amoureux de Santorin, à condition de laisser aux autres les heures de pointe. Voici comment nous aimons les partager.</p>'
                    . '<h2>Premier jour : les villages de la caldeira</h2><p>Commencez tôt à Fira, quand les ruelles sont encore calmes, puis suivez le sentier de la falaise jusqu’à Imerovigli et Firostefani. La marche dure environ une heure et offre les plus belles vues sur le volcan.</p>'
                    . '<h2>Deuxième jour : le sud de l’île</h2><p>Louez une voiture ou un quad et partez vers la plage rouge, puis Perissa et son sable noir. Terminez la journée à Pyrgos, village perché loin de la foule, pour dîner en terrasse.</p>'
                    . '<h2>Troisième jour : Oia à votre rythme</h2><p>Oia est célèbre pour son coucher de soleil, et toute l’île le sait. Visitez-la le matin, déjeunez au bord de l’eau à Ammoudi et regardez le soleil se coucher depuis la terrasse de l’hôtel plutôt que depuis le château.</p>'
                    . '<p>Notre conseil : réservez une chambre avec vue sur la caldeira. Vous passerez plus de temps sur votre terrasse que vous ne le pensez.</p>'
            ]
        ],
        [
            'photo' => 'article-2',
            'en' => [
                'title' => 'Ten tips for a smooth arrival',
                'subtitle' => 'From the booking to the first night',
                'alias' => 'ten-tips-for-a-smooth-arrival',
                'short_text' => 'Arrival time, documents, special requests: a few minutes of preparation are enough for your stay to start as it should.',
                'text' => '<p>A few minutes of preparation are enough for your stay to start as it should.</p>'
                    . '<ol><li>Keep the e-mail of your booking: its link gives access to your booking at any time.</li><li>Tell us your arrival time in the special requests, especially after 8 pm.</li><li>Check-in starts at 3 pm and check-out is at 11 am: ask us if you need more time.</li><li>Bring an identity document for each guest.</li><li>Ask for a baby cot or an extra bed when you book, not on arrival.</li><li>Travelling for a special occasion? Tell us: we love to prepare a surprise.</li><li>Look at our activities before you leave: the cooking class and the walk through Oia are full early in summer.</li><li>Paid a deposit? The balance is settled at the hotel, as shown in your booking.</li><li>Arriving late? Our night desk keeps your key.</li><li>Create an account with the address of your booking to find all your stays in one place.</li></ol>'
            ],
            'fr' => [
                'title' => 'Dix conseils pour bien arriver',
                'subtitle' => 'De la réservation à la première nuit',
                'alias' => 'dix-conseils-pour-bien-arriver',
                'short_text' => 'Heure d’arrivée, documents, demandes particulières : quelques minutes de préparation suffisent pour que votre séjour commence comme il se doit.',
                'text' => '<p>Quelques minutes de préparation suffisent pour que votre séjour commence comme il se doit.</p>'
                    . '<ol><li>Gardez l’e-mail de votre réservation : son lien donne accès à votre réservation à tout moment.</li><li>Indiquez-nous votre heure d’arrivée dans les demandes particulières, surtout après 20 h.</li><li>Les chambres sont prêtes à partir de 15 h et se libèrent à 11 h : demandez-nous si vous avez besoin de plus de temps.</li><li>Prévoyez une pièce d’identité pour chaque voyageur.</li><li>Demandez un lit bébé ou un lit d’appoint en réservant, pas à l’arrivée.</li><li>Vous voyagez pour une occasion particulière ? Dites-le-nous : nous adorons préparer une surprise.</li><li>Regardez nos activités avant de partir : le cours de cuisine et la balade dans Oia sont vite complets en été.</li><li>Vous avez versé un acompte ? Le solde se règle à l’hôtel, comme l’indique votre réservation.</li><li>Vous arrivez tard ? Notre accueil de nuit vous garde votre clé.</li><li>Créez un compte avec l’adresse de votre réservation pour retrouver tous vos séjours au même endroit.</li></ol>'
            ]
        ],
        [
            'photo' => 'destination-9',
            'en' => [
                'title' => 'The caldera path, from Fira to Oia',
                'subtitle' => 'Ten kilometres of views over the volcano',
                'alias' => 'the-caldera-path-from-fira-to-oia',
                'short_text' => 'The finest walk on the island follows the rim of the caldera: three to four hours on foot, with the volcano on one side and the white villages on the other.',
                'text' => '<p>The path that follows the rim of the caldera from Fira to Oia is the finest walk on the island: about ten kilometres, three to four hours on foot, with the volcano on one side and the white villages on the other.</p>'
                    . '<h2>When to go</h2><p>Leave early in the morning, before the heat and the crowds, or in the late afternoon to reach Oia for the sunset. Bring water, a hat and good shoes: the path is stony in places.</p>'
                    . '<h2>The stages</h2><p>From Fira, the path climbs gently to Firostefani and Imerovigli, the highest village of the caldera. Then come the wildest stretch, around the rock of Skaros, and the descent to Oia.</p>'
                    . '<p>Our tip: a taxi brings you back to the hotel in a quarter of an hour. Ask at the reception, we book it for you.</p>'
            ],
            'fr' => [
                'title' => 'Le sentier de la caldeira, de Fira à Oia',
                'subtitle' => 'Dix kilomètres de vues sur le volcan',
                'alias' => 'le-sentier-de-la-caldeira-de-fira-a-oia',
                'short_text' => 'La plus belle marche de l’île suit le bord de la caldeira : trois à quatre heures à pied, avec le volcan d’un côté et les villages blancs de l’autre.',
                'text' => '<p>Le sentier qui suit le bord de la caldeira de Fira à Oia est la plus belle marche de l’île : une dizaine de kilomètres, trois à quatre heures à pied, avec le volcan d’un côté et les villages blancs de l’autre.</p>'
                    . '<h2>Quand partir</h2><p>Partez tôt le matin, avant la chaleur et la foule, ou en fin d’après-midi pour arriver à Oia au coucher du soleil. Prévoyez de l’eau, un chapeau et de bonnes chaussures : le chemin est caillouteux par endroits.</p>'
                    . '<h2>Les étapes</h2><p>Depuis Fira, le sentier monte doucement vers Firostefani et Imerovigli, le village le plus haut de la caldeira. Viennent ensuite le passage le plus sauvage, autour du rocher de Skaros, puis la descente vers Oia.</p>'
                    . '<p>Notre conseil : un taxi vous ramène à l’hôtel en un quart d’heure. Demandez à la réception, nous le réservons pour vous.</p>'
            ]
        ],
        [
            'photo' => 'article-4',
            'en' => [
                'title' => 'How to choose the right room',
                'subtitle' => 'View, bedding, rate: what really matters',
                'alias' => 'how-to-choose-the-right-room',
                'short_text' => 'Garden side or caldera view, double or suite, refundable or not: a few questions to ask yourself before you book.',
                'text' => '<p>From the classic room on the garden side to the royal suite and its infinity pool, our rooms offer very different stays. A few questions help you choose.</p>'
                    . '<h2>What will you do in the room?</h2><p>If you plan to explore the island all day, a classic or deluxe room is enough. If the view is part of the trip, choose a superior room or a suite on the caldera, with its terrace.</p>'
                    . '<h2>Who is travelling?</h2><p>Check the number of adults and children each room welcomes. Families are best in our family suite, with its two bedrooms around a lounge.</p>'
                    . '<h2>Flexible or best price?</h2><p>A non-refundable rate is cheaper but cannot be cancelled. If your dates may change, a flexible rate is worth the difference.</p>'
                    . '<p>Our tip: the price shown always includes taxes and mandatory fees. Compare the total, not the price per night.</p>'
            ],
            'fr' => [
                'title' => 'Bien choisir sa chambre',
                'subtitle' => 'Vue, literie, tarif : ce qui compte vraiment',
                'alias' => 'bien-choisir-sa-chambre',
                'short_text' => 'Côté jardin ou vue sur la caldeira, chambre double ou suite, remboursable ou non : quelques questions à se poser avant de réserver.',
                'text' => '<p>De la chambre classique côté jardin à la suite royale et sa piscine à débordement, nos chambres offrent des séjours très différents. Quelques questions aident à choisir.</p>'
                    . '<h2>Qu’allez-vous faire dans la chambre ?</h2><p>Si vous comptez parcourir l’île toute la journée, une chambre classique ou deluxe suffit. Si la vue fait partie du voyage, choisissez une chambre supérieure ou une suite sur la caldeira, avec sa terrasse.</p>'
                    . '<h2>Qui voyage ?</h2><p>Vérifiez le nombre d’adultes et d’enfants qu’accueille chaque chambre. Les familles sont mieux dans notre suite familiale, avec ses deux chambres autour d’un salon.</p>'
                    . '<h2>Flexible ou meilleur prix ?</h2><p>Un tarif non remboursable coûte moins cher mais ne s’annule pas. Si vos dates peuvent changer, un tarif flexible vaut la différence.</p>'
                    . '<p>Notre conseil : le prix affiché comprend toujours les taxes et frais obligatoires. Comparez le total, pas le prix par nuit.</p>'
            ]
        ]
    ],
    // Sample page of DevCarl CMS, unpublished; its entry of the main menu leads to the blog instead.
    'sample_page' => [
        'aliases' => ['my-first-page', 'ma-premiere-page', 'features', 'fonctionnalites'],
        'model' => 'page',
        'texts' => ['Lorem ipsum', 'DevCarl CMS gathers what a professional website needs', 'DevCarl CMS réunit ce qu’il faut à un site professionnel']
    ]
];

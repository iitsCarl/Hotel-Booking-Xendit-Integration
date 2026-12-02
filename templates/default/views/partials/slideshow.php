<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Core\Services\AssetsManager;

debug_backtrace() || die ("Direct access not permitted");

$slides = $slides ?? [];

$youtubeIdFromUrl = function (?string $url): ?string {
    if (empty($url)) return null;
    // youtu.be/ID, youtube.com/watch?v=ID, /embed/ID, /shorts/ID
    $patterns = [
        '#youtu\.be/([A-Za-z0-9_-]{11})#',
        '#youtube\.com/(?:watch\?v=|embed/|shorts/)([A-Za-z0-9_-]{11})#',
        '#youtube\.com/.*[?&]v=([A-Za-z0-9_-]{11})#',
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $url, $m)) return $m[1];
    }
    return null;
};

// main.js sets the first slide background with these breakpoints, falling
// back to the big image when a size is missing; preloading the same file lets
// the browser fetch the LCP image before the scripts run.
$firstSlide = reset($slides);
if ($firstSlide && !empty($firstSlide['path']) && !$youtubeIdFromUrl($firstSlide['video'] ?? null)) {
    AssetsManager::preloadImage(($firstSlide['path_small'] ?? '') ?: $firstSlide['path'], '(max-width: 768px)');
    AssetsManager::preloadImage(($firstSlide['path_medium'] ?? '') ?: $firstSlide['path'], '(min-width: 769px) and (max-width: 1600px)');
    AssetsManager::preloadImage($firstSlide['path'], '(min-width: 1601px)');
}

if (!empty($slides)) { ?>
	
    <section class="hero-wrapper hero-1 band">
        <?php $slideshowTexts = DevCarl\Services\SiteContext::get()->texts; ?>
        <div class="hero-slider-active owl-carousel" data-prev="<?php echo HtmlUtils::escape($slideshowTexts['PREV'] ?? 'Prev'); ?>" data-next="<?php echo HtmlUtils::escape($slideshowTexts['NEXT'] ?? 'Next'); ?>">

            <?php
            foreach ($slides as $i => $slide) {
                $ytId = $youtubeIdFromUrl($slide['video'] ?? null); ?>
                
                <div class="single-slide bg-cover<?php echo $ytId ? ' has-video' : ''; ?>"
                    <?php if ($ytId): ?>
                        data-yt="<?php echo htmlspecialchars($ytId, ENT_QUOTES, 'UTF-8'); ?>"
                    <?php else: ?>
                        data-bg="<?php echo HtmlUtils::url($slide['path']); ?>"
                        <?php if (!empty($slide['path_medium'])): ?>data-bg-medium="<?php echo HtmlUtils::url($slide['path_medium']); ?>"<?php endif; ?>
                        <?php if (!empty($slide['path_small'])): ?>data-bg-small="<?php echo HtmlUtils::url($slide['path_small']); ?>"<?php endif; ?>
                    <?php endif; ?>>
                    
                    <?php
                    if ($ytId) { ?>

                        <div class="hero-video" aria-hidden="true">
                            <iframe 
                                src="https://www.youtube-nocookie.com/embed/<?php echo $ytId; ?>?autoplay=1&mute=1&loop=1&playlist=<?php echo $ytId; ?>&controls=0&rel=0&modestbranding=1&playsinline=1"
                                frameborder="0" 
                                allow="autoplay; fullscreen; picture-in-picture" 
                                allowfullscreen 
                                title="YouTube video background">
                            </iframe>
                        </div>

                        <?php
                    } ?>

                    <?php
                    if (!empty($slide['legend'])) { ?>

                        <div class="container">
                            <div class="row">
                                <div class="col-12 col-lg-8">
                                    <div class="hero-contents pe-lg-3">
                                        <?php echo HtmlUtils::sanitizeRichText($slide['legend']); ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php
                    } ?>
                </div>

                <?php
            } ?>
            
        </div>
        <div class="slider-nav"></div>
    </section>

    <?php
} ?>

<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die("Direct access not permitted");
        
$file_path = $widget->getMainFile(false);
$videoPath = is_string($file_path) ? parse_url($file_path, PHP_URL_PATH) : null;
$isMp4 = is_string($videoPath) && strtolower(pathinfo($videoPath, PATHINFO_EXTENSION)) === 'mp4';

if(!empty($file_path) && $isMp4){ ?>
        
    <div class="container">
        <div class="video-background">
            <video autoplay muted playsinline loop preload="none" class="lazy-video" aria-hidden="true" tabindex="-1">
                <source data-src="<?php echo HtmlUtils::url($file_path); ?>" type="video/mp4">
            </video>
            <div class="video-content text-white col-12 col-xxl-6">
                <?php echo HtmlUtils::sanitizeRichText($widget->content); ?>
            </div>
        </div>
    </div>
    
    <?php
} ?>

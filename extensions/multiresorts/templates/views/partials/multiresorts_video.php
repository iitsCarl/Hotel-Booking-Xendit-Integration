<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Media\VideoEmbed;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Video of a hotel or a destination: a picture and a button, the player of
 * YouTube or Vimeo only once the visitor plays it (public/js/multiresorts.js),
 * so that nothing is asked of the provider before. A theme may replace this
 * file.
 *
 * @var string $videoUrl Address pasted in the administration.
 * @var string $videoPoster Picture shown before the video plays, or ''.
 * @var string $videoTitle
 */
$video = VideoEmbed::parse((string) ($videoUrl ?? ''));
if ($video === null) {
    return;
}
// The script that starts the player, on the pages that do not load it already.
ViewHelper::addScript();
$videoLabel = ViewHelper::text('MR_PLAY_VIDEO', 'Play the video');
?>
<figure class="mr-video" data-mr-video="<?php echo HtmlUtils::escape($video['embed']); ?>" data-title="<?php echo HtmlUtils::escape($videoTitle ?? ''); ?>">
    <button type="button" class="mr-video__play" data-mr-video-play aria-label="<?php echo HtmlUtils::escape($videoLabel . ' · ' . ($videoTitle ?? '')); ?>">
        <?php if (($videoPoster ?? '') !== ''): ?>
            <img src="<?php echo HtmlUtils::url($videoPoster); ?>" alt="" loading="lazy" decoding="async">
        <?php endif; ?>
        <span class="mr-video__icon"><i class="fa-light fa-play" aria-hidden="true"></i></span>
        <span class="mr-video__label"><?php echo HtmlUtils::escape($videoLabel); ?></span>
    </button>
    <figcaption class="mr-video__notice"><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_VIDEO_NOTICE', 'The video is loaded from %s when you play it.'), VideoEmbed::providerName($video['provider']))); ?></figcaption>
</figure>

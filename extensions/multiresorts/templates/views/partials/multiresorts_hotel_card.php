<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/** @var \DevCarl\Extensions\Multiresorts\Models\Hotel $hotel */
$cardImage = $hotel->getMainImage('medium');
$cardExcerpt = ViewHelper::excerpt($hotel->descr !== '' ? $hotel->descr : $hotel->text, 120);
// With a searched stay (hotels page), the card shows the price of the stay and links to the rooms.
$cardSearch = isset($search) && $search->isValid() && isset($stayOffers) && array_key_exists($hotel->id, $stayOffers);
$cardOffer = $cardSearch ? $stayOffers[$hotel->id] : null;
$cardPath = $cardSearch && $hotel->path !== '' ? $hotel->path . '?' . $search->queryString() . '#rooms' : $hotel->path;
?>
<article class="col-12 col-md-6 col-lg-4">
    <div class="mr-card h-100<?php echo $cardSearch && $cardOffer === null ? ' is-unavailable' : ''; ?>">
        <a class="mr-card__media" href="<?php echo HtmlUtils::url($cardPath); ?>" tabindex="-1" aria-hidden="true">
            <?php if ($cardImage['path'] !== ''): ?>
                <img src="<?php echo HtmlUtils::url($cardImage['path']); ?>" alt="" width="<?php echo (int) $cardImage['w']; ?>" height="<?php echo (int) $cardImage['h']; ?>" loading="lazy" decoding="async">
            <?php else: ?>
                <span class="mr-card__placeholder"><i class="fa-light fa-hotel"></i></span>
            <?php endif; ?>
            <?php if ($hotel->destination !== null): ?>
                <span class="mr-card__badge"><i class="fa-light fa-location-dot" aria-hidden="true"></i> <?php echo HtmlUtils::escape($hotel->destination->name !== '' ? $hotel->destination->name : $hotel->destination->title); ?></span>
            <?php endif; ?>
        </a>
        <div class="mr-card__body">
            <?php echo ViewHelper::stars($hotel->stars); ?>
            <?php echo ViewHelper::rating($hotel->rating); ?>
            <h3 class="mr-card__title"><a href="<?php echo HtmlUtils::url($cardPath); ?>"><?php echo HtmlUtils::escape($hotel->title); ?></a></h3>
            <?php if ($hotel->subtitle !== ''): ?>
                <p class="mr-card__subtitle"><?php echo HtmlUtils::escape($hotel->subtitle); ?></p>
            <?php endif; ?>
            <?php echo ViewHelper::facilityIcons($hotel->facilities, 6); ?>
            <?php if ($cardExcerpt !== ''): ?>
                <p class="mr-card__text"><?php echo HtmlUtils::escape($cardExcerpt); ?></p>
            <?php endif; ?>
            <div class="mr-card__footer">
                <?php if ($cardSearch && $cardOffer !== null): ?>
                    <div class="mr-price">
                        <strong><?php echo ViewHelper::cents($cardOffer['total']); ?></strong>
                        <small><?php echo HtmlUtils::escape(sprintf(
                            ViewHelper::text('MR_FOR_STAY_ROOMS', 'for %1$s, %2$s'),
                            sprintf($search->nights() > 1 ? ViewHelper::text('MR_N_NIGHTS', '%d nights') : ViewHelper::text('MR_N_NIGHT', '%d night'), $search->nights()),
                            sprintf($cardOffer['rooms'] > 1 ? ViewHelper::text('MR_N_ROOMS', '%d rooms') : ViewHelper::text('MR_N_ROOM', '%d room'), $cardOffer['rooms'])
                        )); ?></small>
                        <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_TAXES_INCLUDED', 'taxes and fees included')); ?></small>
                    </div>
                    <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($cardPath); ?>"><?php echo HtmlUtils::escape(ViewHelper::text('MR_SEE_ROOMS', 'See rooms')); ?></a>
                <?php elseif ($cardSearch): ?>
                    <span class="mr-unavailable"><i class="fa-light fa-calendar-xmark" aria-hidden="true"></i> <?php echo HtmlUtils::escape(ViewHelper::text('MR_UNAVAILABLE_DATES', 'Not available on these dates')); ?></span>
                    <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($cardPath); ?>"><?php echo HtmlUtils::escape(ViewHelper::text('MR_SEE_NEAR_DATES', 'See nearby dates')); ?></a>
                <?php else: ?>
                    <?php if ($hotel->minPrice > 0): ?>
                        <div class="mr-price">
                            <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_FROM', 'From')); ?></small>
                            <strong><?php echo ViewHelper::price($hotel->minPrice); ?></strong>
                            <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_PER_NIGHT', 'per night')); ?></small>
                        </div>
                    <?php endif; ?>
                    <a class="btn btn-primary btn-sm" href="<?php echo HtmlUtils::url($cardPath); ?>"><?php echo HtmlUtils::escape(ViewHelper::text('MR_DISCOVER', 'Discover')); ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</article>

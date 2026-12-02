<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Booking\CartLine;
use DevCarl\Extensions\Multiresorts\Booking\SelectionSummary;
use DevCarl\Extensions\Multiresorts\Pricing\RoomQuote;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Room type of a hotel page. Without a stay: its description and "from"
 * price. With a stay ($roomRow): its offers, the number of rooms chosen for
 * each and the guests of each room (see multiresorts_room_selection.php).
 *
 * @var \DevCarl\Extensions\Multiresorts\Models\Room $room
 * @var array{room:\DevCarl\Extensions\Multiresorts\Pricing\RoomSpec,quote:RoomQuote,fit:array,hostsAll:bool}|null $roomRow
 */
$roomPhotos = [];
foreach ($room->images ?? [] as $image) {
    $big = ViewHelper::imageUrl('room', $image, 'big');
    $medium = ViewHelper::imageUrl('room', $image, 'medium');
    if ($big !== '' || $medium !== '') {
        $roomPhotos[] = ['big' => $big !== '' ? $big : $medium, 'medium' => $medium !== '' ? $medium : $big];
    }
}
$roomText = HtmlUtils::sanitizeRichText($room->text);
$roomQuote = $roomRow !== null ? $roomRow['quote'] : null;
$roomBookable = $roomQuote !== null && $roomQuote->isAvailable();
$roomOffers = [];
if ($roomQuote !== null) {
    foreach ($roomQuote->offers as $offer) {
        if ($offer->available || isset($unitsByOffer[$room->id . ':' . $offer->plan->id])) {
            $roomOffers[] = $offer;
        }
    }
    usort($roomOffers, static function ($a, $b) {
        return $a->total <=> $b->total;
    });
}
// Texts compared without case, spaces or final punctuation.
$normalize = static function (string $text): string {
    return rtrim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim($text))), ' .!');
};
$maxUnits = $roomQuote !== null ? min($roomQuote->availableUnits, \DevCarl\Extensions\Multiresorts\Booking\RoomSelection::MAX_UNITS) : 0;
?>
<article class="mr-room-card<?php echo $roomRow !== null && !$roomBookable ? ' is-unavailable' : ''; ?>" id="room-<?php echo HtmlUtils::escape($room->alias); ?>"
    data-mr-room="<?php echo (int) $room->id; ?>" data-max-adults="<?php echo max(1, (int) $room->maxAdults); ?>" data-max-children="<?php echo max(0, (int) $room->maxChildren); ?>" data-max-people="<?php echo max(1, (int) $room->maxPeople); ?>" data-units="<?php echo (int) $maxUnits; ?>">
    <div class="mr-room-card__head">
        <?php if ($roomPhotos !== []): ?>
            <div class="mr-room-card__photo" data-mr-gallery>
                <?php foreach ($roomPhotos as $index => $photo): ?>
                    <a href="<?php echo HtmlUtils::url($photo['big']); ?>" class="<?php echo $index > 0 ? 'd-none' : ''; ?>" title="<?php echo HtmlUtils::escape($room->title); ?>">
                        <?php if ($index === 0): ?>
                            <img src="<?php echo HtmlUtils::url($photo['medium']); ?>" alt="<?php echo HtmlUtils::escape($room->title); ?>" loading="lazy" decoding="async">
                            <?php if (count($roomPhotos) > 1): ?><span class="mr-room-card__count"><i class="fa-light fa-images" aria-hidden="true"></i> <?php echo count($roomPhotos); ?></span><?php endif; ?>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="mr-room-card__photo mr-room-card__photo--empty"><i class="fa-light fa-bed" aria-hidden="true"></i></div>
        <?php endif; ?>
        <div class="mr-room-card__info">
            <h3 class="mr-room-card__title"><?php echo HtmlUtils::escape($room->title); ?></h3>
            <?php if ($room->subtitle !== ''): ?>
                <p class="mr-room-card__subtitle"><?php echo HtmlUtils::escape($room->subtitle); ?></p>
            <?php endif; ?>
            <?php if ($roomRow !== null && $roomBookable && $roomRow['hostsAll']): ?>
                <span class="mr-badge mr-badge--success"><i class="fa-light fa-check" aria-hidden="true"></i> <?php echo HtmlUtils::escape(ViewHelper::text('MR_FITS_SEARCH', 'Suits your search')); ?></span>
            <?php endif; ?>
            <ul class="mr-room-card__specs nostyle">
                <?php if ($room->maxPeople > 0): ?>
                    <li><i class="fa-light fa-fw fa-user-group" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_MAX_GUESTS', 'Up to %d guests'), $room->maxPeople)); ?></li>
                <?php endif; ?>
                <?php if ($room->size !== null): ?>
                    <li><i class="fa-light fa-fw fa-ruler-combined" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_ROOM_SIZE', '%d m²'), $room->size)); ?></li>
                <?php endif; ?>
                <?php foreach (array_slice($room->facilities, 0, 4) as $facility): ?>
                    <li><i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($facility->icon !== '' ? $facility->icon : 'check'); ?>" aria-hidden="true"></i> <?php echo HtmlUtils::escape($facility->name); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if (trim(strip_tags($roomText)) !== '' || $room->descr !== '' || count($room->facilities) > 4): ?>
                <details class="mr-room-card__details">
                    <summary><?php echo HtmlUtils::escape(ViewHelper::text('MR_ROOM_DETAILS', 'Room details and facilities')); ?></summary>
                    <?php if (trim(strip_tags($roomText)) !== ''): ?>
                        <div class="mr-room-card__text"><?php echo $roomText; ?></div>
                    <?php elseif ($room->descr !== ''): ?>
                        <p class="mr-room-card__text"><?php echo HtmlUtils::escape($room->descr); ?></p>
                    <?php endif; ?>
                    <?php if ($room->facilities): ?>
                        <ul class="mr-facilities nostyle">
                            <?php foreach ($room->facilities as $facility): ?>
                                <li><i class="fa-light fa-fw fa-<?php echo HtmlUtils::classNames($facility->icon !== '' ? $facility->icon : 'check'); ?>" aria-hidden="true"></i> <?php echo HtmlUtils::escape($facility->name); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </details>
            <?php endif; ?>
            <?php if ($roomRow === null && $room->price > 0): ?>
                <p class="mr-price mb-0">
                    <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_FROM', 'From')); ?></small>
                    <strong><?php echo ViewHelper::price($room->price); ?></strong>
                    <small><?php echo HtmlUtils::escape(ViewHelper::text('MR_PER_NIGHT', 'per night')); ?></small>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($roomRow !== null && !$roomBookable):
        $reason = $roomQuote->reasons !== [] ? $roomQuote->reasons[0] : RoomQuote::NO_RATE;
        $message = ViewHelper::text(CartLine::reasonKey($reason), '');
        if ($reason === RoomQuote::MIN_STAY && $roomQuote->minStay !== null) {
            $message = sprintf(ViewHelper::text('MR_MIN_STAY_NIGHTS', 'Minimum stay of %d nights on these dates'), $roomQuote->minStay);
        } elseif ($reason === RoomQuote::MAX_STAY && $roomQuote->maxStay !== null) {
            $message = sprintf(ViewHelper::text('MR_MAX_STAY_NIGHTS', 'Maximum stay of %d nights on these dates'), $roomQuote->maxStay);
        } ?>
        <p class="mr-room-card__reason"><i class="fa-light fa-calendar-xmark" aria-hidden="true"></i> <?php echo HtmlUtils::escape($message !== '' ? $message : ViewHelper::text('MR_UNAVAILABLE_DATES', 'Not available on these dates')); ?></p>
    <?php elseif ($roomRow !== null): ?>
        <div class="mr-offers">
            <div class="mr-offers__head" aria-hidden="true">
                <span><?php echo HtmlUtils::escape(ViewHelper::text('MR_OFFER', 'Offer')); ?></span>
                <span><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_PRICE_FOR_STAY', 'Price for %s'), sprintf($search->nights() > 1 ? ViewHelper::text('MR_N_NIGHTS', '%d nights') : ViewHelper::text('MR_N_NIGHT', '%d night'), $search->nights()))); ?></span>
                <span><?php echo HtmlUtils::escape(ViewHelper::text('MR_ROOMS_COUNT', 'Rooms')); ?></span>
            </div>
            <?php foreach ($roomOffers as $offer):
                $plan = $offer->plan;
                $offerKey = $room->id . ':' . $plan->id;
                $offerUnits = $unitsByOffer[$offerKey] ?? [];
                $fees = $offer->total - $offer->roomAmount; ?>
                <div class="mr-offer" data-mr-offer="<?php echo HtmlUtils::escape($offerKey); ?>" data-room="<?php echo (int) $room->id; ?>" data-plan="<?php echo (int) $plan->id; ?>">
                    <div class="mr-offer__info">
                        <strong class="mr-offer__title"><?php echo HtmlUtils::escape($plan->title); ?></strong>
                        <?php
                        // Conditions of the plan, without repeating its name or each other.
                        $terms = [];
                        if ($plan->mealPlan !== 'none') {
                            $terms[] = ['', 'mug-hot', ViewHelper::text('MR_MEAL_' . strtoupper($plan->mealPlan), $plan->mealPlan)];
                        }
                        if (!$plan->refundable) {
                            $terms[] = ['mr-offer__strict', 'ban', ViewHelper::text('MR_NON_REFUNDABLE', 'Non-refundable')];
                        } elseif ($plan->freeCancellationDays !== null) {
                            $terms[] = ['mr-offer__flexible', 'check', $plan->freeCancellationDays === 0
                                ? ViewHelper::text('MR_FREE_CANCELLATION_ARRIVAL', 'Free cancellation until the day of arrival')
                                : sprintf(ViewHelper::text('MR_FREE_CANCELLATION', 'Free cancellation up to %d days before arrival'), $plan->freeCancellationDays)];
                        }
                        if ($plan->description !== '') {
                            $terms[] = ['mr-offer__note', '', $plan->description];
                        }
                        $seen = [$normalize($plan->title)];
                        $terms = array_filter($terms, static function (array $term) use (&$seen, $normalize) {
                            $key = $normalize($term[2]);
                            if (in_array($key, $seen, true)) {
                                return false;
                            }
                            $seen[] = $key;
                            return true;
                        });
                        ?>
                        <?php if ($terms !== []): ?>
                            <ul class="mr-offer__terms nostyle">
                                <?php foreach ($terms as [$termClass, $termIcon, $termText]): ?>
                                    <li<?php echo $termClass !== '' ? ' class="' . $termClass . '"' : ''; ?>><?php echo $termIcon !== '' ? '<i class="fa-light fa-fw fa-' . $termIcon . '" aria-hidden="true"></i> ' : ''; ?><?php echo HtmlUtils::escape($termText); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <div class="mr-offer__price">
                        <strong><?php echo ViewHelper::cents($offer->total); ?></strong>
                        <small><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_PRICE_FOR_GUESTS', 'for %s'), SelectionSummary::guests($roomRow['fit']['adults'], count($roomRow['fit']['ages'])))); ?></small>
                        <small><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_PER_NIGHT_AVERAGE', '%s per night'), strip_tags(ViewHelper::cents((int) round($offer->total / max(1, count($offer->nights))))))); ?></small>
                        <?php if ($fees > 0): ?>
                            <small><?php echo HtmlUtils::escape(sprintf(ViewHelper::text('MR_FEES_INCLUDED', 'incl. %s taxes and fees'), strip_tags(ViewHelper::cents($fees)))); ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="mr-offer__qty">
                        <label class="visually-hidden" for="mr-qty-<?php echo HtmlUtils::escape($room->id . '-' . $plan->id); ?>"><?php echo HtmlUtils::escape(ViewHelper::text('MR_ROOMS_COUNT', 'Rooms')); ?></label>
                        <select id="mr-qty-<?php echo HtmlUtils::escape($room->id . '-' . $plan->id); ?>" name="qty[<?php echo (int) $room->id; ?>][<?php echo (int) $plan->id; ?>]" data-mr-qty>
                            <?php for ($count = 0; $count <= max($maxUnits, count($offerUnits)); $count++): ?>
                                <option value="<?php echo $count; ?>"<?php echo $count === count($offerUnits) ? ' selected' : ''; ?>><?php echo $count; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="mr-offer__units" data-mr-units>
                        <?php foreach ($offerUnits as $unit) {
                            echo $renderUnit($unit, $room, $unitNumber++);
                        } ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if ($roomQuote->availableUnits > 0 && $roomQuote->availableUnits <= 3): ?>
                <p class="mr-offers__scarcity"><i class="fa-light fa-fire" aria-hidden="true"></i> <?php echo HtmlUtils::escape(sprintf(
                    $roomQuote->availableUnits > 1 ? ViewHelper::text('MR_ROOMS_LEFT', 'Only %d rooms left') : ViewHelper::text('MR_ROOM_LEFT', 'Only %d room left'),
                    $roomQuote->availableUnits
                )); ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</article>

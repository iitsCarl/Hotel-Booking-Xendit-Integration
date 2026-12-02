<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Reviews of a hotel on its page: the average and the ratings, the reviews
 * of the page with the answers of the hotel, and how the reviews are
 * collected and checked (information owed to the readers of online reviews).
 * Themes may override this partial.
 *
 * @var \DevCarl\Extensions\Multiresorts\Models\Hotel $hotel
 * @var array{list:array,page:int,pages:int,unverified:bool} $reviews
 */
$e = static function ($value): string {
    return HtmlUtils::escape((string) $value);
};
$t = static function (string $key, string $fallback): string {
    return ViewHelper::text($key, $fallback);
};
$rating = $hotel->rating;
// Links of the other pages of reviews keep the stay searched.
parse_str((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY), $reviewsQuery);
$pageLink = static function (int $page) use ($reviewsQuery, $hotel): string {
    $query = array_diff_key($reviewsQuery, ['reviews' => true]) + ($page > 1 ? ['reviews' => $page] : []);

    return ($hotel->path !== '' ? $hotel->path : '') . ($query !== [] ? '?' . http_build_query($query) : '') . '#reviews';
};
?>
<section id="reviews" class="mr-reviews">
    <div class="container">
        <h2 class="mr-section-title"><?php echo $e($t('MR_REVIEWS', 'Guest reviews')); ?></h2>
        <?php if ($rating === null): ?>
            <p class="mr-hint"><i class="fa-light fa-comments" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEWS_NONE', 'No review yet. The guests who book on this site are invited to review their stay.')); ?></p>
        <?php else:
            $word = ReviewRules::label((float) $rating['average']); ?>
            <div class="mr-reviews__summary">
                <div class="mr-reviews__score">
                    <p class="mr-reviews__average"><strong><?php echo $e(ViewHelper::average((float) $rating['average'])); ?></strong><span>/5</span></p>
                    <div>
                        <?php echo ViewHelper::reviewStars((int) round((float) $rating['average'])); ?>
                        <?php if ($word !== ''): ?>
                            <p class="mr-reviews__word"><?php echo $e($t($word, '')); ?></p>
                        <?php endif; ?>
                        <p class="mr-reviews__count"><?php echo $e(sprintf($rating['count'] > 1 ? $t('MR_REVIEWS_COUNT', '%d reviews') : $t('MR_REVIEWS_COUNT_ONE', '%d review'), $rating['count'])); ?></p>
                    </div>
                </div>
                <dl class="mr-reviews__bars" aria-label="<?php echo $e($t('MR_RATING_DISTRIBUTION', 'Ratings')); ?>">
                    <?php foreach ($rating['distribution'] as $stars => $number):
                        $share = $rating['count'] > 0 ? (int) round($number * 100 / $rating['count']) : 0; ?>
                        <div class="mr-reviews__bar">
                            <dt><?php echo (int) $stars; ?> <i class="fa-solid fa-star" aria-hidden="true"></i><span class="visually-hidden"> / 5</span></dt>
                            <dd><span class="mr-reviews__track" aria-hidden="true"><span style="width: <?php echo $share; ?>%"></span></span> <span class="mr-reviews__number"><?php echo (int) $number; ?></span></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>

            <div class="mr-reviews__list">
                <?php foreach ($reviews['list'] as $review):
                    $trip = (string) ($review['trip'] ?? '');
                    $stay = (int) ($review['stay_date'] ?? 0) > 0 ? ViewHelper::date(gmdate('Y-m-d', (int) $review['stay_date']), 'MMMM y') : ''; ?>
                    <article class="mr-review">
                        <header class="mr-review__head">
                            <?php echo ViewHelper::reviewStars((int) $review['rating']); ?>
                            <?php if ((string) $review['title'] !== ''): ?>
                                <h3 class="mr-review__title"><?php echo $e($review['title']); ?></h3>
                            <?php endif; ?>
                        </header>
                        <?php if (trim((string) $review['text']) !== ''): ?>
                            <div class="mr-review__text"><?php echo nl2br($e($review['text']), false); ?></div>
                        <?php endif; ?>
                        <p class="mr-review__meta">
                            <strong><?php echo $e($review['name']); ?></strong>
                            <?php if ($trip !== ''): ?><span><?php echo $e($t('MR_REVIEW_TRIP_' . strtoupper($trip), $trip)); ?></span><?php endif; ?>
                            <?php if ($stay !== ''): ?><span><?php echo $e(sprintf($t('MR_REVIEW_STAYED', 'Stayed in %s'), $stay)); ?></span><?php endif; ?>
                            <?php if ((int) $review['verified'] === 1): ?>
                                <span class="mr-review__verified"><i class="fa-light fa-circle-check" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEW_VERIFIED', 'Verified stay')); ?></span>
                            <?php endif; ?>
                            <span class="mr-review__date"><?php echo $e(sprintf($t('MR_REVIEW_PUBLISHED_ON', 'Published on %s'), ViewHelper::date(gmdate('Y-m-d', (int) ($review['publish_date'] ?: $review['add_date'])), 'd MMMM y'))); ?></span>
                        </p>
                        <?php if (trim((string) ($review['reply'] ?? '')) !== ''): ?>
                            <div class="mr-review__reply">
                                <p class="mr-review__reply-title"><i class="fa-light fa-reply" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEW_REPLY', 'Answer of the hotel')); ?></p>
                                <div><?php echo nl2br($e($review['reply']), false); ?></div>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($reviews['pages'] > 1): ?>
                <nav class="mr-reviews__pages" aria-label="<?php echo $e($t('MR_REVIEWS', 'Guest reviews')); ?>">
                    <?php if ($reviews['page'] > 1): ?>
                        <a class="btn btn-outline-primary btn-sm" href="<?php echo HtmlUtils::url($pageLink($reviews['page'] - 1)); ?>" rel="prev"><i class="fa-light fa-arrow-left" aria-hidden="true"></i> <?php echo $e($t('MR_REVIEWS_NEWER', 'Newer reviews')); ?></a>
                    <?php endif; ?>
                    <span class="mr-reviews__page"><?php echo (int) $reviews['page']; ?> / <?php echo (int) $reviews['pages']; ?></span>
                    <?php if ($reviews['page'] < $reviews['pages']): ?>
                        <a class="btn btn-outline-primary btn-sm" href="<?php echo HtmlUtils::url($pageLink($reviews['page'] + 1)); ?>" rel="next"><?php echo $e($t('MR_REVIEWS_OLDER', 'Older reviews')); ?> <i class="fa-light fa-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>

        <p class="mr-reviews__notice"><i class="fa-light fa-circle-info" aria-hidden="true"></i>
            <?php echo $e($t('MR_REVIEWS_NOTICE', 'The reviews marked Verified stay are left by guests after a stay booked on this site, on invitation. Each review is read before it is published, within 7 days, and refused only if it breaks these rules: abusive words, personal data, unrelated to the stay, advertising. A review is never refused because it is negative. Reviews are shown from the latest, and the average counts every published review.')); ?>
            <?php if ($reviews['unverified']): ?>
                <?php echo $e($t('MR_REVIEWS_NOTICE_IMPORTED', 'The reviews without this mention were collected by the previous version of the site, without checking the stay.')); ?>
            <?php endif; ?>
        </p>
    </div>
</section>

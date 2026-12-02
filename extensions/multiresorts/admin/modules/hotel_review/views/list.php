<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;

debug_backtrace() || die('Direct access not permitted');

/**
 * Reviews of the hotels of the user: checked by the administration,
 * answered by the hotel.
 *
 * @var array<int,string> $reviewHotels Hotels of the user.
 * @var array<int,array<string,mixed>> $reviewList
 * @var array<int,array{count:int,average:float,distribution:array<int,int>}> $reviewSummaries
 */
$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$stars = static function (int $rating) use ($text, $e): string {
    $label = sprintf($text('MR_REVIEW_STARS', '%d out of 5'), $rating);
    return '<span class="mr-review-stars" title="' . $e($label) . '">' . str_repeat('<i class="fa-solid fa-star" aria-hidden="true"></i>', $rating)
        . str_repeat('<i class="fa-light fa-star" aria-hidden="true"></i>', 5 - $rating) . '<span class="visually-hidden">' . $e($label) . '</span></span>';
};
$statusLabels = [
    ReviewRules::PENDING => ['bg-warning text-dark', $text('MR_REVIEW_PENDING', 'To check')],
    ReviewRules::PUBLISHED => ['bg-success', $text('MR_REVIEW_PUBLISHED', 'Published')],
    ReviewRules::REFUSED => ['bg-secondary', $text('MR_REVIEW_REFUSED', 'Refused')]
];
$filter = static function (int $hotel, string $status): string {
    return 'module=hotel_review&amp;view=list' . ($hotel > 0 ? '&amp;hotel=' . $hotel : '') . ($status !== '' ? '&amp;status=' . $status : '');
};
$action = static function (string $name) use ($reviewHotelId, $reviewStatus): string {
    return 'module=hotel_review&amp;view=list&amp;action=' . $name . ($reviewHotelId > 0 ? '&amp;hotel=' . (int) $reviewHotelId : '') . ($reviewStatus !== '' ? '&amp;status=' . $reviewStatus : '');
};
$summary = null;
if ($reviewHotelId > 0) {
    $summary = $reviewSummaries[$reviewHotelId] ?? null;
} elseif (count($reviewSummaries) === 1) {
    $summary = reset($reviewSummaries);
}
?>
<div class="container-fluid mr-reviews-admin">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            ob_start();
            if ($reviewSettingsUrl !== ''): ?>
                <a class="btn btn-outline-primary" href="<?php echo $e($reviewSettingsUrl); ?>"><i class="fa-light fa-sliders"></i> <?php echo $e($text('MR_SETTINGS', 'Settings')); ?></a>
            <?php endif;
            $contentHeaderActions = (string) ob_get_clean();
            $contentHeaderTitle = $text('MR_REVIEWS_TITLE', 'Guest reviews');
            $contentHeaderIcon = 'star';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <p class="text-muted small"><i class="fa-light fa-circle-info"></i> <?php echo $e($reviewModerate
                ? $text('MR_REVIEWS_HELP', 'After their stay, guests are invited by e-mail to review it. Read each review, then publish it, or refuse it for one of the rules: the guest is told why and may change it. The law forbids refusing a review because it is negative. The hotel answers under the review.')
                : $text('MR_REVIEWS_HELP_OWNER', 'After their stay, your guests are invited by e-mail to review it. The site checks each review before it is published; answer them: your answer is shown under the review.')); ?></p>
            <?php if (!$reviewEnabled): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_REVIEWS_OFF', 'Reviews are turned off: turn them on in the settings of Multi Resorts, Reviews tab, or in the form of a hotel.')); ?></div>
            <?php endif; ?>

            <?php if (count($reviewHotels) > 1): ?>
                <nav class="d-flex flex-wrap align-items-center gap-2 mb-2" aria-label="<?php echo $e($text('MR_HOTEL', 'Hotel')); ?>">
                    <a class="btn btn-sm <?php echo $reviewHotelId === 0 ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?php echo $filter(0, $reviewStatus); ?>"><?php echo $e($text('MR_ALL_HOTELS', 'All hotels')); ?></a>
                    <?php foreach ($reviewHotels as $id => $title): ?>
                        <a class="btn btn-sm <?php echo $id === $reviewHotelId ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?php echo $filter((int) $id, $reviewStatus); ?>"><?php echo $e($title); ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <nav class="d-flex flex-wrap align-items-center gap-2 mb-3" aria-label="<?php echo $e($text('MR_OWNER_STATUS', 'Status')); ?>">
                <a class="btn btn-sm <?php echo $reviewStatus === '' ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?php echo $filter((int) $reviewHotelId, ''); ?>"><?php echo $e($text('MR_REVIEWS_ALL', 'All')); ?></a>
                <?php foreach ($statusLabels as $status => [, $label]): ?>
                    <a class="btn btn-sm <?php echo $reviewStatus === $status ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?php echo $filter((int) $reviewHotelId, $status); ?>"><?php echo $e($label); ?><?php if ($status === ReviewRules::PENDING && $reviewPending > 0): ?> <span class="badge bg-warning text-dark"><?php echo (int) $reviewPending; ?></span><?php endif; ?></a>
                <?php endforeach; ?>
                <?php if ($summary !== null && $summary['count'] > 0): ?>
                    <span class="ms-auto small"><i class="fa-solid fa-star text-warning" aria-hidden="true"></i> <strong><?php echo $e(number_format($summary['average'], 1)); ?></strong>/5
                        · <?php echo $e(sprintf($summary['count'] > 1 ? $text('MR_REVIEWS_COUNT', '%d published reviews') : $text('MR_REVIEWS_COUNT_ONE', '%d published review'), $summary['count'])); ?></span>
                <?php endif; ?>
            </nav>

            <?php if ($reviewList === []): ?>
                <p class="text-muted"><?php echo $e($text('MR_REVIEW_NONE', 'No review here yet.')); ?></p>
            <?php endif; ?>

            <?php foreach ($reviewList as $review):
                $status = (string) $review['status'];
                [$badge, $label] = $statusLabels[$status] ?? $statusLabels[ReviewRules::PENDING];
                $id = (int) $review['id'];
                $trip = (string) ($review['trip'] ?? '');
                $refusal = (string) ($review['refusal'] ?? ''); ?>
                <section class="card admin-panel-card mb-3 mr-review-admin<?php echo $status === ReviewRules::PENDING ? ' is-new' : ''; ?>" id="review-<?php echo $id; ?>">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="badge <?php echo $badge; ?>"><?php echo $e($label); ?></span>
                                <?php if ((int) $review['verified'] === 1): ?>
                                    <span class="badge bg-light text-dark border"><i class="fa-light fa-circle-check" aria-hidden="true"></i> <?php echo $e($text('MR_REVIEW_VERIFIED', 'Verified stay')); ?></span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border"><?php echo $e($text('MR_REVIEW_IMPORTED', 'Previous site')); ?></span>
                                <?php endif; ?>
                                <strong><?php echo $e($reviewHotels[(int) $review['id_hotel']] ?? ''); ?></strong>
                            </div>
                            <span class="text-muted small"><?php echo $e(sprintf($text('MR_OWNER_SENT_ON', 'Sent on %s'), date('Y-m-d H:i', (int) ($review['edit_date'] ?: $review['add_date'])))); ?></span>
                        </div>
                        <p class="mb-1"><?php echo $stars((int) $review['rating']); ?>
                            <?php if ((string) $review['title'] !== ''): ?> <strong class="ms-1"><?php echo $e($review['title']); ?></strong><?php endif; ?>
                        </p>
                        <?php if (trim((string) $review['text']) !== ''): ?>
                            <blockquote class="border-start border-3 ps-3 mb-2"><?php echo nl2br($e($review['text']), false); ?></blockquote>
                        <?php endif; ?>
                        <p class="small text-muted mb-2">
                            <i class="fa-light fa-user" aria-hidden="true"></i> <?php echo $e($review['name']); ?>
                            <?php if ($trip !== ''): ?> · <?php echo $e($text('MR_REVIEW_TRIP_' . strtoupper($trip), $trip)); ?><?php endif; ?>
                            <?php if ((int) $review['stay_date'] > 0): ?> · <?php echo $e(sprintf($text('MR_REVIEW_STAY', 'Stay of %s'), gmdate('Y-m-d', (int) $review['stay_date']))); ?><?php endif; ?>
                            <?php if ((string) ($review['reference'] ?? '') !== ''): ?>
                                · <a href="module=booking&amp;view=form&amp;id=<?php echo (int) $review['id_booking']; ?>"><?php echo $e($review['reference']); ?></a>
                            <?php endif; ?>
                        </p>
                        <?php if ($status === ReviewRules::REFUSED && $refusal !== ''): ?>
                            <p class="small mb-2"><i class="fa-light fa-ban" aria-hidden="true"></i> <?php echo $e(sprintf($text('MR_REVIEW_REFUSED_FOR', 'Refused: %s'), $text('MR_REVIEW_REASON_' . strtoupper($refusal), $refusal))); ?></p>
                        <?php endif; ?>

                        <?php if ($reviewModerate): ?>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                                <?php if ($status !== ReviewRules::PUBLISHED): ?>
                                    <form method="post" action="<?php echo $action('publish'); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                                        <button type="submit" class="btn btn-sm btn-success"><i class="fa-light fa-check"></i> <?php echo $e($text('MR_REVIEW_PUBLISH', 'Publish')); ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($status !== ReviewRules::REFUSED): ?>
                                    <form method="post" action="<?php echo $action('refuse'); ?>" class="d-flex flex-wrap align-items-center gap-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                                        <label class="visually-hidden" for="review-reason-<?php echo $id; ?>"><?php echo $e($text('MR_REVIEW_REASON', 'Reason')); ?></label>
                                        <select class="form-select form-select-sm w-auto" name="reason" id="review-reason-<?php echo $id; ?>" required>
                                            <option value=""><?php echo $e($text('MR_REVIEW_REASON_CHOOSE', 'Refuse because…')); ?></option>
                                            <?php foreach (ReviewRules::REASONS as $reason): ?>
                                                <option value="<?php echo $e($reason); ?>"><?php echo $e($text('MR_REVIEW_REASON_' . strtoupper($reason), $reason)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-light fa-ban"></i> <?php echo $e($text('MR_REVIEW_REFUSE', 'Refuse')); ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($reviewDelete): ?>
                                    <form method="post" action="<?php echo $action('delete'); ?>" class="ms-auto" data-mr-confirm="<?php echo $e($text('MR_REVIEW_DELETE_CONFIRM', 'Delete this review for good?')); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fa-light fa-trash-can"></i> <?php echo $e($text('MR_REVIEW_DELETE', 'Delete')); ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="<?php echo $action('reply'); ?>" class="mr-review-admin__reply">
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                            <input type="hidden" name="id" value="<?php echo $id; ?>">
                            <label class="form-label small fw-semibold" for="review-reply-<?php echo $id; ?>"><?php echo $e($text('MR_REVIEW_REPLY', 'Answer of the hotel')); ?></label>
                            <textarea class="form-control form-control-sm mb-2" name="reply" id="review-reply-<?php echo $id; ?>" rows="2" maxlength="2000" placeholder="<?php echo $e($text('MR_REVIEW_REPLY_PLACEHOLDER', 'Thank the guest, answer a remark: your answer is public.')); ?>"><?php echo $e($review['reply'] ?? ''); ?></textarea>
                            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fa-light fa-reply"></i> <?php echo $e($text('MR_REVIEW_REPLY_SAVE', 'Save the answer')); ?></button>
                            <?php if ((int) ($review['reply_date'] ?? 0) > 0): ?>
                                <span class="small text-muted ms-2"><?php echo $e(date('Y-m-d H:i', (int) $review['reply_date'])); ?></span>
                            <?php endif; ?>
                        </form>
                    </div>
                </section>
            <?php endforeach; ?>
        </main>
    </div>
</div>

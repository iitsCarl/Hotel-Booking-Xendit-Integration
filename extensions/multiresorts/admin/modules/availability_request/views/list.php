<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Booking\AvailabilityRequests;

debug_backtrace() || die('Direct access not permitted');

/**
 * Requests of the guests for stays that could not be booked.
 *
 * @var array<int,string> $requestHotels Hotels of the user.
 * @var array<int,array<string,mixed>> $requestList
 */
$text = static function ($key, $fallback) use ($adminContext) {
    $value = $adminContext->texts[$key] ?? '';
    return is_string($value) && $value !== '' ? $value : $fallback;
};
$e = static function ($value) {
    return HtmlUtils::escape((string) $value);
};
$day = static function ($timestamp): string {
    return gmdate('Y-m-d', (int) $timestamp);
};
$statusLabels = [
    AvailabilityRequests::NEW => ['bg-warning text-dark', $text('MR_REQUEST_NEW', 'To answer')],
    AvailabilityRequests::ANSWERED => ['bg-secondary', $text('MR_REQUEST_ANSWERED', 'Answered')],
    AvailabilityRequests::BOOKED => ['bg-success', $text('MR_REQUEST_BOOKED', 'Booked')]
];
?>
<div class="container-fluid mr-requests">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            ob_start();
            if ($requestSettingsUrl !== ''): ?>
                <a class="btn btn-outline-primary" href="<?php echo $e($requestSettingsUrl); ?>"><i class="fa-light fa-sliders"></i> <?php echo $e($text('MR_SETTINGS', 'Settings')); ?></a>
            <?php endif;
            $contentHeaderActions = (string) ob_get_clean();
            $contentHeaderTitle = $text('MR_AVAILABILITY_REQUESTS_TITLE', 'Requests when full');
            $contentHeaderIcon = 'envelope';
            require SYSBASE . PMS_ADMIN_FOLDER . '/views/partials/content_header.php';
            ?>

            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>

            <p class="text-muted small"><i class="fa-light fa-circle-info"></i> <?php echo $e($text('MR_AVAILABILITY_REQUESTS_HELP', 'Guests ask for a stay the site could not sell: every room taken, or not for sale yet. Answer them, or turn the request into a booking if a room can be found.')); ?></p>
            <?php if (!$requestEnabled): ?>
                <div class="alert alert-info"><?php echo $e($text('MR_AVAILABILITY_REQUESTS_OFF', 'Guests cannot send requests at the moment: turn them on in the settings of Multi Resorts, Booking tab.')); ?></div>
            <?php endif; ?>

            <?php if (count($requestHotels) > 1): ?>
                <nav class="d-flex flex-wrap align-items-center gap-2 mb-3" aria-label="<?php echo $e($text('MR_HOTEL', 'Hotel')); ?>">
                    <a class="btn btn-sm <?php echo $requestHotelId === 0 ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="module=availability_request&amp;view=list"><?php echo $e($text('MR_ALL_HOTELS', 'All hotels')); ?></a>
                    <?php foreach ($requestHotels as $id => $title): ?>
                        <a class="btn btn-sm <?php echo $id === $requestHotelId ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="module=availability_request&amp;view=list&amp;hotel=<?php echo (int) $id; ?>"><?php echo $e($title); ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if ($requestList === []): ?>
                <p class="text-muted"><?php echo $e($text('MR_REQUEST_NONE', 'No request yet.')); ?></p>
            <?php endif; ?>

            <?php foreach ($requestList as $request):
                $status = (string) $request['status'];
                [$badge, $label] = $statusLabels[$status] ?? $statusLabels[AvailabilityRequests::NEW];
                $ages = AvailabilityRequests::ages((string) $request['children_ages']);
                $name = trim($request['firstname'] . ' ' . $request['lastname']);
                $arrival = $day($request['arrival']);
                $departure = $day($request['departure']);
                $nights = (int) round(((int) $request['departure'] - (int) $request['arrival']) / 86400);
                $bookUrl = 'module=booking&view=edit&hotel=' . (int) $request['id_hotel'] . '&arrival=' . $arrival . '&departure=' . $departure . '&request=' . (int) $request['id'];
                $subject = sprintf($text('MR_REQUEST_REPLY_SUBJECT', 'Your request for %1$s – %2$s'), $arrival, $departure); ?>
                <section class="card admin-panel-card mb-3 mr-request<?php echo $status === AvailabilityRequests::NEW ? ' is-new' : ''; ?>" id="request-<?php echo (int) $request['id']; ?>">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="badge <?php echo $badge; ?>"><?php echo $e($label); ?></span>
                                <strong class="ms-1"><?php echo $e($requestHotels[(int) $request['id_hotel']] ?? ''); ?></strong>
                            </div>
                            <span class="text-muted small"><?php echo $e(sprintf($text('MR_OWNER_SENT_ON', 'Sent on %s'), date('Y-m-d H:i', (int) $request['add_date']))); ?></span>
                        </div>
                        <p class="mb-1"><i class="fa-light fa-calendar-days"></i> <strong><?php echo $e($arrival . ' → ' . $departure); ?></strong>
                            · <?php echo $e(sprintf($text('MR_NIGHTS', '%d nights'), $nights)); ?>
                            · <?php echo $e(sprintf($text('MR_REQUEST_PARTY', '%1$d adult(s), %2$d child(ren)'), (int) $request['adults'], count($ages))); ?>
                            <?php if ($ages !== []): ?><span class="text-muted">(<?php echo $e(implode(', ', $ages)); ?>)</span><?php endif; ?>
                        </p>
                        <p class="mb-2">
                            <i class="fa-light fa-user"></i> <?php echo $e($name); ?> ·
                            <a href="mailto:<?php echo $e($request['email']); ?>?subject=<?php echo rawurlencode($subject); ?>"><?php echo $e($request['email']); ?></a> ·
                            <a href="tel:<?php echo $e(preg_replace('/[^0-9+]/', '', (string) $request['phone'])); ?>"><?php echo $e($request['phone']); ?></a>
                        </p>
                        <?php if (trim((string) $request['message']) !== ''): ?>
                            <blockquote class="border-start border-3 ps-3 mb-3 small"><?php echo nl2br($e($request['message'])); ?></blockquote>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($status === AvailabilityRequests::BOOKED && (int) $request['id_booking'] > 0): ?>
                                <a class="btn btn-sm btn-outline-success" href="module=booking&amp;view=form&amp;id=<?php echo (int) $request['id_booking']; ?>"><i class="fa-light fa-calendar-check"></i> <?php echo $e($text('MR_REQUEST_SEE_BOOKING', 'See the booking')); ?></a>
                            <?php else: ?>
                                <a class="btn btn-sm btn-primary" href="<?php echo $e($bookUrl); ?>"><i class="fa-light fa-calendar-plus"></i> <?php echo $e($text('MR_REQUEST_BOOK', 'Turn into a booking')); ?></a>
                                <a class="btn btn-sm btn-outline-primary" href="mailto:<?php echo $e($request['email']); ?>?subject=<?php echo rawurlencode($subject); ?>"><i class="fa-light fa-reply"></i> <?php echo $e($text('MR_REQUEST_REPLY', 'Answer by e-mail')); ?></a>
                                <form method="post" action="module=availability_request&amp;view=list&amp;action=<?php echo $status === AvailabilityRequests::NEW ? 'answered' : 'reopen'; ?><?php echo $requestHotelId > 0 ? '&amp;hotel=' . (int) $requestHotelId : ''; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $e($csrf_token); ?>">
                                    <input type="hidden" name="id" value="<?php echo (int) $request['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        <?php if ($status === AvailabilityRequests::NEW): ?>
                                            <i class="fa-light fa-check"></i> <?php echo $e($text('MR_REQUEST_MARK_ANSWERED', 'Mark as answered')); ?>
                                        <?php else: ?>
                                            <i class="fa-light fa-rotate-left"></i> <?php echo $e($text('MR_REQUEST_REOPEN', 'To answer again')); ?>
                                        <?php endif; ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>
        </main>
    </div>
</div>

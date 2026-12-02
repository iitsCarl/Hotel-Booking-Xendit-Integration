<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * Public demo (PMS_DEMO): above a guest form, what becomes of the details a
 * visitor types, seen by every visitor of its administration and removed
 * every night. Nothing is shown on another site. A theme may replace this
 * file.
 *
 * @var bool $demoNotice
 */
if (empty($demoNotice)) {
    return;
} ?>
<p class="mr-demo-notice"><i class="fa-light fa-circle-info" aria-hidden="true"></i> <?php echo HtmlUtils::escape(ViewHelper::text('MR_DEMO_NOTICE', 'Demo: the bookings and requests made here can be seen by every visitor of the demo administration, and they are deleted every night. Do not type real details: no e-mail is sent to the address you enter.')); ?></p>

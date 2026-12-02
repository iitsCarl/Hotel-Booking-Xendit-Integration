<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\ViewHelper;

debug_backtrace() || die('Direct access not permitted');

/**
 * The online bookings in the privacy policy (PrivacySection). A text emptied
 * in the Texts module hides its paragraph. A theme may replace this file.
 *
 * @var array<int,array{key:string,args:string[]}> $privacySections
 */
$privacyFallbacks = [
    'MR_PRIVACY_BOOKINGS' => 'To book a stay, you give the name, e-mail address and phone number of the person booking, the number of guests and the age of the children, and your requests. They are used to handle your booking and to write to you about it (confirmation, payment, stay): performance of the contract. They are shared with the hotel of the stay, and kept as long as accounting law requires.',
    'MR_PRIVACY_ACCOUNT' => 'With a customer account, your bookings are gathered in My account, where you can change your details or delete the account. The bookings are then kept, as the law requires, without link to an account.',
    'MR_PRIVACY_PAYMENTS' => 'Online payments are handled by %s, who receive the card or account details directly: this site never sees them. Their own privacy policy applies to them.',
    'MR_PRIVACY_MAPS' => 'The maps are only drawn when you open them. Your browser then fetches their images from %s, who receives your IP address.',
    'MR_PRIVACY_VIDEOS' => 'A video is only loaded when you play it, from YouTube (without cookie before playing) or Vimeo (with “do not track”), who then receive your IP address.',
    'MR_PRIVACY_CALENDARS' => 'The calendars shared with booking platforms (Airbnb, Booking.com…) only hold the dates on which a room is taken, never the names or the details of the guests.'
];
?>
<section class="mr-privacy">
    <h2><?php echo HtmlUtils::escape(ViewHelper::text('MR_PRIVACY_TITLE', 'Online bookings')); ?></h2>
    <?php foreach ($privacySections as $section) {
        $text = ViewHelper::text($section['key'], $privacyFallbacks[$section['key']] ?? '');
        if (trim($text) === '') {
            continue;
        } ?>
        <p><?php echo HtmlUtils::escape($section['args'] !== [] ? vsprintf($text, $section['args']) : $text); ?></p>
    <?php } ?>
</section>

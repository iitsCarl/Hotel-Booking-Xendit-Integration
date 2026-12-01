<?php

/**
 * Front texts and e-mails of the payments: methods, prepayment, payment
 * pages, bookings awaiting their payment or cancelled for lack of payment.
 * Languages other than French use the English text; existing texts and
 * templates are left untouched.
 *
 * New e-mail placeholders: {payment_instructions} {due_now} {paid}
 * {balance} {deadline}; {payment} now tells the prepayment and the balance.
 */
return static function (\PDO $db): void {
    $texts = [
        'MR_STATUS_AWAITING_PAYMENT' => ['en' => 'awaiting payment', 'fr' => 'en attente de paiement'],
        'MR_PAYMENT_STRIPE' => ['en' => 'Card', 'fr' => 'Carte bancaire'],
        'MR_PAYMENT_STRIPE_NOTE' => ['en' => 'Card, Apple Pay or Google Pay, on the secure page of Stripe.', 'fr' => 'Carte, Apple Pay ou Google Pay, sur la page sécurisée de Stripe.'],
        'MR_PAYMENT_PAYPAL' => ['en' => 'PayPal', 'fr' => 'PayPal'],
        'MR_PAYMENT_PAYPAL_NOTE' => ['en' => 'On the secure page of PayPal.', 'fr' => 'Sur la page sécurisée de PayPal.'],
        'MR_PAYMENT_TRANSFER' => ['en' => 'Bank transfer', 'fr' => 'Virement bancaire'],
        'MR_PAYMENT_TRANSFER_NOTE' => ['en' => 'The bank details are given once the booking is made.', 'fr' => 'Les coordonnées bancaires vous sont données après la réservation.'],
        'MR_PAYMENT_CHECK' => ['en' => 'Check', 'fr' => 'Chèque'],
        'MR_PAYMENT_CHECK_NOTE' => ['en' => 'Where to send it is given once the booking is made.', 'fr' => 'Les modalités d’envoi vous sont données après la réservation.'],
        'MR_PAYMENT_ARRIVAL_NOTE' => ['en' => 'Nothing to pay now: everything is paid at the hotel.', 'fr' => 'Rien à payer maintenant : tout se règle à l’hôtel.'],
        'MR_PAY_NOW' => ['en' => 'now', 'fr' => 'maintenant'],
        'MR_PAY_WITHIN_DAYS' => ['en' => 'within %d days', 'fr' => 'sous %d jours'],
        'MR_PAY_BEFORE_ARRIVAL' => ['en' => 'before the arrival', 'fr' => 'avant l’arrivée'],
        'MR_PAY_AFTER_ACCEPTANCE' => ['en' => 'once the hotel accepts', 'fr' => 'après l’accord de l’hôtel'],
        'MR_REST_AT_HOTEL' => ['en' => '%s at the hotel', 'fr' => '%s à l’hôtel'],
        'MR_NOTHING_NOW' => ['en' => 'Nothing to pay now', 'fr' => 'Rien à payer maintenant'],
        'MR_PAY_AND_BOOK' => ['en' => 'Pay %s and book', 'fr' => 'Payer %s et réserver'],
        'MR_REQUEST_PAYMENT_NOTE' => ['en' => 'Nothing is charged before the hotel accepts your request; the prepayment is then asked by e-mail.', 'fr' => 'Rien n’est débité avant l’accord de l’hôtel ; l’acompte vous est alors demandé par e-mail.'],
        'MR_BOOKING_IS_AWAITING' => ['en' => 'Your rooms are held: pay the prepayment to confirm your booking.', 'fr' => 'Vos chambres vous sont réservées : réglez l’acompte pour confirmer votre réservation.'],
        'MR_BOOKING_IS_AWAITING_UNTIL' => ['en' => 'Your rooms are held until %s: pay the prepayment to confirm your booking.', 'fr' => 'Vos chambres vous sont réservées jusqu’au %s : réglez l’acompte pour confirmer votre réservation.'],
        'MR_DEPOSIT_DUE' => ['en' => 'To pay now: %s', 'fr' => 'À régler maintenant : %s'],
        'MR_DEPOSIT_DUE_BEFORE' => ['en' => 'To pay before %2$s: %1$s', 'fr' => 'À régler avant le %2$s : %1$s'],
        'MR_DEPOSIT_AFTER_ACCEPTANCE' => ['en' => 'Prepayment of %s asked once the hotel accepts', 'fr' => 'Acompte de %s demandé après l’accord de l’hôtel'],
        'MR_AMOUNT_PAID' => ['en' => 'Paid: %s', 'fr' => 'Déjà réglé : %s'],
        'MR_BALANCE_AT_HOTEL' => ['en' => 'Left to pay at the hotel: %s', 'fr' => 'Reste à régler à l’hôtel : %s'],
        'MR_PAID_IN_FULL' => ['en' => 'Stay fully paid', 'fr' => 'Séjour entièrement réglé'],
        'MR_PAY_WITH' => ['en' => 'Pay %1$s by %2$s', 'fr' => 'Payer %1$s par %2$s'],
        'MR_SECURE_PAYMENT' => ['en' => 'Secure payment: your card details never reach this site.', 'fr' => 'Paiement sécurisé : vos coordonnées bancaires ne transitent jamais par ce site.'],
        'MR_PAY_ONLINE_AT' => ['en' => 'Pay %s online on the page of your booking:', 'fr' => 'Réglez %s en ligne depuis la page de votre réservation :'],
        'MR_TRANSFER_INSTRUCTIONS' => ['en' => 'Please transfer %1$s with the reference %2$s to:', 'fr' => 'Merci de virer %1$s en indiquant la référence %2$s sur le compte suivant :'],
        'MR_CHECK_INSTRUCTIONS' => ['en' => 'Please send a check of %1$s with the reference %2$s:', 'fr' => 'Merci d’envoyer un chèque de %1$s en indiquant la référence %2$s :'],
        'MR_PAYMENT_RECEIVED' => ['en' => 'Thank you! Your payment has been received.', 'fr' => 'Merci ! Votre paiement a bien été reçu.'],
        'MR_PAYMENT_PROCESSING' => ['en' => 'Your payment is being processed by your bank; you will receive a confirmation by e-mail.', 'fr' => 'Votre paiement est en cours de traitement par votre banque ; vous recevrez une confirmation par e-mail.'],
        'MR_PAYMENT_CANCELLED' => ['en' => 'The payment was not completed. Your rooms stay held for a while: you can try again below.', 'fr' => 'Le paiement n’a pas été finalisé. Vos chambres restent réservées quelque temps : vous pouvez réessayer ci-dessous.'],
        'MR_PAYMENT_FAILED' => ['en' => 'The payment did not go through. You can try again below.', 'fr' => 'Le paiement n’a pas abouti. Vous pouvez réessayer ci-dessous.'],
        'MR_PAYMENT_EXPIRED' => ['en' => 'The payment deadline has passed: the booking was not confirmed and nothing was charged.', 'fr' => 'Le délai de paiement est dépassé : la réservation n’a pas été confirmée et rien n’a été débité.'],
        'MR_ERROR_PAYMENT_START' => ['en' => 'Online payment is unavailable for the moment. Try again in a few minutes or contact the hotel.', 'fr' => 'Le paiement en ligne est momentanément indisponible. Réessayez dans quelques minutes ou contactez l’hôtel.'],
        'MR_ERROR_PAYMENT_METHOD' => ['en' => 'Choose one of the payment methods offered.', 'fr' => 'Choisissez l’un des moyens de paiement proposés.']
    ];

    $languages = $db->query('SELECT id, tag FROM pm_lang')->fetchAll(\PDO::FETCH_ASSOC);
    $exists = $db->prepare('SELECT 1 FROM pm_text WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_text (id, lang, name, value) VALUES (:id, :lang, :name, :value)');
    foreach ($texts as $name => $values) {
        $exists->execute([':name' => $name]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_text')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':value' => $values[$tag] ?? $values['en']]);
        }
    }

    $stayEn = '<h3>Your stay</h3>'
        . '<p>Reference: <strong>{reference}</strong><br>Arrival: {arrival}<br>Departure: {departure}<br>{nights} night(s) · {guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total: {total}</strong><br>{payment}</p>';
    $stayFr = '<h3>Votre séjour</h3>'
        . '<p>Référence : <strong>{reference}</strong><br>Arrivée : {arrival}<br>Départ : {departure}<br>{nights} nuit(s) · {guests}</p>'
        . '{rooms}<p>{taxes}<strong>Total : {total}</strong><br>{payment}</p>';
    $signatureEn = '<p>See your booking at any time: {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $signatureFr = '<p>Retrouvez votre réservation à tout moment : {link}</p><p>{hotel}<br>{hotel_address}<br>{hotel_phone} {hotel_email}</p>';
    $templates = [
        'MR_BOOKING_AWAITING_PAYMENT' => [
            'en' => ['Your booking {reference} at {hotel}: prepayment awaited',
                '<p>Hello {firstname},</p><p>Your rooms at <strong>{hotel}</strong> are held for you. To confirm your booking, please pay the prepayment of <strong>{due_now}</strong>.</p>{payment_instructions}' . $stayEn . $signatureEn],
            'fr' => ['Votre réservation {reference} à {hotel} : acompte en attente',
                '<p>Bonjour {firstname},</p><p>Vos chambres à <strong>{hotel}</strong> vous sont réservées. Pour confirmer votre réservation, merci de régler l’acompte de <strong>{due_now}</strong>.</p>{payment_instructions}' . $stayFr . $signatureFr]
        ],
        'MR_BOOKING_EXPIRED' => [
            'en' => ['Your booking {reference} at {hotel} has been cancelled',
                '<p>Hello {firstname},</p><p>We did not receive the payment of your booking <strong>{reference}</strong> at <strong>{hotel}</strong> from {arrival} to {departure} in time: it has been cancelled and its rooms released. Nothing was charged.</p><p>You are welcome to book again on our website. For any question, contact the hotel: {hotel_phone} {hotel_email}</p>'],
            'fr' => ['Votre réservation {reference} à {hotel} a été annulée',
                '<p>Bonjour {firstname},</p><p>Nous n’avons pas reçu à temps le paiement de votre réservation <strong>{reference}</strong> à <strong>{hotel}</strong> du {arrival} au {departure} : elle a été annulée et ses chambres remises en vente. Rien n’a été débité.</p><p>Vous pouvez réserver à nouveau sur notre site. Pour toute question, contactez l’hôtel : {hotel_phone} {hotel_email}</p>']
        ]
    ];

    $exists = $db->prepare('SELECT 1 FROM pm_email_content WHERE name = :name LIMIT 1');
    $insert = $db->prepare('INSERT INTO pm_email_content (id, lang, name, subject, content) VALUES (:id, :lang, :name, :subject, :content)');
    foreach ($templates as $name => $versions) {
        $exists->execute([':name' => $name]);
        if ($exists->fetchColumn() !== false) {
            continue;
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_email_content')->fetchColumn();
        foreach ($languages as $language) {
            $tag = strtolower(substr((string) $language['tag'], 0, 2));
            [$subject, $content] = $versions[$tag] ?? $versions['en'];
            $insert->execute([':id' => $id, ':lang' => (int) $language['id'], ':name' => $name, ':subject' => $subject, ':content' => $content]);
        }
    }

    // The templates installed by 0028 said "Payment: {payment}"; {payment} now starts with the method.
    $update = $db->prepare('UPDATE pm_email_content SET content = REPLACE(REPLACE(content, :en, :placeholder), :fr, :placeholder2) WHERE name IN (\'MR_BOOKING_CONFIRMED\', \'MR_BOOKING_REQUESTED\', \'MR_BOOKING_NOTIFICATION\')');
    $update->execute([':en' => 'Payment: {payment}', ':placeholder' => '{payment}', ':fr' => 'Paiement : {payment}', ':placeholder2' => '{payment}']);
};

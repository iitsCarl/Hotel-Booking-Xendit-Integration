<?php

use DevCarl\Common\Core\Bootstrap;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\RecaptchaVerifier;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Models\DTO\CommentForm;
use DevCarl\Services\CommentFormValidator;
use DevCarl\Services\SiteContext;

if (!defined('PMS_ROUTED_FRONT_HANDLER')) {
    http_response_code(404);
    exit;
}

$siteContext = SiteContext::get();
$response = ['html' => '', 'notices' => [], 'error' => '', 'success' => ''];

if (!Csrf::verifyToken('post')) {
    http_response_code(403);
    $response['error'] = $siteContext->texts['FORM_ERRORS'];
    echo json_encode($response);
    return;
}

$dto = new CommentForm($_POST);
$validation = (new CommentFormValidator($siteContext->texts))->validate($dto);
$response['notices'] = $validation['notices'];
if (!$validation['valid_target']) {
    $response['error'] = $siteContext->texts['FORM_ERRORS'];
}

$name = $dto->name;
$email = $dto->email;
$message = $dto->msg;
$itemId = $dto->itemId;
$itemType = $dto->itemType;
$rating = $dto->rating;
$clientIp = UrlUtils::clientIp();

if (PMS_CAPTCHA_PKEY !== '' && PMS_CAPTCHA_SKEY !== '') {
    $recaptcha = RecaptchaVerifier::verify(
        $dto->recaptchaToken,
        $clientIp
    );
    if (empty($recaptcha->success) || (float) ($recaptcha->score ?? 0) < 0.6) {
        $response['notices']['captcha'] = $siteContext->texts['INVALID_RECAPTCHA'];
    }
}

$rateKey = 'comment:' . $itemType . ':' . $itemId . ':' . ($clientIp !== '' ? $clientIp : 'unknown');
if (RateLimiter::tooManyAttempts($rateKey, 1, 20)) {
    $response['error'] = $siteContext->texts['FORM_ERRORS'];
}

if ($response['error'] === '' && !$response['notices']) {
    try {
        // Resolve against the already filtered public catalogue. This rejects
        // hidden, archived, expired, foreign-language, or unrelated targets.
        $target = $itemType === 'article'
            ? $siteContext->getArticle($itemId)
            : $siteContext->getPage($itemId);
        if (!$target || (int) ($target->comment ?? 0) !== 1) {
            throw new RuntimeException('Comments are not enabled for this item.');
        }
        if ((int) ($target->rating ?? 0) !== 1) {
            $rating = null;
        }

        $commentService = $siteContext->getCommentService();
        if (
            $rating !== null
            && $commentService->hasExistingRating($itemType, $itemId, $email, $clientIp)
        ) {
            $rating = null;
        }

        if (!$commentService->createPendingComment(
            $itemType,
            $itemId,
            $name,
            $email,
            $message,
            $rating,
            $clientIp
        )) {
            throw new RuntimeException('Comment insertion failed.');
        }

        RateLimiter::hit($rateKey, 20);
        if ($rating !== null) {
            setcookie('COMMENT_' . $itemType . '_' . $itemId, '1', Bootstrap::siteCookie(time() + 2592000));
        }

        $response['success'] = $siteContext->texts['COMMENT_SUCCESS'];

        $mailContent = 'Name: ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '<br>' . "\n";
        $mailContent .= 'E-mail: ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '<br>' . "\n";
        if ($rating !== null) {
            $mailContent .= 'Rating: ' . $rating . '/5<br>' . "\n";
        }
        $mailContent .= '<b>Message:</b><br>'
            . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . "\n";

        if (!MailUtils::sendMail(PMS_EMAIL, PMS_OWNER, 'New comment', $mailContent, $email, $name)) {
            // The moderated comment is already stored. Do not invite duplicate
            // submissions solely because the notification channel is down.
            error_log('Comment stored, but its notification email could not be delivered.');
        }
    } catch (Throwable $exception) {
        error_log('Comment submission failed: ' . $exception->getMessage());
        http_response_code(400);
        $response['error'] = $siteContext->texts['FORM_ERRORS'];
    }
}

echo json_encode($response);

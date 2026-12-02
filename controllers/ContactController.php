<?php

namespace DevCarl\Controllers;

use DevCarl\Common\Utils\MailUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Services\SiteContext;
use DevCarl\Services\ContactFormValidator;
use DevCarl\Services\PublicFormSubmissionService;
use DevCarl\Models\DTO\ContactForm;
use DevCarl\Models\Location;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\RateLimiter;
use DevCarl\Common\Services\RecaptchaVerifier;

class ContactController extends PageController
{
    /**
     * Displays the contact page with form and location data.
     * 
     * @param object $myPage The current page object.
     * @param bool $autoRender Whether to automatically render the view.
     */
    public function view($myPage, $autoRender = true)
    {
        parent::view($myPage, false);

        $this->viewData['contactForm'] = $this->viewData['contactForm'] ?? new ContactForm();
        $this->viewData = array_merge($this->viewData, [
            'field_notice' => $this->viewData['contactForm']->field_notice,
            'msg_error' => $this->viewData['contactForm']->error_msg,
            'msg_success' => $this->viewData['contactForm']->success_msg,
            'locations' => Location::getLocations($this->pms_db, $myPage->id)
        ]);

        if ($autoRender) {
            $this->render($myPage->getPageTemplate());
        }
    }

    /**
     * Handles the submission of the contact form.
     */
    public function submitForm()
    {
        $siteContext = SiteContext::get();
        
        $dto = new ContactForm($_POST);
        $rateKey = 'contact:' . (UrlUtils::clientIp() ?: 'unknown');

        if (!Csrf::verifyToken('post')) {
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            $this->viewData['contactForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        if ($dto->captchaHoney !== '') {
            RateLimiter::hit($rateKey, 600);
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            $this->viewData['contactForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        if (RateLimiter::tooManyAttempts($rateKey, 3, 600)) {
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            $this->viewData['contactForm'] = $dto;
            $this->view($siteContext->currentPage);
            return;
        }

        // Verify Google reCAPTCHA if configured
        if (PMS_CAPTCHA_PKEY != '' && PMS_CAPTCHA_SKEY != '') {
            $recaptcha_data = RecaptchaVerifier::verify(
                $dto->recaptchaToken,
                UrlUtils::clientIp()
            );
            if (empty($recaptcha_data->success) || (float) ($recaptcha_data->score ?? 0) < 0.7) {
                $dto->field_notice['captcha'] = $siteContext->text('INVALID_RECAPTCHA', ['fr' => 'La vérification anti-robot a échoué. Merci de réessayer.', 'en' => 'The anti-robot check failed. Please try again.']);
            }
        }

        $validator = new ContactFormValidator($siteContext->texts);
        $dto->field_notice = array_merge($dto->field_notice, $validator->validate($dto));
        
        // If validation passed, insert message and send email
        if (empty($dto->field_notice)) {
            RateLimiter::hit($rateKey, 600);
            $stored = (new PublicFormSubmissionService($this->pms_db))->store('contact', [
                'name' => $dto->name,
                'address' => $dto->address,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'subject' => $dto->subject,
                'msg' => $dto->msg
            ]);

            if ($stored) {

                // Send confirmation email
                $mail = MailUtils::getMail($this->pms_db, 'CONTACT', [
                    '{name}' => htmlspecialchars($dto->name, ENT_QUOTES, 'UTF-8'),
                    '{address}' => nl2br(htmlspecialchars($dto->address, ENT_QUOTES, 'UTF-8')),
                    '{phone}' => htmlspecialchars($dto->phone, ENT_QUOTES, 'UTF-8'),
                    '{email}' => htmlspecialchars($dto->email, ENT_QUOTES, 'UTF-8'),
                    '{msg}' => nl2br(htmlspecialchars($dto->msg, ENT_QUOTES, 'UTF-8'))
                ]);

                $delivered = $mail !== false
                    && MailUtils::sendMail(
                        PMS_EMAIL,
                        PMS_OWNER,
                        $dto->subject,
                        $mail['content'],
                        $dto->email,
                        $dto->name
                    );
                if (!$delivered) {
                    // The message remains available in the administration even
                    // if SMTP is temporarily unavailable.
                    error_log('Contact message stored, but its notification email could not be delivered.');
                }
                $dto->success_msg = $siteContext->texts['MAIL_DELIVERY_SUCCESS'];
                $dto->reset();
            } else {
                error_log('Contact message could not be stored.');
                $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
            }
        } else {
            $dto->error_msg = $siteContext->texts['FORM_ERRORS'];
        }

        $this->viewData['contactForm'] = $dto;

        $this->view($siteContext->currentPage);
    }

}

<?php

namespace DevCarl\Common\Utils;

use DevCarl\Common\Services\BrandingService;
use DevCarl\Common\Services\MicrosoftOAuthTokenProvider;
use DevCarl\Admin\Models\SettingsModel;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use League\OAuth2\Client\Provider\GenericProvider;

/**
 * Class MailUtils
 * - sendMail
 * - getMail
 */

class MailUtils
{
    /**
     * Sends an email using PHPMailer.
     *
     * @param string $recipient_email The recipient's email address.
     * @param string $recipient_name The recipient's name.
     * @param string $subject The subject of the email.
     * @param string $content The email content.
     * @param string $reply_email The reply-to email address (optional).
     * @param string $reply_name The reply-to name (optional).
     * @param string $from_email The sender's email address (optional).
     * @param string $from_name The sender's name (optional).
     * @param array $attachements The list of files to attach (optional).
     * @param string $emails_copy The list of emails to send as a copy (optional).
     * @return bool True if the email is sent successfully, false otherwise.
     */
    public static function sendMail($recipient_email, $recipient_name, $subject, $content, $reply_email = '', $reply_name = '', $from_email = '', $from_name = '', $attachements = [], $emails_copy = '')
    {
        if (!class_exists(PHPMailer::class) || !filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
            error_log('Mail delivery skipped because the mailer is unavailable or the recipient is invalid.');
            return false;
        }
        // A public demo only writes to the addresses of the site, never to one typed by a visitor.
        $demo = defined('PMS_DEMO') && PMS_DEMO == 1;
        if ($demo && !self::isSiteAddress((string) $recipient_email, self::siteAddresses())) {
            error_log('Mail to an address outside the site skipped on the public demo.');
            return false;
        }
        $mail = new PHPMailer(true);
        $mail->CharSet = 'UTF-8';

        if (PMS_USE_SMTP == 1) {
            $mail->isSMTP();
            $mail->SMTPDebug = 0;
            $mail->Timeout = 10;
            $mail->Host = trim((string) PMS_SMTP_HOST);
            $smtpPort = filter_var(PMS_SMTP_PORT, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 65535]
            ]);
            if ($mail->Host === '' || $smtpPort === false) {
                error_log('Mail delivery skipped because the SMTP endpoint is invalid.');
                return false;
            }
            if (PMS_SMTP_SECURITY !== '') {
                $mail->SMTPSecure = PMS_SMTP_SECURITY;
            }

            if (PMS_SMTP_AUTH == 1) {
                $mail->SMTPAuth = true;

                // OAuth2
                if (defined('PMS_SMTP_OAUTH') && PMS_SMTP_OAUTH == 1) {
                    if (!class_exists(GenericProvider::class)) {
                        error_log('SMTP OAuth requires league/oauth2-client.');
                        return false;
                    }
                    $tenantId = trim((string) PMS_OAUTH_TENANT_ID);
                    if (!preg_match('/^[a-z0-9.-]{1,255}$/i', $tenantId)) {
                        error_log('SMTP OAuth tenant configuration is invalid.');
                        return false;
                    }
                    $provider = new GenericProvider([
                        'clientId'                => PMS_OAUTH_CLIENT_ID,
                        'clientSecret'            => PMS_OAUTH_CLIENT_SECRET,
                        'redirectUri'             => PMS_OAUTH_REDIRECT_URI,
                        'urlAuthorize'            => 'https://login.microsoftonline.com/' . $tenantId . '/oauth2/v2.0/authorize',
                        'urlAccessToken'          => 'https://login.microsoftonline.com/' . $tenantId . '/oauth2/v2.0/token',
                        'urlResourceOwnerDetails' => '',
                        'scopes'                  => ['https://outlook.office365.com/.default'],
                    ]);

                    $mail->AuthType = 'XOAUTH2';
                    $mail->setOAuth(new MicrosoftOAuthTokenProvider(
                        $provider,
                        (string) PMS_SMTP_USER,
                        (string) PMS_OAUTH_REFRESH_TOKEN,
                        static function ($refreshToken) {
                            $settings = new SettingsModel(false);
                            return $settings->updateOAuthRefreshToken($refreshToken);
                        }
                    ));
                }
                // SMTP classique
                else {
                    $mail->Username = PMS_SMTP_USER;
                    $mail->Password = PMS_SMTP_PASS;
                }
            }

            $mail->Port = (int) $smtpPort;
        }

        $siteHost = (string) parse_url(UrlUtils::getUrl(true), PHP_URL_HOST);
        $defaultDomain = filter_var($siteHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            ? $siteHost
            : 'example.invalid';
        $default_email = (PMS_SENDER_EMAIL != '') ? PMS_SENDER_EMAIL : 'noreply@' . $defaultDomain;
        $default_name = (PMS_SENDER_NAME != '') ? PMS_SENDER_NAME : PMS_SITE_TITLE;

        if ($reply_email == '') $reply_email = $default_email;
        if ($reply_name == '') $reply_name = $default_name;

        if ($from_email == '') $from_email = $default_email;
        if ($from_name == '') $from_name = $default_name;
        if (!filter_var($reply_email, FILTER_VALIDATE_EMAIL) || !filter_var($from_email, FILTER_VALIDATE_EMAIL)) {
            error_log('Mail delivery skipped because a sender address is invalid.');
            return false;
        }

        $headerImage = BrandingService::current()->getAssetPath('email_banner');
        $headerMarkup = $headerImage !== ''
            ? '<div style="width:800px;max-width:100%;"><img src="cid:header-mail" alt=""></div>'
            : '';

        $body = '<style>body{background:#dee2e2}</style>
                <center>
                    <div style="width:800px;max-width:100%;margin:20px auto;background:#ffffff;box-shadow:0 0 10px rgba(0,0,0,0.2);">
                        ' . $headerMarkup . '
                        <div style="width:740px;max-width:100%;padding:30px;text-align:left;font-size:14px;color:#333333;">' . StrUtils::htmlAccents($content) . '</div>
                    </div>
                 </center>' . "\n\n";

        $headerValue = static function ($value, $maxLength = 255) {
            $value = preg_replace('/[\r\n\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', ' ', (string) $value);
            return mb_substr(trim($value), 0, $maxLength, 'UTF-8');
        };

        try {
            $mail->setFrom($from_email, $headerValue($from_name));
            $mail->AddReplyTo($reply_email, $headerValue($reply_name));
            $mail->Subject = $headerValue(strip_tags((string) $subject), 998);
            $mail->AddAddress($recipient_email, $headerValue($recipient_name));
            if ($emails_copy != '') {
                $emails_copy = explode(';', $emails_copy);
                foreach ($emails_copy as $email_copy) {
                    $email_copy = trim($email_copy);
                    if (filter_var($email_copy, FILTER_VALIDATE_EMAIL) && (!$demo || self::isSiteAddress($email_copy, self::siteAddresses()))) {
                        $mail->AddCC($email_copy, '');
                    }
                }
            }
            if (is_file($headerImage)) {
                $mail->AddEmbeddedImage($headerImage, 'header-mail', 'header-mail.png');
            }
            $mail->MsgHTML($body);
            $mail->AltBody = StrUtils::ripTags($content);

            if (is_array($attachements) && !empty($attachements)) {
                foreach ($attachements as $path) {
                    if (is_file($path)) {
                        $name = substr($path, strrpos($path, '/') + 1);
                        $mime = FileUtils::getFileMimeType($path);
                        $mail->AddAttachment($path, $name, 'base64', $mime);
                    }
                }
            }

            return $mail->Send();

        } catch (Exception $e) {
            error_log('Mail delivery failed: ' . $e->errorMessage());
            return false;
        } catch (\Exception $e) {
            error_log('Mail delivery failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Whether an address is on the domain of one of the site's own addresses.
     *
     * @param string[] $siteAddresses
     */
    public static function isSiteAddress(string $email, array $siteAddresses): bool
    {
        $domain = static function (string $address): string {
            $at = strrpos($address, '@');
            return $at === false ? '' : strtolower(trim(substr($address, $at + 1)));
        };
        $recipient = $domain($email);
        foreach ($siteAddresses as $siteAddress) {
            if ($recipient !== '' && $domain((string) $siteAddress) === $recipient) {
                return true;
            }
        }

        return false;
    }

    /**
     * Addresses of the site: its e-mail (one or several) and its sender.
     *
     * @return string[]
     */
    private static function siteAddresses(): array
    {
        $addresses = preg_split('/[;,\s]+/', (defined('PMS_EMAIL') ? (string) PMS_EMAIL : '') . ';' . (defined('PMS_SENDER_EMAIL') ? (string) PMS_SENDER_EMAIL : ''));

        return array_values(array_filter(is_array($addresses) ? $addresses : [], static function ($address) {
            return filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
        }));
    }

    /**
     * Retrieves email content from the database and replaces variables.
     *
     * @param Database $db The PDO instance for the database connection.
     * @param string $name The name of the email template.
     * @param array $vars An associative array of variables to replace in the email content.
     * @return array|bool The email subject and content, or false if not found.
     */
    public static function getMail($db, $name, $vars = array())
    {
        if ($db === false || !is_string($name) || $name === '') {
            return false;
        }

        $trashExclusion = DbUtils::dbTrashExclusion($db, 'email_content', 'pm_email_content');
        $result = $db->prepare(
            'SELECT subject, content FROM pm_email_content WHERE name = :name AND lang = :lang'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
            . ' LIMIT 1'
        );
        if ($result->execute([':name' => $name, ':lang' => (int) PMS_LANG_ID]) && ($row = $result->fetch())) {
            $content = $row['content'];
            $subject = $row['subject'];

            foreach ($vars as $key => $val) {
                $content = str_replace($key, $val, $content);
                $subject = str_replace($key, $val, $subject);
            }

            return array('subject' => $subject, 'content' => $content);
        } else {
            return false;
        }
    }
}

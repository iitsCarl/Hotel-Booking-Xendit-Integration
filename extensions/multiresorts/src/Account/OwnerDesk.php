<?php

namespace DevCarl\Extensions\Multiresorts\Account;

use DevCarl\Common\Models\UsersModel;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Mail\TemplateMailer;
use DevCarl\Extensions\Multiresorts\Repositories\OwnerRequestRepository;

/**
 * Applications of hotel owners: sent from the customer area (the site is
 * told by e-mail), then accepted or declined in the administration (the
 * owner is told). Accepting an application turns the account into an owner
 * account and creates its draft hotel, in one transaction.
 */
final class OwnerDesk
{
    public const TO_SITE = 'MR_OWNER_REQUEST';
    public const TO_OWNER_APPROVED = 'MR_OWNER_APPROVED';
    public const TO_OWNER_DECLINED = 'MR_OWNER_DECLINED';

    private $db;
    private $requests;

    public function __construct($db)
    {
        $this->db = $db;
        $this->requests = new OwnerRequestRepository($db);
    }

    /**
     * Records the application of a registered account and tells the site.
     *
     * @return int Id of the application, 0 when it is refused.
     */
    public function submit(array $profile, OwnerApplication $application, int $lang, int $now): int
    {
        if (!OwnerApplication::canApply((string) $profile['type'], $this->requests->latestFor((int) $profile['id']))) {
            return 0;
        }
        $id = $this->requests->create((int) $profile['id'], $lang, $application->values, $now);
        $request = $id > 0 ? $this->requests->find($id) : null;
        if ($request !== null && filter_var(PMS_EMAIL, FILTER_VALIDATE_EMAIL)) {
            $this->send(self::TO_SITE, $request, PMS_EMAIL, (string) PMS_OWNER, (string) $request['email'], $this->name($request));
        }

        return $id;
    }

    /**
     * Accepts an application: the account becomes an owner account, its draft
     * hotel is created, and the owner is told.
     *
     * @return int Id of the draft hotel, 0 when nothing was done.
     */
    public function approve(int $id, int $adminId, int $now): int
    {
        $request = $this->requests->find($id);
        if ($request === null || $request['status'] !== OwnerApplication::PENDING || $request['user_type'] !== OwnerApplication::APPLICANT_TYPE) {
            return 0;
        }
        $this->db->beginTransaction();
        try {
            $hotelId = $this->requests->createDraftHotel($request, $now);
            $done = $hotelId > 0
                && $this->requests->markApproved($id, $adminId, $hotelId, $now)
                && (new UsersModel($this->db))->changeType((int) $request['id_user'], OwnerApplication::APPLICANT_TYPE, OwnerApplication::OWNER_TYPE);
            if (!$done) {
                $this->db->rollBack();
                return 0;
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Multiresorts owner approval failed: ' . $exception->getMessage());
            return 0;
        }
        $this->send(self::TO_OWNER_APPROVED, $request, (string) $request['email'], $this->name($request));

        return $hotelId;
    }

    /**
     * Declines an application and tells the owner, with the reply of the
     * administration when there is one.
     */
    public function decline(int $id, int $adminId, string $reply, int $now): bool
    {
        $request = $this->requests->find($id);
        $reply = mb_substr(trim(str_replace("\r\n", "\n", $reply)), 0, 2000);
        if ($request === null || !$this->requests->markDeclined($id, $adminId, $reply, $now)) {
            return false;
        }
        $this->send(self::TO_OWNER_DECLINED, ['reply' => $reply] + $request, (string) $request['email'], $this->name($request));

        return true;
    }

    private function send(string $template, array $request, string $email, string $name, string $replyEmail = '', string $replyName = ''): bool
    {
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $admin = rtrim(DOCBASE, '/') . '/' . PMS_ADMIN_FOLDER . '/';
        $vars = [
            '{hotel}' => $e($request['hotel_name']),
            '{city}' => $e($request['city']),
            '{country}' => $e($request['country']),
            '{rooms}' => $e($request['rooms'] ?? '–'),
            '{website}' => $e($request['website'] !== '' ? $request['website'] : '–'),
            '{name}' => $e($this->name($request)),
            '{firstname}' => $e($request['firstname']),
            '{email}' => $e($request['email']),
            '{phone}' => $e($request['phone']),
            '{message}' => nl2br($e($request['message'] ?? '')),
            '{reply}' => nl2br($e($request['reply'] ?? '')),
            '{admin_url}' => $e(UrlUtils::absolute($template === self::TO_SITE ? $admin . 'module=owner_request&view=list' : $admin)),
            '{site}' => $e(defined('PMS_SITE_TITLE') ? PMS_SITE_TITLE : '')
        ];

        return (new TemplateMailer($this->db))->send($template, (int) $request['lang'], $vars, $email, $name, $replyEmail, $replyName);
    }

    private function name(array $request): string
    {
        return trim($request['firstname'] . ' ' . $request['lastname']);
    }
}

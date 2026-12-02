<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * Payment settings in force for a hotel: those of the site (extension
 * settings), replaced by the hotel's own values when it has some. A hotel may
 * use its own Stripe or PayPal account: the guests then pay the hotel
 * directly.
 */
final class PaymentConfig
{
    public const FULL = 'full';
    public const PERCENT = 'percent';
    public const FIRST_NIGHT = 'first_night';
    public const FIXED = 'fixed';
    public const PREPAYMENTS = [self::FULL, self::PERCENT, self::FIRST_NIGHT, self::FIXED];

    /** Keys of the hotel settings that replace those of the site when they are not empty. */
    public const HOTEL_KEYS = [
        'methods', 'prepayment', 'prepayment_rate', 'prepayment_amount', 'prepayment_threshold',
        'transfer_details', 'check_details',
        'stripe_public_key', 'stripe_secret_key', 'stripe_webhook_secret',
        'paypal_client_id', 'paypal_secret',
        'xendit_secret_key', 'xendit_webhook_token'
    ];

    /** @var string[] Methods offered to the guests, those lacking their settings left out. */
    public $methods;
    /** @var string One of PREPAYMENTS. */
    public $prepayment;
    /** @var int Percentage asked with PERCENT. */
    public $rate;
    /** @var int Amount in cents asked with FIXED. */
    public $fixedAmount;
    /** @var int Total in cents up to which the whole stay is asked. */
    public $threshold;
    /** @var int Minutes the rooms are held while the guest pays online. */
    public $holdMinutes;
    /** @var int Days given to pay by transfer, by check or from a payment link; 0 for no limit. */
    public $paymentDays;
    /** @var string */
    public $transferDetails;
    /** @var string */
    public $checkDetails;
    /** @var array{public:string,secret:string,webhook:string,own:bool} */
    public $stripe;
    /** @var array{client:string,secret:string,sandbox:bool,own:bool} */
    public $paypal;
    /** @var array{secret:string,webhook:string,own:bool} */
    public $xendit;

    /**
     * @param array<string,mixed> $site Values of the extension settings.
     * @param array<string,mixed> $hotel Values set on the hotel (empty ones inherit).
     */
    public static function resolve(array $site, array $hotel = []): self
    {
        $value = static function (string $key) use ($site, $hotel) {
            $own = $hotel[$key] ?? null;
            return $own === null || $own === '' || $own === [] ? ($site[$key] ?? null) : $own;
        };

        $config = new self();
        $prepayment = (string) $value('prepayment');
        $config->prepayment = in_array($prepayment, self::PREPAYMENTS, true) ? $prepayment : self::FULL;
        $config->rate = max(1, min(100, (int) ($value('prepayment_rate') ?? 100)));
        $config->fixedAmount = max(0, (int) round(((float) ($value('prepayment_amount') ?? 0)) * 100));
        $config->threshold = max(0, (int) round(((float) ($value('prepayment_threshold') ?? 0)) * 100));
        $config->holdMinutes = max(30, min(1440, (int) ($site['hold_minutes'] ?? 30)));
        $config->paymentDays = max(0, min(60, (int) ($site['payment_days'] ?? 7)));
        $config->transferDetails = trim((string) $value('transfer_details'));
        $config->checkDetails = trim((string) $value('check_details'));

        // A hotel's own account replaces the whole account of the site.
        $ownStripe = trim((string) ($hotel['stripe_secret_key'] ?? '')) !== '';
        $stripe = $ownStripe ? $hotel : $site;
        $config->stripe = [
            'public' => trim((string) ($stripe['stripe_public_key'] ?? '')),
            'secret' => trim((string) ($stripe['stripe_secret_key'] ?? '')),
            'webhook' => trim((string) ($stripe['stripe_webhook_secret'] ?? '')),
            'own' => $ownStripe
        ];
        $ownPaypal = trim((string) ($hotel['paypal_secret'] ?? '')) !== '' && trim((string) ($hotel['paypal_client_id'] ?? '')) !== '';
        $paypal = $ownPaypal ? $hotel : $site;
        $config->paypal = [
            'client' => trim((string) ($paypal['paypal_client_id'] ?? '')),
            'secret' => trim((string) ($paypal['paypal_secret'] ?? '')),
            'sandbox' => !empty($site['paypal_sandbox']),
            'own' => $ownPaypal
        ];
        $ownXendit = trim((string) ($hotel['xendit_secret_key'] ?? '')) !== '';
        $xendit = $ownXendit ? $hotel : $site;
        $config->xendit = [
            'secret' => trim((string) ($xendit['xendit_secret_key'] ?? '')),
            'webhook' => trim((string) ($xendit['xendit_webhook_token'] ?? '')),
            'own' => $ownXendit
        ];

        $methods = $value('methods');
        $methods = is_array($methods) ? $methods : [PaymentMethod::ARRIVAL];
        $config->methods = array_values(array_filter(PaymentMethod::all(), static function (string $method) use ($methods, $config) {
            return in_array($method, $methods, true) && $config->isUsable($method);
        }));
        // Rather than refusing every booking, the guests then pay at the hotel.
        if ($config->methods === []) {
            $config->methods = [PaymentMethod::ARRIVAL];
        }

        return $config;
    }

    /**
     * Whether a method has what it needs: keys of the account, bank details.
     */
    public function isUsable(string $method): bool
    {
        switch ($method) {
            case PaymentMethod::STRIPE:
                return $this->stripe['public'] !== '' && $this->stripe['secret'] !== '';
            case PaymentMethod::PAYPAL:
                return $this->paypal['client'] !== '' && $this->paypal['secret'] !== '';
            case PaymentMethod::XENDIT:
                return $this->xendit['secret'] !== '';
            case PaymentMethod::TRANSFER:
                return $this->transferDetails !== '';
            case PaymentMethod::CHECK:
                return $this->checkDetails !== '';
            case PaymentMethod::ARRIVAL:
                return true;
        }

        // A module adds its way to pay once it has what it needs.
        return PaymentMethod::isAdded($method);
    }

    public function offers(string $method): bool
    {
        return in_array($method, $this->methods, true);
    }

    /**
     * Amount asked before the arrival, in cents: nothing when paying at the
     * hotel, else the prepayment, never more than the total. Below the
     * threshold, the whole stay is asked.
     *
     * @param int $total Total of the booking, in cents.
     * @param int $firstNight Price of the first night of every room, in cents.
     */
    public function amountDue(string $method, int $total, int $firstNight): int
    {
        if ($total <= 0 || !PaymentMethod::isPrepaid($method)) {
            return 0;
        }
        if ($this->prepayment === self::FULL || $total <= $this->threshold) {
            return $total;
        }

        switch ($this->prepayment) {
            case self::PERCENT:
                $due = (int) round($total * $this->rate / 100);
                break;
            case self::FIRST_NIGHT:
                $due = $firstNight;
                break;
            default:
                $due = $this->fixedAmount;
        }

        return max(0, min($total, $due));
    }
}

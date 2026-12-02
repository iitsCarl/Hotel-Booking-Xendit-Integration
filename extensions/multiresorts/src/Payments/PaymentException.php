<?php

namespace DevCarl\Extensions\Multiresorts\Payments;

/**
 * A payment provider could not be reached or refused a call. The message is
 * for the error log, never for the guest.
 */
final class PaymentException extends \RuntimeException
{
}

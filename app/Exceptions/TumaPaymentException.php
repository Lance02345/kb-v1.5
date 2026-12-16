<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * getMessage() is for the logs. Only $customerMessage may be shown to customers.
 */
class TumaPaymentException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $customerMessage = 'M-Pesa payments are not working right now. You were not charged. Please try again later.',
        public readonly int $httpStatus = 503,
        /** True when the customer's phone may have received the prompt despite the error. */
        public readonly bool $promptMayHaveBeenSent = false,
    ) {
        parent::__construct($message);
    }
}

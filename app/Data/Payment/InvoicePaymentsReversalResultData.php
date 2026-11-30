<?php

namespace App\Data\Payment;

/**
 * Summary of the cancellation of every active payment of one invoice.
 */
readonly class InvoicePaymentsReversalResultData
{
    public function __construct(
        public int $cancelledPaymentsCount,
        public int $cashReversalAmount,
        public int $commissionClawbackAmount,
    ) {}

    public function buildSuccessMessage(string $headline): string
    {
        $messageParts = [$headline];

        if ($this->cashReversalAmount > 0) {
            $formattedAmount = number_format($this->cashReversalAmount, 0, ',', ' ');
            $messageParts[] = "{$formattedAmount} F retirés de la caisse.";
        }

        if ($this->commissionClawbackAmount > 0) {
            $formattedClawback = number_format($this->commissionClawbackAmount, 0, ',', ' ');
            $messageParts[] = "Commission récupérée : {$formattedClawback} F.";
        }

        return implode(' ', $messageParts);
    }
}

<?php

namespace App\Services;

use App\Data\Payment\InvoicePaymentsReversalResultData;
use App\Enums\SalesInvoiceStatus;
use App\Exceptions\PaymentCancellationException;
use App\Exceptions\SalesInvoiceOperationException;
use App\Models\Commercial;
use App\Models\CommercialVersement;
use App\Models\Payment;
use App\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Undoes a sale recorded by mistake: either only its payments (the invoice goes
 * back to unpaid) or the whole invoice (payments cancelled, stock returned).
 *
 * Both operations are refused once the cash of any payment has been versed.
 */
readonly class SalesInvoiceReversalService
{
    public function __construct(
        private PaymentCancellationService $paymentCancellationService,
        private SalesInvoiceService $salesInvoiceService,
    ) {}

    /**
     * @throws PaymentCancellationException when there is nothing to cancel or the versement is done
     * @throws Throwable
     */
    public function cancelAllPaymentsOfInvoice(
        SalesInvoice $salesInvoice,
        int $cancelledByUserId,
        string $cancellationReason,
    ): InvoicePaymentsReversalResultData {
        return DB::transaction(function () use ($salesInvoice, $cancelledByUserId, $cancellationReason) {
            $lockedInvoice = SalesInvoice::query()->lockForUpdate()->findOrFail($salesInvoice->id);
            $activePayments = $lockedInvoice->payments()->lockForUpdate()->get();

            if ($activePayments->isEmpty()) {
                throw new PaymentCancellationException('Cette facture n\'a aucun paiement à annuler.');
            }

            $reversalResult = $this->cancelPayments($activePayments, $cancelledByUserId, $cancellationReason);

            // recalculateStoredTotals() demotes a formerly paid invoice to DRAFT;
            // a sale made to a customer must go back to ISSUED (unpaid).
            $lockedInvoice->refresh();
            $lockedInvoice->status = SalesInvoiceStatus::Issued;
            $lockedInvoice->paid = false;
            $lockedInvoice->save();

            return $reversalResult;
        });
    }

    /**
     * Cancel the invoice's payments (if any), return its stock to its car load, then delete it.
     *
     * @throws PaymentCancellationException when the versement is done
     * @throws SalesInvoiceOperationException when the invoice's car load is already closed
     * @throws Throwable
     */
    public function deleteInvoiceAndReverseItsPayments(
        SalesInvoice $salesInvoice,
        int $deletedByUserId,
    ): InvoicePaymentsReversalResultData {
        return DB::transaction(function () use ($salesInvoice, $deletedByUserId) {
            $lockedInvoice = SalesInvoice::query()->lockForUpdate()->findOrFail($salesInvoice->id);

            if ($lockedInvoice->carLoad?->status?->isTerminal()) {
                throw new SalesInvoiceOperationException(
                    'Impossible de supprimer cette facture : l\'inventaire de son chargement est déjà clôturé.'
                );
            }

            $reversalResult = $this->cancelPayments(
                $lockedInvoice->payments()->lockForUpdate()->get(),
                $deletedByUserId,
                'Suppression de la facture',
            );

            $this->salesInvoiceService->deleteSalesInvoice($lockedInvoice->refresh());

            return $reversalResult;
        });
    }

    /**
     * Every payment is checked before the first one is cancelled.
     *
     * @param  Collection<int, Payment>  $payments
     *
     * @throws PaymentCancellationException|Throwable
     */
    private function cancelPayments(
        Collection $payments,
        int $cancelledByUserId,
        string $cancellationReason,
    ): InvoicePaymentsReversalResultData {
        foreach ($payments as $payment) {
            $this->assertVersementNotDoneForPayment($payment);
        }

        $cashReversalAmount = 0;
        $commissionClawbackAmount = 0;

        foreach ($payments as $payment) {
            $cancellationResult = $this->paymentCancellationService->cancelPayment(
                payment: $payment,
                cancelledByUserId: $cancelledByUserId,
                cancellationReason: $cancellationReason,
            );

            $cashReversalAmount += $cancellationResult->cashReversalAmount;
            $commissionClawbackAmount += $cancellationResult->commissionClawbackAmount;
        }

        return new InvoicePaymentsReversalResultData(
            cancelledPaymentsCount: $payments->count(),
            cashReversalAmount: $cashReversalAmount,
            commissionClawbackAmount: $commissionClawbackAmount,
        );
    }

    /**
     * A versement made on the payment's day or later means that day's cash has been handed over.
     *
     * @throws PaymentCancellationException
     */
    private function assertVersementNotDoneForPayment(Payment $payment): void
    {
        $commercialHoldingTheCash = Commercial::where('user_id', $payment->user_id)->first();

        if ($commercialHoldingTheCash === null) {
            return;
        }

        $versementAlreadyDone = CommercialVersement::query()
            ->where('commercial_id', $commercialHoldingTheCash->id)
            ->whereDate('versement_date', '>=', $payment->created_at->toDateString())
            ->exists();

        if ($versementAlreadyDone) {
            throw new PaymentCancellationException(
                "Annulation impossible : le versement du {$payment->created_at->format('d/m/Y')} a déjà été effectué."
            );
        }
    }
}

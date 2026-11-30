<?php

namespace App\Services;

use App\Data\Payment\BulkCustomerPaymentResultData;
use App\Data\SalesInvoice\BulkInvoiceActionPreviewDTO;
use App\Enums\SalesInvoiceStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvoiceWriteOffException;
use App\Exceptions\SalesInvoiceOperationException;
use App\Jobs\RecalculateBeatRoundStrikeRateJob;
use App\Models\CarLoad;
use App\Models\Commercial;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\Vente;
use App\Services\Commission\CommissionRateResolverService;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Throwable;

/**
 * Single source of truth for all SalesInvoice CRUD and mutation operations.
 *
 * This service owns every state transition and data mutation on invoices and their
 * related entities (items, payments). For read-only calculations and statistics,
 * use SalesInvoiceStatsService instead.
 */
readonly class SalesInvoiceService
{
    public function __construct(
        private CarLoadService $carLoadService,
        private PricingPolicyService $pricingPolicyService,
        private BeatService $beatService,
        private CommissionRateResolverService $commissionRateResolverService,
        private PaymentService $paymentService,
        private PushScoreCalculatorService $pushScoreCalculatorService,
    ) {}

    // =========================================================================
    // Invoice lifecycle
    // =========================================================================

    /** @throws InsufficientStockException|Throwable */
    public function createSalesInvoice(array $data): SalesInvoice
    {
        $dbTransactionResult = DB::transaction(function () use ($data) {
            $user = auth()->user();
            $user->load('commercial');

            // Resolve the active car load first so car_load_id is stored on the invoice.
            // This is the single source of truth linking sales to the car load they belong to,
            // and is used when computing total_sold during inventory aggregation.
            $currentCarLoad = $this->carLoadService->getCurrentCarLoadForTeam($user->commercial->team);
            if ($currentCarLoad === null) {
                throw new UnprocessableEntityHttpException(
                    'Pour pourvoir faire une vente, il faut un chargement de véhicule attribué à votre équipe !'
                );
            }

            $isPaid = (bool) ($data['paid'] ?? false);

            // Step 1: Replace normal prices with credit_price for each product when the active
            // policy has apply_credit_price enabled and the invoice is unpaid.
            $creditPricedItems = $this->pricingPolicyService->applyCreditPricingToItems(
                items: $data['items'],
                isPaid: $isPaid,
            );

            // Compute the credit price difference before the surcharge is applied so we capture
            // only the delta caused by credit pricing, not the subsequent percent surcharge.
            $creditPriceDifference = 0;
            foreach ($data['items'] as $itemIndex => $originalItem) {
                $creditPriceDifference += ($creditPricedItems[$itemIndex]['price'] - $originalItem['price']) * $originalItem['quantity'];
            }

            $salesInvoice = SalesInvoice::create([
                'customer_id' => $data['customer_id'],
                'invoice_number' => 'F'.date('Ymd').'-'.str_pad(SalesInvoice::max('id') + 1, 4, '0', STR_PAD_LEFT),
                'comment' => $data['comment'] ?? 'Facture de Vente',
                'should_be_paid_at' => $data['should_be_paid_at'] ?? null,
                'commercial_id' => $user->commercial->id,
                'status' => SalesInvoiceStatus::Issued,
                'car_load_id' => $currentCarLoad->id,
                'credit_price_difference' => $creditPriceDifference,
            ]);
            $salesInvoice->refresh();

            // Step 2: Apply surcharge policy (e.g., percent increase for deferred payments) on top
            // of the already credit-priced items.
            $adjustedItems = $this->pricingPolicyService->applyPolicyToItems(
                items: $creditPricedItems,
                shouldBePaidAt: isset($data['should_be_paid_at']) ? \Carbon\Carbon::parse($data['should_be_paid_at']) : null,
                isPaid: $isPaid,
            );

            $itemsToSave = [];
            foreach ($adjustedItems as $item) {
                $salesInvoiceItem = new Vente([
                    'sales_invoice_id' => $salesInvoice->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'type' => 'INVOICE_ITEM',
                ]);
                $salesInvoiceItem->calculateProfit();
                $itemsToSave[] = $salesInvoiceItem;
            }
            $salesInvoice->items()->saveMany($itemsToSave);

            foreach ($itemsToSave as $salesInvoiceItem) {
                $this->carLoadService->decreaseProductStockInCarLoadUsingFifo(
                    $salesInvoiceItem->product,
                    $salesInvoiceItem->quantity,
                    $currentCarLoad
                );
            }

            if ($isPaid) {
                // Refresh to get stored total_amount after items were saved and recalculated.
                $salesInvoice->refresh();
                $this->paySalesInvoice($salesInvoice, [
                    'amount' => $salesInvoice->total_amount,
                    'payment_method' => $data['payment_method'],
                ], request()->user()->id);
            }

            $customer = Customer::withoutEagerLoads()->findOrFail($data['customer_id']);
            if ($customer->is_prospect) {
                $customer->is_prospect = false;
                $customer->save();
            }
            // if the customer has planned beat stops in current rounds we mark it as complete

            return $salesInvoice;
        });
        if ($dbTransactionResult instanceof SalesInvoice) {
            $affectedBeatRoundIds = $this->beatService->completeRoundStopForCustomerOnDate(
                customerId: $dbTransactionResult->customer_id,
                date: $dbTransactionResult->created_at->toDateString(),
            );

            foreach ($affectedBeatRoundIds as $beatRoundId) {
                RecalculateBeatRoundStrikeRateJob::dispatch($beatRoundId);
            }
        }

        return $dbTransactionResult;
    }

    /** @throws Throwable */
    public function updateSalesInvoice(SalesInvoice $salesInvoice, array $validatedData): void
    {
        DB::transaction(fn () => $salesInvoice->update($validatedData));
    }

    /** @throws Throwable */
    public function deleteSalesInvoice(SalesInvoice $salesInvoice): void
    {
        DB::transaction(function () use ($salesInvoice) {
            $carLoadReceivingTheStock = $this->resolveCarLoadReceivingReturnedStock($salesInvoice);

            if ($carLoadReceivingTheStock !== null) {
                foreach ($salesInvoice->items as $item) {
                    $this->carLoadService->increaseProductStockInCarLoad(
                        $item->product,
                        $item->quantity,
                        $carLoadReceivingTheStock
                    );
                }
            }

            $salesInvoice->items()->delete();
            $salesInvoice->delete();
        });
    }

    /**
     * Stock of a car load invoice goes back to the car load it was sold from, or to the
     * team's current one when that car load is already closed. Other invoices move no stock.
     */
    private function resolveCarLoadReceivingReturnedStock(SalesInvoice $salesInvoice): ?CarLoad
    {
        $invoiceCarLoad = $salesInvoice->carLoad;

        if ($invoiceCarLoad === null || ! $invoiceCarLoad->status?->isTerminal()) {
            return $invoiceCarLoad;
        }

        return $salesInvoice->commercial
            ? $this->carLoadService->getCurrentCarLoadForTeam($salesInvoice->commercial->team)
            : null;
    }

    // =========================================================================
    // Guards shared by the web controller and the back-office screens
    // =========================================================================

    /** @throws SalesInvoiceOperationException */
    public function assertInvoiceCanBeDeleted(SalesInvoice $salesInvoice): void
    {
        if ($salesInvoice->payments()->exists()) {
            throw new SalesInvoiceOperationException('Impossible de supprimer une facture avec des paiements.');
        }
    }

    /** @throws SalesInvoiceOperationException */
    public function assertItemsCanBeModified(SalesInvoice $salesInvoice): void
    {
        if ($salesInvoice->paid) {
            throw new SalesInvoiceOperationException('Impossible de modifier une facture déjà payée.');
        }
    }

    /** @throws SalesInvoiceOperationException */
    public function assertItemBelongsToInvoice(SalesInvoice $salesInvoice, Vente $item): void
    {
        if ($item->sales_invoice_id !== $salesInvoice->id || $item->type !== 'INVOICE_ITEM') {
            throw new SalesInvoiceOperationException('Cet article n\'appartient pas à cette facture.');
        }
    }

    /** @throws SalesInvoiceOperationException */
    public function assertPaymentBelongsToInvoice(SalesInvoice $salesInvoice, Payment $payment): void
    {
        if ($payment->sales_invoice_id !== $salesInvoice->id) {
            throw new SalesInvoiceOperationException('Ce paiement n\'appartient pas à cette facture.');
        }
    }

    /** @throws SalesInvoiceOperationException */
    public function assertNewPaymentIsAllowed(SalesInvoice $salesInvoice, int $amount): void
    {
        if ($salesInvoice->paid) {
            throw new SalesInvoiceOperationException('La facture est déjà payée.');
        }

        if ($amount > $salesInvoice->total_amount - $salesInvoice->total_payments) {
            throw new SalesInvoiceOperationException('Le montant du paiement dépasse le solde restant.', 'amount');
        }
    }

    /** @throws SalesInvoiceOperationException */
    public function assertPaymentAmountCanBeChanged(SalesInvoice $salesInvoice, Payment $payment, int $newAmount): void
    {
        $totalPaidExcludingCurrentPayment = (int) $salesInvoice->payments()
            ->where('id', '!=', $payment->id)
            ->sum('amount');

        if ($newAmount + $totalPaidExcludingCurrentPayment > $salesInvoice->total_amount) {
            throw new SalesInvoiceOperationException('Le nouveau montant dépasserait le total de la facture.', 'amount');
        }
    }

    // =========================================================================
    // Invoice item mutations
    // =========================================================================

    /** @throws Throwable */
    public function addItemToInvoice(SalesInvoice $salesInvoice, array $validatedData): Vente
    {
        return DB::transaction(function () use ($salesInvoice, $validatedData) {
            $salesInvoiceItem = new Vente([
                'sales_invoice_id' => $salesInvoice->id,
                'product_id' => $validatedData['product_id'],
                'quantity' => $validatedData['quantity'],
                'price' => $validatedData['price'],
                'type' => 'INVOICE_ITEM',
                'paid' => $salesInvoice->paid,
                'should_be_paid_at' => $salesInvoice->should_be_paid_at,
            ]);
            $salesInvoiceItem->calculateProfit();
            $salesInvoiceItem->save();
            $salesInvoiceItem->refresh();

            $currentCarLoad = $salesInvoice->commercial
                ? $this->carLoadService->getCurrentCarLoadForTeam($salesInvoice->commercial->team)
                : null;

            if ($currentCarLoad !== null) {
                $this->carLoadService->decreaseProductStockInCarLoadUsingFifo(
                    $salesInvoiceItem->product,
                    $salesInvoiceItem->quantity,
                    $currentCarLoad
                );
            }

            return $salesInvoiceItem;
        });
    }

    /** @throws Throwable */
    public function removeItemFromInvoice(SalesInvoice $salesInvoice, Vente $item): void
    {
        DB::transaction(function () use ($salesInvoice, $item) {
            $commercial = $salesInvoice->commercial;
            if ($commercial !== null) {
                $currentCarLoad = $this->carLoadService->getCurrentCarLoadForTeam($commercial->team);
                if ($currentCarLoad !== null) {
                    $this->carLoadService->increaseProductStockInCarLoad(
                        $item->product,
                        $item->quantity,
                        $currentCarLoad
                    );
                }
            }
            $item->delete();
            // Vente::deleted event fires and recalculates stored totals automatically.
        });
    }

    /** @throws Throwable */
    public function updateInvoiceItemProfit(Vente $item, int $profitAmount): Vente
    {
        $item->profit = $profitAmount;
        $item->save();

        return $item;
    }

    // =========================================================================
    // Payment mutations
    // =========================================================================

    /** @throws Throwable */
    public function paySalesInvoice(SalesInvoice $salesInvoice, array $validatedData, int $userId): void
    {
        DB::transaction(function () use ($salesInvoice, $validatedData, $userId) {
            $salesInvoice->payments()->create([
                'amount' => $validatedData['amount'],
                'payment_method' => $validatedData['payment_method'],
                'comment' => $validatedData['comment'] ?? null,
                'user_id' => $userId,
            ]);
            // Payment::saved event fires and recalculates stored totals automatically.
            $salesInvoice->refresh();

            if ($salesInvoice->total_payments >= $salesInvoice->total_amount) {
                $salesInvoice->markAsFullyPaid();
            }

            // Complete the customer's planned beat stop on the payment date.
            // The payment date (today) is used as the anchor, not the invoice date,
            // because deferred collection visits happen on a different day than the sale.
            if ($salesInvoice->customer_id !== null) {
                $affectedBeatRoundIds = $this->beatService->completeRoundStopForCustomerOnDate(
                    customerId: $salesInvoice->customer_id,
                    date: now()->toDateString(),
                );

                foreach ($affectedBeatRoundIds as $beatRoundId) {
                    RecalculateBeatRoundStrikeRateJob::dispatch($beatRoundId);
                }
            }
        });
    }

    // =========================================================================
    // Queries
    // =========================================================================

    /**
     * Returns overdue unpaid invoices created for the given commercial within the date range.
     * Uses the SalesInvoice::scopeOverdue() scope as the single source of truth for the
     * "overdue" definition.
     *
     * @return Collection<int, SalesInvoice>
     */
    public function getOverdueInvoicesForCommercial(
        Commercial $commercial,
        string $startDate,
        string $endDate,
    ): Collection {
        return SalesInvoice::query()
            ->overdue()
            ->where('commercial_id', $commercial->id)
            ->whereBetween('created_at', [$startDate, $endDate.' 23:59:59'])
            ->whereDate('should_be_paid_at', '<', today()->toDateString())
            ->with('customer:id,name')
            ->orderBy('should_be_paid_at')
            ->get();
    }

    // =========================================================================
    // Bulk payment
    // =========================================================================

    /**
     * Invoices still awaiting payment. Written-off invoices are excluded
     * automatically by the SalesInvoice global scope.
     *
     * @return Collection<int, SalesInvoice>
     */
    private function getUnpaidInvoices(): Collection
    {
        return SalesInvoice::query()
            ->whereIn('status', [
                SalesInvoiceStatus::Draft->value,
                SalesInvoiceStatus::Issued->value,
                SalesInvoiceStatus::PartiallyPaid->value,
            ])
            ->get();
    }

    public function getTotalUnpaidInvoicesAmount(): int
    {
        return (int) $this->getUnpaidInvoices()->sum('total_remaining');
    }

    public function getUnpaidInvoicesCount(): int
    {
        return $this->getUnpaidInvoices()->count();
    }

    /**
     * Pay multiple unpaid invoices for a single customer with one payment operation.
     *
     * The given amount is distributed from the oldest unpaid invoice to the newest,
     * paying each invoice in full before moving on to the next one until the amount
     * is exhausted (partial settlement of the last touched invoice is allowed).
     *
     * The total amount must not exceed the sum of all remaining balances across the
     * customer's unpaid invoices. Throws UnprocessableEntityHttpException otherwise.
     *
     * @throws UnprocessableEntityHttpException when totalAmountToDistribute exceeds total owed.
     * @throws Throwable
     */
    public function payCustomerUnpaidInvoicesInBulk(
        Customer $customer,
        int $totalAmountToDistribute,
        string $paymentMethod,
        int $userId,
    ): BulkCustomerPaymentResultData {
        return DB::transaction(function () use ($customer, $totalAmountToDistribute, $paymentMethod, $userId) {
            $unpaidInvoices = SalesInvoice::query()
                ->where('customer_id', $customer->id)
                ->whereIn('status', [SalesInvoiceStatus::Issued->value, SalesInvoiceStatus::PartiallyPaid->value])
                ->orderBy('created_at')
                ->get();

            $totalOwedByCustomer = $unpaidInvoices->sum(fn (SalesInvoice $invoice) => $invoice->total_remaining);

            if ($totalAmountToDistribute > $totalOwedByCustomer) {
                throw new UnprocessableEntityHttpException(
                    "Le montant saisi ({$totalAmountToDistribute} F) dépasse le total dû ".
                    "({$totalOwedByCustomer} F) pour ce client."
                );
            }

            $remainingAmountToDistribute = $totalAmountToDistribute;
            $invoicePayments = [];

            foreach ($unpaidInvoices as $unpaidInvoice) {
                if ($remainingAmountToDistribute === 0) {
                    break;
                }

                $invoiceRemainingBalance = $unpaidInvoice->total_remaining;

                if ($invoiceRemainingBalance <= 0) {
                    continue;
                }

                $amountAllocatedToThisInvoice = min($remainingAmountToDistribute, $invoiceRemainingBalance);

                $this->paySalesInvoice($unpaidInvoice, [
                    'amount' => $amountAllocatedToThisInvoice,
                    'payment_method' => $paymentMethod,
                ], $userId);

                $unpaidInvoice->refresh();

                $invoicePayments[] = [
                    'invoice_id' => $unpaidInvoice->id,
                    'invoice_number' => $unpaidInvoice->invoice_number,
                    'amount_paid' => $amountAllocatedToThisInvoice,
                    'was_fully_paid' => $unpaidInvoice->status === SalesInvoiceStatus::FullyPaid,
                ];

                $remainingAmountToDistribute -= $amountAllocatedToThisInvoice;
            }

            return new BulkCustomerPaymentResultData(
                totalAmountDistributed: $totalAmountToDistribute,
                invoicePayments: $invoicePayments,
            );
        });
    }

    /** @throws Throwable */
    public function removePaymentFromInvoice(Payment $payment): void
    {
        DB::transaction(fn () => $payment->delete());
        // Payment::deleted event fires and recalculates stored totals automatically.
    }

    /** @throws Throwable */
    public function updatePaymentOnInvoice(
        SalesInvoice $salesInvoice,
        Payment $payment,
        array $validatedData,
    ): void {
        DB::transaction(function () use ($salesInvoice, $payment, $validatedData) {
            // Refresh so stored total_amount and total_estimated_profit are current
            // before computing the proportional profit and commission for the new amount.
            $salesInvoice->refresh();
            $newAmount = $validatedData['amount'];

            $payment->update([
                'amount' => $newAmount,
                'profit' => $salesInvoice->computeRealizedProfitForPaymentAmount($newAmount),
                'commercial_commission' => $salesInvoice->computeCommercialCommissionForPaymentAmount($newAmount),
                'payment_method' => $validatedData['payment_method'],
                'comment' => $validatedData['comment'] ?? null,
            ]);
            // Payment::saved event fires and recalculates stored totals automatically.
            $salesInvoice->refresh();

            if ($salesInvoice->total_payments >= $salesInvoice->total_amount) {
                $salesInvoice->markAsFullyPaid();
            }
        });
    }

    // =========================================================================
    // Bulk actions
    // =========================================================================

    /** @param  int[]  $salesInvoiceIds */
    public function previewBulkDeletion(array $salesInvoiceIds): BulkInvoiceActionPreviewDTO
    {
        return $this->previewBulkAction($salesInvoiceIds, $this->assertInvoiceCanBeDeleted(...));
    }

    /** @param  int[]  $salesInvoiceIds */
    public function previewBulkWriteOff(array $salesInvoiceIds): BulkInvoiceActionPreviewDTO
    {
        return $this->previewBulkAction($salesInvoiceIds, $this->assertInvoiceCanBeWrittenOff(...));
    }

    /**
     * Delete several invoices, all or none.
     *
     * @param  int[]  $salesInvoiceIds
     *
     * @throws SalesInvoiceOperationException|Throwable
     */
    public function deleteSalesInvoices(array $salesInvoiceIds): void
    {
        DB::transaction(function () use ($salesInvoiceIds): void {
            foreach ($this->findAllInvoicesForUpdate($salesInvoiceIds) as $salesInvoice) {
                $this->assertInvoiceCanBeDeleted($salesInvoice);
                $this->deleteSalesInvoice($salesInvoice);
            }
        });
    }

    /**
     * Write off several invoices, all or none.
     *
     * @param  int[]  $salesInvoiceIds
     *
     * @throws InvoiceWriteOffException|SalesInvoiceOperationException|Throwable
     */
    public function writeOffInvoices(array $salesInvoiceIds): void
    {
        DB::transaction(function () use ($salesInvoiceIds): void {
            foreach ($this->findAllInvoicesForUpdate($salesInvoiceIds) as $salesInvoice) {
                $this->writeOffInvoice($salesInvoice);
            }
        });
    }

    /**
     * @param  int[]  $salesInvoiceIds
     * @param  Closure(SalesInvoice): void  $assertEligible
     */
    private function previewBulkAction(array $salesInvoiceIds, Closure $assertEligible): BulkInvoiceActionPreviewDTO
    {
        $eligibleInvoices = SalesInvoice::query()->findMany($salesInvoiceIds)
            ->filter(function (SalesInvoice $salesInvoice) use ($assertEligible): bool {
                try {
                    $assertEligible($salesInvoice);

                    return true;
                } catch (InvoiceWriteOffException|SalesInvoiceOperationException) {
                    return false;
                }
            });

        return new BulkInvoiceActionPreviewDTO(
            eligibleInvoiceIds: $eligibleInvoices->modelKeys(),
            ineligibleInvoiceCount: count($salesInvoiceIds) - $eligibleInvoices->count(),
            totalCollected: (int) $eligibleInvoices->sum('total_payments'),
            totalRemaining: (int) $eligibleInvoices->sum('total_remaining'),
        );
    }

    /**
     * @param  int[]  $salesInvoiceIds
     * @return Collection<int, SalesInvoice>
     */
    private function findAllInvoicesForUpdate(array $salesInvoiceIds): Collection
    {
        $salesInvoices = SalesInvoice::query()->lockForUpdate()->findMany($salesInvoiceIds);

        if ($salesInvoices->count() !== count(array_unique($salesInvoiceIds))) {
            throw new SalesInvoiceOperationException("Une des factures n'est plus disponible. Aucune facture n'a été modifiée.");
        }

        return $salesInvoices;
    }

    // =========================================================================
    // Write-off (definitively lost debt)
    // =========================================================================

    /**
     * Mark an invoice as definitively lost (uncollectible). Written-off invoices
     * are excluded from every debt/AR aggregation via the SalesInvoice global
     * scope, but remain in the database for audit purposes.
     *
     * A partially paid invoice can be written off: only its unpaid balance is lost.
     * Payments already received stay collected (see Payment::salesInvoice()).
     *
     * @throws InvoiceWriteOffException when already written off or fully paid
     */
    public function writeOffInvoice(SalesInvoice $salesInvoice): void
    {
        $this->assertInvoiceCanBeWrittenOff($salesInvoice);

        DB::transaction(function () use ($salesInvoice): void {
            $salesInvoice->written_off_at = now();
            $salesInvoice->save();
        });
    }

    /** @throws InvoiceWriteOffException */
    public function assertInvoiceCanBeWrittenOff(SalesInvoice $salesInvoice): void
    {
        if ($salesInvoice->isWrittenOff()) {
            throw new InvoiceWriteOffException('Cette facture a déjà été marquée comme perdue.');
        }

        if ($salesInvoice->total_amount > 0 && $salesInvoice->total_payments >= $salesInvoice->total_amount) {
            throw new InvoiceWriteOffException(
                'Impossible de marquer cette facture comme perdue : elle est entièrement payée.'
            );
        }
    }

    /**
     * Paginated audit listing of every written-off (definitively lost) invoice,
     * bypassing the SCOPE_NOT_WRITTEN_OFF global scope.
     */
    public function getWrittenOffInvoices(int $perPage = 25): LengthAwarePaginator
    {
        return SalesInvoice::query()
            ->onlyWrittenOff()
            ->with([
                'customer:id,name,phone_number,address',
                'commercial:id,name',
            ])
            ->orderByDesc('written_off_at')
            ->paginate($perPage);
    }
}

<?php

namespace Tests\Feature\Payment;

use App\Enums\AccountType;
use App\Enums\CaisseType;
use App\Enums\CarLoadStatus;
use App\Enums\SalesInvoiceStatus;
use App\Models\Account;
use App\Models\Caisse;
use App\Models\CarLoad;
use App\Models\CarLoadItem;
use App\Models\Commercial;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\Team;
use App\Models\User;
use App\Models\Vente;
use App\Services\AccountService;
use App\Services\DailySalesInvoicesService;
use App\Services\VersementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceReversalTest extends TestCase
{
    use RefreshDatabase;

    private User $salespersonUser;

    private User $managerUser;

    private Commercial $commercial;

    private Product $product;

    private CarLoad $carLoad;

    private CarLoadItem $carLoadItem;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-03 10:00');

        $this->salespersonUser = User::factory()->create();
        $this->managerUser = User::factory()->create();

        $team = Team::create(['name' => 'Equipe', 'user_id' => $this->managerUser->id]);
        $this->commercial = Commercial::create([
            'name' => 'Commercial Test',
            'phone_number' => '221700000001',
            'gender' => 'male',
            'user_id' => $this->salespersonUser->id,
        ]);
        $this->commercial->forceFill(['team_id' => $team->id])->save();

        $this->product = Product::create(['name' => 'Produit', 'price' => 5_000, 'cost_price' => 3_000]);

        $this->carLoad = CarLoad::create([
            'name' => 'Chargement',
            'team_id' => $team->id,
            'status' => CarLoadStatus::Selling,
            'load_date' => now()->subDay(),
            'return_date' => now()->addDays(10),
            'returned' => false,
        ]);

        // 10 units were already sold out of the 100 loaded.
        $this->carLoadItem = $this->carLoad->items()->create([
            'product_id' => $this->product->id,
            'quantity_loaded' => 100,
            'quantity_left' => 90,
            'loaded_at' => now()->subDay(),
        ]);
    }

    /** @param  int[]  $paymentAmounts */
    private function makeInvoice(array $paymentAmounts = [], ?CarLoad $carLoad = null, bool $linkedToCarLoad = true): SalesInvoice
    {
        $customer = Customer::create([
            'name' => 'Client Test',
            'phone_number' => '221'.rand(700000000, 799999999),
            'owner_number' => '221'.rand(700000000, 799999999),
            'gps_coordinates' => '14.6928,17.4467',
            'commercial_id' => $this->commercial->id,
        ]);

        $invoice = SalesInvoice::create([
            'customer_id' => $customer->id,
            'commercial_id' => $this->commercial->id,
            'car_load_id' => $linkedToCarLoad ? ($carLoad ?? $this->carLoad)->id : null,
            'status' => SalesInvoiceStatus::Issued,
        ]);

        Vente::create([
            'sales_invoice_id' => $invoice->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'price' => 5_000,
            'profit' => 20_000,
            'type' => Vente::TYPE_INVOICE,
        ]);

        foreach ($paymentAmounts as $paymentAmount) {
            Payment::create([
                'sales_invoice_id' => $invoice->id,
                'amount' => $paymentAmount,
                'payment_method' => 'CASH',
                'user_id' => $this->salespersonUser->id,
            ]);
        }

        if (array_sum($paymentAmounts) === 50_000) {
            $invoice->refresh()->markAsFullyPaid();
        }

        return $invoice->refresh();
    }

    private function performVersement(): void
    {
        $mainCaisse = Caisse::create([
            'name' => 'Caisse principale',
            'caisse_type' => CaisseType::Main,
            'balance' => 0,
            'closed' => false,
        ]);

        Account::firstOrCreate(
            ['account_type' => AccountType::MerchandiseSales],
            ['name' => 'Vente marchandises', 'balance' => 0, 'is_active' => true],
        );

        app(VersementService::class)->performVersement($this->commercial, $mainCaisse);
    }

    private function cancelPaymentsThroughHttp(SalesInvoice $invoice): TestResponse
    {
        return $this->actingAs($this->managerUser)->from(route('ventes.index'))->post(
            route('sales-invoices.cancel-payments', $invoice->id),
            ['cancellation_reason' => 'Marquée payée par erreur'],
        );
    }

    private function deleteInvoiceThroughHttp(SalesInvoice $invoice): TestResponse
    {
        return $this->actingAs($this->managerUser)->from(route('ventes.index'))
            ->delete(route('sales-invoices.destroy', $invoice->id));
    }

    private function caisseBalance(): int
    {
        return $this->commercial->caisse->fresh()->balance;
    }

    private function collectedAccountBalance(): int
    {
        return Account::where('account_type', AccountType::CommercialCollected->value)
            ->where('commercial_id', $this->commercial->id)
            ->firstOrFail()
            ->balance;
    }

    public function test_cancelling_a_paid_invoice_puts_it_back_to_unpaid_and_empties_the_caisse(): void
    {
        $invoice = $this->makeInvoice([50_000]);
        $this->assertSame(50_000, $this->caisseBalance());

        $this->cancelPaymentsThroughHttp($invoice)->assertRedirect(route('ventes.index'))->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame(SalesInvoiceStatus::Issued, $invoice->status);
        $this->assertFalse($invoice->paid);
        $this->assertSame(0, $invoice->total_payments);
        $this->assertSame(0, $invoice->total_realized_profit);
        $this->assertSame(50_000, $invoice->total_amount);
        $this->assertFalse((bool) $invoice->items()->first()->paid);
        $this->assertSame(0, $this->caisseBalance());
        $this->assertSame(0, $this->collectedAccountBalance());
        $this->assertSame(90, $this->carLoadItem->fresh()->quantity_left, 'Cancelling a payment moves no stock.');
        $this->assertTrue(app(AccountService::class)->isGlobalInvariantSatisfied());
    }

    public function test_all_partial_payments_are_cancelled_and_only_this_invoice_is_affected(): void
    {
        $otherInvoice = $this->makeInvoice([7_000]);
        $invoice = $this->makeInvoice([20_000, 5_000]);

        $this->cancelPaymentsThroughHttp($invoice)->assertSessionHas('success');

        $this->assertSame(0, $invoice->fresh()->total_payments);
        $this->assertSame(7_000, $otherInvoice->fresh()->total_payments);
        $this->assertSame(7_000, $this->caisseBalance());
        $this->assertSame(
            2,
            Payment::withoutGlobalScope(Payment::SCOPE_NOT_CANCELLED)->whereNotNull('cancelled_at')->count(),
        );
    }

    public function test_cancellation_is_rejected_once_the_versement_of_the_day_is_done(): void
    {
        $invoice = $this->makeInvoice([50_000]);
        $this->performVersement();

        $this->cancelPaymentsThroughHttp($invoice)->assertSessionHasErrors('error');

        $this->assertSame(50_000, $invoice->fresh()->total_payments);
        $this->assertSame(SalesInvoiceStatus::FullyPaid, $invoice->fresh()->status);
    }

    public function test_one_versed_payment_blocks_the_cancellation_of_all_payments(): void
    {
        $invoice = $this->makeInvoice([20_000]);
        $this->performVersement();

        Carbon::setTestNow('2026-03-04 10:00');
        Payment::create([
            'sales_invoice_id' => $invoice->id,
            'amount' => 5_000,
            'payment_method' => 'CASH',
            'user_id' => $this->salespersonUser->id,
        ]);

        $this->cancelPaymentsThroughHttp($invoice)->assertSessionHasErrors('error');

        $this->assertSame(25_000, $invoice->fresh()->total_payments);
        $this->assertSame(5_000, $this->caisseBalance());
    }

    public function test_a_versement_of_a_previous_day_does_not_block_the_cancellation(): void
    {
        $this->makeInvoice([7_000]);
        $this->performVersement();

        Carbon::setTestNow('2026-03-04 10:00');
        $invoice = $this->makeInvoice([50_000]);

        $this->cancelPaymentsThroughHttp($invoice)->assertSessionHas('success');

        $this->assertSame(0, $invoice->fresh()->total_payments);
        $this->assertSame(0, $this->caisseBalance());
    }

    public function test_cancelling_payments_of_an_unpaid_invoice_is_rejected(): void
    {
        $invoice = $this->makeInvoice();

        $this->cancelPaymentsThroughHttp($invoice)->assertSessionHasErrors('error');
    }

    public function test_cancelling_payments_requires_a_reason(): void
    {
        $invoice = $this->makeInvoice([50_000]);

        $this->actingAs($this->managerUser)
            ->post(route('sales-invoices.cancel-payments', $invoice->id))
            ->assertSessionHasErrors('cancellation_reason');

        $this->assertSame(50_000, $invoice->fresh()->total_payments);
    }

    public function test_deleting_a_paid_invoice_cancels_the_payment_and_returns_the_stock(): void
    {
        $invoice = $this->makeInvoice([50_000]);

        $this->deleteInvoiceThroughHttp($invoice)->assertRedirect(route('ventes.index'))->assertSessionHas('success');

        $this->assertDatabaseMissing('sales_invoices', ['id' => $invoice->id]);
        $this->assertDatabaseMissing('ventes', ['sales_invoice_id' => $invoice->id]);
        $this->assertSame(100, $this->carLoadItem->fresh()->quantity_left);
        $this->assertSame(0, $this->caisseBalance());
        $this->assertSame(0, $this->collectedAccountBalance());
        $this->assertTrue(app(AccountService::class)->isGlobalInvariantSatisfied());
    }

    public function test_deleting_an_unpaid_invoice_returns_the_stock_to_its_own_car_load(): void
    {
        $invoice = $this->makeInvoice();

        // A later car load becomes the team's current one.
        $laterCarLoad = $this->carLoad->replicate()->fill(['return_date' => now()->addDays(30)]);
        $laterCarLoad->save();
        $laterItem = $laterCarLoad->items()->create([
            'product_id' => $this->product->id,
            'quantity_loaded' => 50,
            'quantity_left' => 50,
            'loaded_at' => now(),
        ]);

        $this->deleteInvoiceThroughHttp($invoice)->assertSessionHas('success');

        $this->assertSame(100, $this->carLoadItem->fresh()->quantity_left);
        $this->assertSame(50, $laterItem->fresh()->quantity_left);
    }

    public function test_deleting_an_invoice_without_car_load_moves_no_stock(): void
    {
        $invoice = $this->makeInvoice(linkedToCarLoad: false);

        $this->deleteInvoiceThroughHttp($invoice)->assertSessionHas('success');

        $this->assertDatabaseMissing('sales_invoices', ['id' => $invoice->id]);
        $this->assertSame(90, $this->carLoadItem->fresh()->quantity_left);
    }

    public function test_deleting_is_rejected_once_the_versement_of_the_day_is_done(): void
    {
        $invoice = $this->makeInvoice([50_000]);
        $this->performVersement();

        $this->deleteInvoiceThroughHttp($invoice)->assertSessionHasErrors('error');

        $this->assertDatabaseHas('sales_invoices', ['id' => $invoice->id]);
        $this->assertSame(50_000, $invoice->fresh()->total_payments);
        $this->assertSame(90, $this->carLoadItem->fresh()->quantity_left);
    }

    public function test_deleting_is_rejected_when_the_car_load_inventory_is_closed(): void
    {
        $invoice = $this->makeInvoice([50_000]);
        $this->carLoad->update(['status' => CarLoadStatus::FullInventory]);

        $this->deleteInvoiceThroughHttp($invoice)->assertSessionHasErrors('error');

        $this->assertSame(50_000, $invoice->fresh()->total_payments);
        $this->assertSame(50_000, $this->caisseBalance());
        $this->assertSame(90, $this->carLoadItem->fresh()->quantity_left);
    }

    public function test_a_failed_stock_return_rolls_back_the_payment_cancellation(): void
    {
        $invoice = $this->makeInvoice([50_000]);
        $this->carLoadItem->delete();

        $this->deleteInvoiceThroughHttp($invoice)->assertSessionHasErrors('error');

        $this->assertSame(50_000, $invoice->fresh()->total_payments);
        $this->assertSame(50_000, $this->caisseBalance());
        $this->assertSame(50_000, $this->collectedAccountBalance());
    }

    public function test_unpaid_filter_lists_an_invoice_whose_payment_was_cancelled(): void
    {
        $invoice = $this->makeInvoice([50_000]);
        $this->cancelPaymentsThroughHttp($invoice);

        $unpaidInvoiceIds = app(DailySalesInvoicesService::class)
            ->getDailySales(today(), null, 'unpaid')
            ->pluck('invoiceId')
            ->all();

        $this->assertSame([$invoice->id], $unpaidInvoiceIds);
    }
}

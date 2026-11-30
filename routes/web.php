<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDebtController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BeatController;
use App\Http\Controllers\BeatRoundPerformanceController;
use App\Http\Controllers\BeatStopController;
use App\Http\Controllers\CaisseController;
use App\Http\Controllers\CarLoadController;
use App\Http\Controllers\CarLoadExpenseController;
use App\Http\Controllers\CommercialController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\CustomerCategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerTagController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryBatchController;
use App\Http\Controllers\DepenseController;
use App\Http\Controllers\GeographicStatsController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\HrController;
use App\Http\Controllers\InvestmentController;
use App\Http\Controllers\LigneController;
use App\Http\Controllers\MonthlyFixedCostController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\PricingPolicyController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductFamilyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseInvoiceController;
use App\Http\Controllers\SalesInvoiceController;
use App\Http\Controllers\SectorController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VenteController;
use App\Http\Controllers\WeeklyRoundsController;
use App\Http\Controllers\ZoneController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/', [DashboardController::class, 'index']);

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('commerciaux/{commercial}/activity', [CommercialController::class, 'activity'])->name('commerciaux.activity');
    Route::resource('commerciaux', CommercialController::class);
    Route::get('/commercials', [CommercialController::class, 'getCommercials'])->name('commercials.list');
    Route::resource('customers', CustomerController::class);
    Route::resource('produits', ProductController::class);
    Route::resource('product-families', ProductFamilyController::class)->only(['store', 'update', 'destroy']);
    Route::post('product-families/{product_family}/products', [ProductFamilyController::class, 'addProducts'])->name('product-families.add-products');
    Route::delete('product-families/{product_family}/products/{product}', [ProductFamilyController::class, 'removeProduct'])->name('product-families.remove-product');
    Route::resource('product-categories', ProductCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('ventes/sales_history', [VenteController::class, 'salesHistory']);
    Route::get('ventes/product-stats', [VenteController::class, 'productStats'])->name('ventes.product-stats');
    Route::get('ventes/tournees-semaine', [WeeklyRoundsController::class, 'index'])->name('ventes.weekly-rounds');
    Route::resource('ventes', VenteController::class);
    Route::resource('zones', ZoneController::class);
    Route::get('zones/{zone}/lignes', [ZoneController::class, 'lignes'])->name('zones.lignes');
    Route::get('lignes/unassigned-customers', [LigneController::class, 'getUnassignedCustomers'])->name('lignes.unassigned-customers');
    Route::resource('lignes', LigneController::class)->only(['index', 'store', 'update', 'destroy', 'show']);
    Route::get('lignes/{ligne}/customers', [LigneController::class, 'customers'])->name('lignes.customers');
    Route::post('lignes/{ligne}/assign-customer', [LigneController::class, 'assignCustomer'])->name('lignes.assign-customer');
    Route::post('/lignes/{ligne}/assign-customers', [LigneController::class, 'assignCustomers'])->name('lignes.assign-customers');
    Route::resource('orders', OrderController::class);
    Route::post('/orders/{order}/items', [OrderController::class, 'addItem'])->name('orders.items.store');
    Route::delete('/orders/{order}/items/{item}', [OrderController::class, 'removeItem'])->name('orders.items.destroy');
    Route::post('/orders/{order}/create-invoice', [OrderController::class, 'createInvoice'])
        ->name('orders.create-invoice');

    Route::get('/delivery-batches', [DeliveryBatchController::class, 'index'])->name('delivery-batches.index');
    Route::post('/delivery-batches', [DeliveryBatchController::class, 'store'])->name('delivery-batches.store');
    Route::put('/delivery-batches/{deliveryBatch}', [DeliveryBatchController::class, 'update'])->name('delivery-batches.update');
    Route::delete('/delivery-batches/{deliveryBatch}', [DeliveryBatchController::class, 'destroy'])->name('delivery-batches.destroy');
    Route::post('/delivery-batches/{deliveryBatch}/orders', [DeliveryBatchController::class, 'addOrders'])->name('delivery-batches.add-orders');
    Route::delete('/delivery-batches/{deliveryBatch}/orders/{order}', [DeliveryBatchController::class, 'removeOrder'])->name('delivery-batches.remove-order');
    Route::post('/delivery-batches/{deliveryBatch}/assign-livreur', [DeliveryBatchController::class, 'assignLivreur'])->name('delivery-batches.assign-livreur');
    Route::get('/delivery-batches/available-orders', [DeliveryBatchController::class, 'getAvailableOrders'])->name('delivery-batches.available-orders');
    Route::get('/delivery-batches/{deliveryBatch}/export-pdf', [DeliveryBatchController::class, 'exportPdf'])
        ->name('delivery-batches.export-pdf');

    Route::get('/clients/{client}/history', [CustomerController::class, 'history'])->name('clients.history');
    Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->name('orders.payments.store');
    Route::get('/orders/{order}/payments', [PaymentController::class, 'index'])->name('orders.payments.index');

    Route::resource('sales-invoices', SalesInvoiceController::class);
    Route::post('/sales-invoices/{salesInvoice}/cancel-payments', [SalesInvoiceController::class, 'cancelInvoicePayments'])->name('sales-invoices.cancel-payments');
    Route::get('/sales-invoices-written-off', [SalesInvoiceController::class, 'writtenOff'])->name('sales-invoices.written-off');
    Route::get('/sales-invoices/{salesInvoice}/pdf', [SalesInvoiceController::class, 'exportPdf'])->name('sales-invoices.pdf');
    Route::get('/sales-invoices-unpaid/pdf', [SalesInvoiceController::class, 'exportUnpaidPdf'])->name('sales-invoices.unpaid-pdf');
    Route::get('/sales-invoices-filtered/export-pdf', [SalesInvoiceController::class, 'exportFilteredPdf'])->name('sales-invoices.export-pdf');
    Route::post('/sales-invoices/{salesInvoice}/items', [SalesInvoiceController::class, 'addItem'])->name('sales-invoices.items.store');
    Route::put('/sales-invoices/{salesInvoice}/items/{item}', [SalesInvoiceController::class, 'updateProfit'])->name('sales-invoices.items.update');
    Route::delete('/sales-invoices/{salesInvoice}/items/{item}', [SalesInvoiceController::class, 'removeItem'])->name('sales-invoices.items.destroy');
    Route::post('/sales-invoices/{salesInvoice}/payments', [SalesInvoiceController::class, 'addPayment'])->name('sales-invoices.payments.store');
    Route::put('/sales-invoices/{salesInvoice}/payments/{payment}', [SalesInvoiceController::class, 'updatePayment'])->name('sales-invoices.payments.update');
    Route::delete('/sales-invoices/{salesInvoice}/payments/{payment}', [SalesInvoiceController::class, 'removePayment'])->name('sales-invoices.payments.destroy');
    Route::post('/sales-invoices/{salesInvoice}/payments/{payment}/cancel', [SalesInvoiceController::class, 'cancelPayment'])->name('sales-invoices.payments.cancel');

    // Beat Management Routes
    Route::prefix('beats')->name('beats.')->group(function () {
        Route::get('/', [BeatStopController::class, 'index'])->name('index');
        Route::get('/create', [BeatStopController::class, 'create'])->name('create');
        Route::post('/', [BeatStopController::class, 'store'])->name('store');
        Route::get('/{beat}', [BeatStopController::class, 'show'])->name('show');
        Route::get('/{beat}/edit', [BeatStopController::class, 'edit'])->name('edit');
        Route::put('/{beat}', [BeatStopController::class, 'update'])->name('update');
        Route::delete('/{beat}', [BeatStopController::class, 'destroy'])->name('destroy');
        Route::post('/{beat}/add-customers', [BeatStopController::class, 'addCustomers'])->name('add-customers');
        Route::put('/{beat}/reorder-customers', [BeatStopController::class, 'reorderCustomers'])->name('reorder-customers');
        Route::get('/{beat}/pdf', [BeatStopController::class, 'exportPdf'])->name('pdf');
        Route::get('/{beat}/history', [BeatStopController::class, 'getHistory'])->name('history');
        Route::get('/{beat}/left-out-customers', [BeatStopController::class, 'getLeftOutCustomersForDate'])->name('left-out-customers');
        Route::get('/{beat}/left-out-customers/pdf', [BeatStopController::class, 'exportLeftOutCustomersPdf'])->name('left-out-customers.pdf');
        Route::get('/{beat}/rounds/{date}', [BeatStopController::class, 'getRoundDetail'])->name('rounds.detail');
        Route::get('/{beat}/rounds/{beatRound}/performance', [BeatRoundPerformanceController::class, 'show'])->name('rounds.performance');
        Route::post('/{beat}/rounds', [BeatStopController::class, 'storeRound'])->name('rounds.store');
        Route::delete('/{beat}/rounds/{beatRound}', [BeatStopController::class, 'destroyRound'])->name('rounds.destroy');

        // Beat Stops
        Route::get('/beat-stops/{beatStop}', [BeatController::class, 'show'])->name('beat-stops.show');
        Route::post('/beat-stops/{beatStop}/complete', [BeatController::class, 'complete'])->name('beat-stops.complete');
        Route::post('/beat-stops/{beatStop}/cancel', [BeatController::class, 'cancel'])->name('beat-stops.cancel');
        Route::delete('/beat-stops/{beatStop}', [BeatController::class, 'destroy'])->name('beat-stops.destroy');
    });

    // Commission Management Routes
    Route::prefix('commissions')->name('commissions.')->group(function () {
        Route::get('/', [CommissionController::class, 'index'])->name('index');
        Route::post('/new-customer-settings', [CommissionController::class, 'upsertNewCustomerCommissionSetting'])->name('new-customer-settings.upsert');
        Route::post('/category-rates', [CommissionController::class, 'upsertCategoryRate'])->name('category-rates.upsert');
        Route::delete('/category-rates/{categoryRate}', [CommissionController::class, 'destroyCategoryRate'])->name('category-rates.destroy');
        Route::post('/work-periods', [CommissionController::class, 'storeWorkPeriod'])->name('work-periods.store');
        Route::delete('/work-periods/{workPeriod}', [CommissionController::class, 'destroyWorkPeriod'])->name('work-periods.destroy');
        Route::post('/global-tiers', [CommissionController::class, 'storeGlobalTier'])->name('global-tiers.store');
        Route::put('/global-tiers/{tier}', [CommissionController::class, 'updateGlobalTier'])->name('global-tiers.update');
        Route::delete('/global-tiers/{tier}', [CommissionController::class, 'destroyGlobalTier'])->name('global-tiers.destroy');
        Route::post('/work-periods/{workPeriod}/tiers', [CommissionController::class, 'storeTier'])->name('tiers.store');
        Route::delete('/tiers/{tier}', [CommissionController::class, 'destroyTier'])->name('tiers.destroy');
        Route::post('/work-periods/{workPeriod}/penalties', [CommissionController::class, 'storePenalty'])->name('penalties.store');
        Route::delete('/penalties/{penalty}', [CommissionController::class, 'destroyPenalty'])->name('penalties.destroy');
        Route::post('/work-periods/{workPeriod}/compute', [CommissionController::class, 'computeForWorkPeriod'])->name('work-periods.compute');
        Route::post('/work-periods/{workPeriod}/{workDay}/re-compute', [CommissionController::class, 'recomputeCommissionsForWorkDay'])->name('work-periods.recompute-commissions-for-work-day');
        Route::post('/work-periods/{workPeriod}/finalize', [CommissionController::class, 'finalizeWorkPeriod'])->name('work-periods.finalize');
    });

    // Monthly Fixed Cost Management Routes
    Route::prefix('monthly-fixed-costs')->name('monthly-fixed-costs.')->group(function () {
        Route::get('/', [MonthlyFixedCostController::class, 'index'])->name('index');
        Route::post('/', [MonthlyFixedCostController::class, 'store'])->name('store');
        Route::put('/{monthlyFixedCost}', [MonthlyFixedCostController::class, 'update'])->name('update');
        Route::delete('/{monthlyFixedCost}', [MonthlyFixedCostController::class, 'destroy'])->name('destroy');
        Route::post('/finalize-month', [MonthlyFixedCostController::class, 'finalizeMonth'])->name('finalize-month');
    });

    // Pricing Policy Management Routes
    Route::prefix('pricing-policies')->name('pricing-policies.')->group(function () {
        Route::get('/', [PricingPolicyController::class, 'index'])->name('index');
        Route::post('/', [PricingPolicyController::class, 'store'])->name('store');
        Route::put('/{pricingPolicy}', [PricingPolicyController::class, 'update'])->name('update');
        Route::post('/{pricingPolicy}/activate', [PricingPolicyController::class, 'activate'])->name('activate');
    });

    // Investment Management Routes
    Route::prefix('investments')->name('investments.')->group(function () {
        Route::get('/', [InvestmentController::class, 'index'])->name('index');
        Route::post('/', [InvestmentController::class, 'store'])->name('store');
        Route::put('/{investment}', [InvestmentController::class, 'update'])->name('update');
        Route::delete('/{investment}', [InvestmentController::class, 'destroy'])->name('destroy');
    });

    // Expense Management Routes
    Route::prefix('depenses')->name('depenses.')->group(function () {
        Route::get('/', [DepenseController::class, 'index'])->name('index');
        Route::post('/', [DepenseController::class, 'store'])->name('store');
        Route::delete('/{depense}', [DepenseController::class, 'destroy'])->name('destroy');
        Route::put('/{depense}', [DepenseController::class, 'update'])->name('update');

        // Type Depense Routes
        Route::post('/types', [DepenseController::class, 'storeType'])->name('types.store');
        Route::put('/types/{typeDepense}', [DepenseController::class, 'updateType'])->name('types.update');
        Route::delete('/types/{typeDepense}', [DepenseController::class, 'destroyType'])->name('types.destroy');
    });

    // Customer Management Routes
    Route::prefix('clients')->name('clients.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('/map', [CustomerController::class, 'map'])->name('map');
        Route::get('/search', [CustomerController::class, 'search'])->name('search');
        Route::get('/top-customers', [CustomerController::class, 'topCustomers'])->name('top-customers');
        Route::get('/top-customers/export-pdf', [CustomerController::class, 'exportTopCustomersPdf'])->name('top-customers.export-pdf');
        Route::get('/activity-map', [CustomerController::class, 'customerActivity'])->name('activity-map');
        Route::get('/activity-map/export-pdf', [CustomerController::class, 'exportCustomerActivityPdf'])->name('activity-map.export-pdf');
        Route::get('/area-analysis', [CustomerController::class, 'areaAnalysis'])->name('area-analysis');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::get('/{client}', [CustomerController::class, 'show'])->name('show');
        Route::put('/{client}', [CustomerController::class, 'update'])->name('update');
        Route::delete('/{client}', [CustomerController::class, 'destroy'])->name('destroy');
        Route::post('/{client}/prospection-events', [CustomerController::class, 'storeProspectionEvent'])->name('prospection-events.store');
        Route::get('/{client}/invoices', [CustomerController::class, 'customerInvoicesJson'])->name('invoices');
    });
    Route::resource('customer-categories', CustomerCategoryController::class);
    Route::post('customer-categories/{customerCategory}/add-customers', [CustomerCategoryController::class, 'addCustomers'])->name('customer-categories.add-customers');

    // Customer Tags Routes
    Route::get('customer-tags', [CustomerTagController::class, 'index'])->name('customer-tags.index');
    Route::post('customer-tags', [CustomerTagController::class, 'store'])->name('customer-tags.store');
    Route::put('customer-tags/{customerTag}', [CustomerTagController::class, 'update'])->name('customer-tags.update');
    Route::delete('customer-tags/{customerTag}', [CustomerTagController::class, 'destroy'])->name('customer-tags.destroy');
    Route::post('clients/{client}/tags', [CustomerTagController::class, 'syncCustomerTags'])->name('clients.tags.sync');

    // Supplier Management Routes
    Route::resource('suppliers', SupplierController::class);

    // Vehicle Management Routes
    Route::resource('vehicles', VehicleController::class)->only(['index', 'store', 'update', 'destroy']);

    // Purchase Invoice Management Routes
    Route::resource('purchase-invoices', PurchaseInvoiceController::class);
    Route::post('purchase-invoices/{purchaseInvoice}/put-in-stock', [PurchaseInvoiceController::class, 'putItemsToStock'])
        ->name('purchase-invoices.put-in-stock');

    Route::put('products/{product}/update-stock-entries', [ProductController::class, 'updateStockEntries'])->name('products.update-stock-entries');
    Route::post('products/{product}/transform', [ProductController::class, 'transformToVariants'])->name('products.transform');
    Route::get('stock-entries/{stockEntry}/transfers', [ProductController::class, 'stockEntryTransfers'])->name('stock-entries.transfers');

    Route::post('accounts/transfer', [AccountController::class, 'transfer'])->name('accounts.transfer');
    Route::get('accounts/{account}/transactions', [AccountController::class, 'transactions'])->name('accounts.transactions');
    Route::resource('accounts', AccountController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::get('account-debts/outstanding-all', [AccountDebtController::class, 'allOutstandingDebts'])->name('account-debts.outstanding-all');
    Route::get('account-debts/{account}/outstanding', [AccountDebtController::class, 'outstandingDebtsForAccount'])->name('account-debts.outstanding');
    Route::post('account-debts/borrow', [AccountDebtController::class, 'borrow'])->name('account-debts.borrow');
    Route::post('account-debts/{accountDebt}/repay', [AccountDebtController::class, 'repay'])->name('account-debts.repay');

    Route::post('caisses/{caisse}/close-day', [CaisseController::class, 'closeDay'])->name('caisses.close-day');
    Route::get('caisses/{caisse}/transactions', [CaisseController::class, 'transactions'])->name('caisses.transactions');
    Route::post('caisses/{caisse}/transactions', [CaisseController::class, 'storeTransaction'])->name('caisses.transactions.store');
    Route::delete('caisses/{caisse}/transactions/{transaction}', [CaisseController::class, 'destroyTransaction'])->name('caisses.transactions.destroy');
    Route::post('caisses/transfer', [CaisseController::class, 'transfer'])->name('caisses.transfer');
    Route::post('caisses/sortie-de-caisse', [CaisseController::class, 'sortieDeCaisse'])->name('caisses.sortie-de-caisse');
    Route::post('caisses/entree-de-caisse', [CaisseController::class, 'entreeDeCaisse'])->name('caisses.entree-de-caisse');
    Route::resource('caisses', CaisseController::class)->parameters(['caisses' => 'caisse']);

    // Sector routes
    Route::get('/sectors', [SectorController::class, 'index'])->name('sectors.index');
    Route::post('/sectors', [SectorController::class, 'store'])->name('sectors.store');
    Route::put('/sectors/{sector}', [SectorController::class, 'update'])->name('sectors.update');
    Route::delete('/sectors/{sector}', [SectorController::class, 'destroy'])->name('sectors.destroy');
    Route::post('/sectors/{sector}/customers', [SectorController::class, 'addCustomers'])->name('sectors.add-customers');
    Route::delete('/sectors/{sector}/customers/{customer}', [SectorController::class, 'removeCustomer'])->name('sectors.remove-customer');
    Route::get('/sectors/{sector}/beats', [SectorController::class, 'getBeats'])->name('sectors.beats');
    Route::post('/sectors/{sector}/beats', [SectorController::class, 'createBeat'])->name('sectors.create-beat');
    Route::get('/sectors/{sector}/map-customers', [SectorController::class, 'getCustomersForMap'])->name('sectors.map-customers');
    Route::get('/sectors/{sector}/map', [SectorController::class, 'map'])->name('sectors.map');

    // Car Loads
    Route::get('/car-loads', [CarLoadController::class, 'index'])->name('car-loads.index');
    Route::get('/car-loads/{carLoad}/financials', [CarLoadController::class, 'financials'])->name('car-loads.financials');
    Route::get('/car-loads/{carLoad}', [CarLoadController::class, 'show'])->name('car-loads.show');
    Route::post('/car-loads', [CarLoadController::class, 'store'])->name('car-loads.store');
    Route::put('/car-loads/{carLoad}', [CarLoadController::class, 'update'])->name('car-loads.update');
    Route::delete('/car-loads/{carLoad}', [CarLoadController::class, 'destroy'])->name('car-loads.destroy');

    // Car Load Items
    Route::post('/car-loads/{carLoad}/items', [CarLoadController::class, 'addItems'])->name('car-loads.items.store');
    Route::put('/car-loads/{carLoad}/items/{item}', [CarLoadController::class, 'updateItem'])->name('car-loads.items.update');
    Route::delete('/car-loads/{carLoad}/items/{item}', [CarLoadController::class, 'deleteItem'])->name('car-loads.items.destroy');

    // Car Load Actions
    Route::post('/car-loads/{carLoad}/activate', [CarLoadController::class, 'activate'])->name('car-loads.activate');
    Route::post('/car-loads/{carLoad}/unload', [CarLoadController::class, 'unload'])->name('car-loads.unload');
    Route::post('/car-loads/{carLoad}/create-from-previous', [CarLoadController::class, 'createFromPrevious'])->name('car-loads.create-from-previous');

    // Car Load Inventory Routes
    Route::post('/car-loads/{carLoad}/inventories', [CarLoadController::class, 'createInventory'])
        ->name('car-loads.inventories.store');
    Route::get('/car-loads/{carLoad}/inventories/{inventory}/export-pdf', [CarLoadController::class, 'exportInventoryPdf'])
        ->name('car-loads.inventories.export-pdf');
    Route::post('/car-loads/create-from-inventory/{inventory}', [CarLoadController::class, 'createFromInventory'])
        ->name('car-loads.create-from-inventory');
    Route::post('/car-loads/{carLoad}/inventories/{inventory}/items', [CarLoadController::class, 'addInventoryItems'])
        ->name('car-loads.inventories.items.store');
    Route::put('/car-loads/{carLoad}/inventories/{inventory}/items/{item}', [CarLoadController::class, 'updateInventoryItem'])
        ->name('car-loads.inventories.items.update');
    Route::delete('/car-loads/{carLoad}/inventories/{inventory}/items/{item}', [CarLoadController::class, 'deleteInventoryItem'])
        ->name('car-loads.inventories.items.destroy');
    Route::put('/car-loads/{carLoad}/inventories/{inventory}/close', [CarLoadController::class, 'closeInventory'])
        ->name('car-loads.inventories.close');
    Route::get('/car-loads/{carLoad}/items/export-pdf', [CarLoadController::class, 'exportItemsPdf'])
        ->name('car-loads.items.export-pdf');
    Route::get('/car-loads/{carLoad}/{product}/history', [CarLoadController::class, 'productHistoryInCarLoad'])->name('car-loads.product.history');

    // Car Load Expenses
    Route::post('/car-loads/{carLoad}/expenses', [CarLoadExpenseController::class, 'store'])->name('car-loads.expenses.store');
    Route::delete('/car-loads/{carLoad}/expenses/{expense}', [CarLoadExpenseController::class, 'destroy'])->name('car-loads.expenses.destroy');

});
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/rapport', [AdminController::class, 'rapport'])->name('admin.rapport');
    Route::get('/admin/statistiques', [StatisticsController::class, 'index'])->name('admin.statistiques');
    Route::get('/admin/geo-stats', [GeographicStatsController::class, 'index'])->name('admin.geo-stats');
    Route::get('/admin/users', [AdminController::class, 'rapport'])->name('users.index');
    Route::get('/admin/rh', [HrController::class, 'index'])->name('admin.rh');
    Route::get('/admin/rh/payroll-pdf', [HrController::class, 'generatePayrollPdf'])->name('admin.rh.payroll.pdf');
    Route::post('/admin/rh/penalties', [HrController::class, 'storePenalty'])->name('admin.rh.penalties.store');
    Route::post('/admin/rh/penalties/bulk', [HrController::class, 'storePenaltiesBulkFromInvoices'])->name('admin.rh.penalties.bulk');
    Route::resource('teams', TeamController::class);
    Route::post('teams/{team}/add-commercial', [TeamController::class, 'addCommercial'])->name('teams.add-commercial');
    Route::post('teams/{team}/remove-commercial', [TeamController::class, 'removeCommercial'])->name('teams.remove-commercial');

    Route::get('performances', [PerformanceController::class, 'index'])->name('performances.index');

    Route::get('goals', [GoalController::class, 'index'])->name('goals.index');
    Route::post('goals', [GoalController::class, 'store'])->name('goals.store');
    Route::get('goals/{goal}', [GoalController::class, 'show'])->name('goals.show');
    Route::post('goals/{goal}/attach-child', [GoalController::class, 'attachChild'])->name('goals.attach-child');
    Route::post('goals/{goal}/detach', [GoalController::class, 'detach'])->name('goals.detach');
    Route::delete('goals/{goal}', [GoalController::class, 'destroy'])->name('goals.destroy');
});

require __DIR__.'/auth.php';

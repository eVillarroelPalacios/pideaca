<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\AdminBillingController;
use App\Http\Controllers\Auth\AccountActivationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactInquiryController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryOrderController;
use App\Http\Controllers\DiagnosticoVistasController;
use App\Http\Controllers\EstadosDeLosGruposController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MercadoPagoCheckoutController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OptionController;
use App\Http\Controllers\OrdenesGestionController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderDisputeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PayoutAccountController;
use App\Http\Controllers\ProviderPaymentsController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ProviderDispatchController;
use App\Http\Controllers\ProviderMembershipController;
use App\Http\Controllers\ProviderPromoController;
use App\Http\Controllers\ProviderServiceController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReporteHogarController;
use Illuminate\Http\Request;

// Rutas de Reportes Hogar (Servicios)
Route::get('/reportes-hogar', [ReporteHogarController::class, 'index'])->name('reportes.hogar');
Route::get('/reportes-hogar/pdf', [ReporteHogarController::class, 'pdf'])->name('reportes.hogar.pdf');

// Módulo C - Delivery & Billetera del Repartidor
Route::middleware('auth')->group(function () {
    Route::get('/delivery', function () {
        return view('delivery.panel', ['user' => Auth::user()]);
    })->name('delivery.panel');
    Route::get('/dashboard/repartidor', [DeliveryOrderController::class, 'index'])->name('dashboard.repartidor');
    Route::get('/repartidor', [DeliveryOrderController::class, 'index'])->name('repartidor.index');
    Route::get('/repartidor/reportes', [DeliveryOrderController::class, 'reportes'])->name('repartidor.reportes');

    // Panel de diagnostico en vivo de vistas (solo lectura GET).
    Route::get('/admin/diagnostico-vistas', [DiagnosticoVistasController::class, 'index'])->name('admin.diagnostico');
    Route::get('/admin/diagnostico-vistas/auditar', [DiagnosticoVistasController::class, 'auditar'])->name('admin.diagnostico.auditar');
    // Simulación de flujo transaccional con rollback obligatorio.
    Route::post('/admin/diagnostico-vistas/test-flujo', [DiagnosticoVistasController::class, 'testFlujoSimulado'])->name('admin.diagnostico.test-flujo');
});

Route::get('/api/v1/delivery/orders', [DeliveryOrderController::class, 'availableOrders'])->name('api.delivery.orders');
Route::get('/api/v1/delivery/orders/mine', [DeliveryOrderController::class, 'myOrders'])->name('api.delivery.orders.mine');
Route::patch('/api/driver/vehicle', [DeliveryOrderController::class, 'updateVehicle'])->name('api.driver.vehicle.update');
Route::post('/api/v1/delivery/orders/{order}/take', [DeliveryOrderController::class, 'takeOrder'])->name('api.delivery.orders.take');
Route::post('/api/v1/delivery/orders/{order}/pickup', [DeliveryOrderController::class, 'markPickedUp'])->name('api.delivery.orders.pickup');
Route::post('/api/v1/delivery/orders/{order}/confirm', [DeliveryOrderController::class, 'confirmDelivery'])->name('api.delivery.orders.confirm');
Route::get('/api/v1/delivery/wallet/withdrawals', [DeliveryOrderController::class, 'withdrawals'])->name('api.delivery.wallet.withdrawals');
Route::post('/api/v1/delivery/wallet/withdraw', [DeliveryOrderController::class, 'requestWithdrawal'])->name('api.delivery.wallet.withdraw');

// Despacho cerrado a repartidores de confianza. La autenticacion y la
// pertenencia del comercio se validan dentro del controlador. No hay timer:
// el pedido solo sale al pool general por accion manual del comercio.
Route::get('/api/v1/provider/trusted-drivers', [ProviderDispatchController::class, 'index'])->name('api.provider.trusted-drivers.index');
Route::put('/api/v1/provider/trusted-drivers/settings', [ProviderDispatchController::class, 'updateSettings'])->name('api.provider.trusted-drivers.settings');
Route::post('/api/v1/provider/trusted-drivers', [ProviderDispatchController::class, 'store'])->name('api.provider.trusted-drivers.store');
Route::delete('/api/v1/provider/trusted-drivers/{driver}', [ProviderDispatchController::class, 'destroy'])->name('api.provider.trusted-drivers.destroy');
Route::post('/api/v1/provider/orders/{order}/send-to-pool', [ProviderDispatchController::class, 'sendOrderToPool'])->name('api.provider.orders.send-to-pool');

use App\Http\Controllers\ServiceBookingController;
use App\Http\Controllers\ServiceChatController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\SubGroupController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TypeUserController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UnitOfMeasureController;
use App\Http\Controllers\UserStatusController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VariantController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Raiz del proyecto: es el panel del usuario cuando hay sesion iniciada y la
// landing publica cuando no. Los enlaces del sitio usan siempre esta URL, sin
// el segmento /dashboard.
Route::get('/', [DashboardController::class, 'home'])->name('dashboard');

Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1')->name('password.forgot');
Route::get('/password/reset/{token}', [PasswordResetController::class, 'showForm'])->name('password.reset');
Route::post('/password/reset', [PasswordResetController::class, 'reset'])->name('password.reset.store');

// Activacion de cuenta por correo: mismo esquema que la recuperacion
// (enlace unico de 24 h, reenvio con la misma respuesta siempre).
Route::get('/activar/{token}', [AccountActivationController::class, 'activate'])->name('activation.activate');
Route::post('/registro/reenviar', [AccountActivationController::class, 'resend'])->middleware('throttle:5,1')->name('activation.resend');

Route::get('/registro/tipos', [RegisterController::class, 'types'])->name('registro.tipos');
Route::post('/registro', [RegisterController::class, 'store'])->name('registro.store');

Route::post('/contact-inquiries', [ContactInquiryController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('contact-inquiries.store');

Route::middleware('page:consultas-sugerencias')->group(function () {
    Route::get('/contact-inquiries', [ContactInquiryController::class, 'index'])->name('contact-inquiries.index');
    Route::post('/contact-inquiries/{contactInquiry}/status', [ContactInquiryController::class, 'updateStatus'])->name('contact-inquiries.status');
    Route::get('/contact-inquiries/{contactInquiry}/replies', [ContactInquiryController::class, 'replies'])->name('contact-inquiries.replies');
    Route::post('/contact-inquiries/{contactInquiry}/replies', [ContactInquiryController::class, 'reply'])->name('contact-inquiries.reply');
    // Asistentes (solo Admin): lista, clientes del modal y guardado.
    Route::get('/contact-inquiries-assignees', [ContactInquiryController::class, 'assignees'])->name('contact-inquiries.assignees');
    Route::get('/contact-inquiries-users', [ContactInquiryController::class, 'supportUsers'])->name('contact-inquiries.users');
    Route::post('/contact-inquiries-users/assign-modal', [ContactInquiryController::class, 'assignModal'])->name('contact-inquiries.users.assign-modal');
    Route::get('/contact-inquiries-visitors', [ContactInquiryController::class, 'visitorEmails'])->name('contact-inquiries.visitors');
    Route::post('/contact-inquiries-visitors/assign-modal', [ContactInquiryController::class, 'assignVisitorsModal'])->name('contact-inquiries.visitors.assign-modal');
});

// Campana de notificaciones: cualquier usuario autenticado (sin página
// requerida). Sin tocar middlewares ni rutas existentes.
Route::middleware('auth')->group(function () {
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    // Detalle de un caso para abrirlo directo desde la campana
    // (el permiso vive en el controlador: admin principal, dueño o asignado).
    Route::get('/contact-inquiries/{contactInquiry}/detail', [ContactInquiryController::class, 'show'])->name('contact-inquiries.detail');
});

// Ventana única en modo propio: casos del usuario autenticado (sin página).
// Rutas nuevas, los middlewares y rutas existentes quedan intactos.
Route::get('/contact-inquiries/mine', [ContactInquiryController::class, 'mine'])->name('contact-inquiries.mine');
Route::post('/contact-inquiries/mine', [ContactInquiryController::class, 'storeMine'])->name('contact-inquiries.mine.store');
Route::get('/contact-inquiries/mine/{contactInquiry}/replies', [ContactInquiryController::class, 'mineReplies'])->name('contact-inquiries.mine.replies');
Route::post('/contact-inquiries/mine/{contactInquiry}/replies', [ContactInquiryController::class, 'mineReply'])->name('contact-inquiries.mine.reply');

// Compatibilidad: la vieja URL del panel redirige a la raiz para no romper
// accesos guardados ni favoritos (se conserva la query, ej. ?section=pedidos).
Route::get('/dashboard', function (Request $request) {
    $query = $request->getQueryString();

    return redirect('/'.($query ? '?'.$query : ''), 302);
})->name('dashboard.legacy');

// Camino directo a la pagina unificada del prestador: entra al dashboard
// con la seccion "Ordenes y Gestion" abierta (la permision de la pagina
// se valida dentro del controlador con redirect, porque el middleware
// page: esta pensado para respuestas JSON).
Route::get('/ordenes-gestion', [OrdenesGestionController::class, 'index'])->name('ordenes-gestion.index');
Route::get('/dashboard/ordenes-gestion', [OrdenesGestionController::class, 'index'])->name('dashboard.ordenes-gestion');

// Cada bloque de administracion pide la pagina que lo maneja en el menu, para
// que el permiso de la API y el del menu sean el mismo.
Route::middleware('page:modulos')->group(function () {
    Route::get('/modules', [ModuleController::class, 'index'])->name('modules.index');
    Route::post('/modules', [ModuleController::class, 'store'])->name('modules.store');
    Route::put('/modules/{module}', [ModuleController::class, 'update'])->name('modules.update');
    Route::delete('/modules/{module}', [ModuleController::class, 'destroy'])->name('modules.destroy');
});

Route::middleware('page:estados-usuarios')->group(function () {
    Route::get('/user-statuses', [UserStatusController::class, 'index'])->name('user-statuses.index');
    Route::post('/user-statuses', [UserStatusController::class, 'store'])->name('user-statuses.store');
    Route::put('/user-statuses/{userStatus}', [UserStatusController::class, 'update'])->name('user-statuses.update');
    Route::delete('/user-statuses/{userStatus}', [UserStatusController::class, 'destroy'])->name('user-statuses.destroy');
});

// Estado de los grupos
Route::middleware('page:estados-grupos')->group(function () {
    Route::get('/group-statuses', [EstadosDeLosGruposController::class, 'index'])->name('group-statuses.index');
    Route::post('/group-statuses', [EstadosDeLosGruposController::class, 'store'])->name('group-statuses.store');
    Route::put('/group-statuses/{groupStatus}', [EstadosDeLosGruposController::class, 'update'])->name('group-statuses.update');
    Route::delete('/group-statuses/{groupStatus}', [EstadosDeLosGruposController::class, 'destroy'])->name('group-statuses.destroy');
});

// Unidades de medida (catalogo global del inventario)
Route::middleware('page:unidades-medida')->group(function () {
    Route::get('/units-of-measure', [UnitOfMeasureController::class, 'index'])->name('units-of-measure.index');
    Route::post('/units-of-measure', [UnitOfMeasureController::class, 'store'])->name('units-of-measure.store');
    Route::put('/units-of-measure/{unitOfMeasure}', [UnitOfMeasureController::class, 'update'])->name('units-of-measure.update');
    Route::delete('/units-of-measure/{unitOfMeasure}', [UnitOfMeasureController::class, 'destroy'])->name('units-of-measure.destroy');
});

// Tipo de monedas (catalogo global: una moneda por pais)
Route::middleware('page:tipo-monedas')->group(function () {
    Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');
    Route::post('/currencies', [CurrencyController::class, 'store'])->name('currencies.store');
    Route::put('/currencies/{currency}', [CurrencyController::class, 'update'])->name('currencies.update');
    Route::delete('/currencies/{currency}', [CurrencyController::class, 'destroy'])->name('currencies.destroy');
});

Route::middleware('page:tipo-usuarios')->group(function () {
    Route::get('/type-users', [TypeUserController::class, 'index'])->name('type-users.index');
    Route::post('/type-users', [TypeUserController::class, 'store'])->name('type-users.store');
    Route::put('/type-users/{typeUser}', [TypeUserController::class, 'update'])->name('type-users.update');
    Route::delete('/type-users/{typeUser}', [TypeUserController::class, 'destroy'])->name('type-users.destroy');
    Route::get('/type-users/pages-data', [TypeUserController::class, 'pagesData'])->name('type-users.pages-data');
    Route::put('/type-users/{typeUser}/pages', [TypeUserController::class, 'updatePages'])->name('type-users.pages.update');
    Route::post('/type-users/{typeUser}/pages/bulk', [TypeUserController::class, 'bulkPages'])->name('type-users.pages.bulk');
    Route::post('/type-users/{typeUser}/pages/{page}', [TypeUserController::class, 'attachPage'])->name('type-users.pages.attach');
    Route::delete('/type-users/{typeUser}/pages/{page}', [TypeUserController::class, 'detachPage'])->name('type-users.pages.detach');
});

Route::middleware('page:usuarios')->group(function () {
    Route::get('/admin/users', [UsuarioController::class, 'index'])->name('admin.users.index');
    Route::get('/admin/users/{user}', [UsuarioController::class, 'show'])->name('admin.users.show');
    Route::post('/admin/users', [UsuarioController::class, 'store'])->name('admin.users.store');
    Route::put('/admin/users/{user}', [UsuarioController::class, 'update'])->name('admin.users.update');
    Route::delete('/admin/users/{user}', [UsuarioController::class, 'destroy'])->name('admin.users.destroy');
    Route::put('/admin/users/{user}/provider', [UsuarioController::class, 'updateProvider'])->name('admin.users.provider.update');
    Route::post('/admin/users/{user}/addresses', [UsuarioController::class, 'storeAddress'])->name('admin.users.addresses.store');
    Route::put('/admin/users/{user}/addresses/{address}', [UsuarioController::class, 'updateAddress'])->name('admin.users.addresses.update');
    Route::delete('/admin/users/{user}/addresses/{address}', [UsuarioController::class, 'destroyAddress'])->name('admin.users.addresses.destroy');
    Route::post('/admin/users/{user}/images', [UsuarioController::class, 'storeImage'])->name('admin.users.images.store');
    Route::delete('/admin/users/{user}/images/{image}', [UsuarioController::class, 'destroyImage'])->name('admin.users.images.destroy');
    Route::post('/admin/users/{user}/pages/{page}', [UsuarioController::class, 'attachPage'])->name('admin.users.pages.attach');
    Route::delete('/admin/users/{user}/pages/{page}', [UsuarioController::class, 'detachPage'])->name('admin.users.pages.detach');
    Route::get('/admin/users/{user}/subgroups', [UsuarioController::class, 'subgroups'])->name('admin.users.subgroups.index');
    Route::post('/admin/users/{user}/subgroups/toggle', [UsuarioController::class, 'toggleSubgroup'])->name('admin.users.subgroups.toggle');
    Route::get('/admin/users/{user}/services', [UsuarioController::class, 'services'])->name('admin.users.services.index');
    Route::post('/admin/users/{user}/services', [UsuarioController::class, 'storeService'])->name('admin.users.services.store');
    Route::put('/admin/users/{user}/services/{service}', [UsuarioController::class, 'updateService'])->name('admin.users.services.update');
    Route::delete('/admin/users/{user}/services/{service}', [UsuarioController::class, 'destroyService'])->name('admin.users.services.destroy');
    Route::get('/admin/users/{user}/service-types', [UsuarioController::class, 'serviceTypes'])->name('admin.users.service-types.index');
    Route::post('/admin/users/{user}/service-types/toggle', [UsuarioController::class, 'toggleServiceType'])->name('admin.users.service-types.toggle');

    // Retiros de saldo de repartidores: aprobacion manual del admin.
    Route::get('/admin/withdrawals', [UsuarioController::class, 'pendingWithdrawals'])->name('admin.withdrawals.index');
    Route::get('/admin/users/{user}/withdrawals', [UsuarioController::class, 'withdrawals'])->name('admin.users.withdrawals.index');
    Route::post('/admin/withdrawals/{withdrawal}/approve', [UsuarioController::class, 'approveWithdrawal'])->name('admin.withdrawals.approve');
    Route::post('/admin/withdrawals/{withdrawal}/reject', [UsuarioController::class, 'rejectWithdrawal'])->name('admin.withdrawals.reject');
});

// JS servido por PHP: el hosting sirve los estaticos desde una copia
// desactualizada del docroot, asi se lee siempre del arbol vivo de la app.
Route::get('/js/app.js', function () {
    $path = base_path('public/js/dashboard-app.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, ['Content-Type' => 'application/javascript; charset=utf-8']);
})->name('assets.appjs');

Route::get('/js/dashboard-help.js', function () {
    $path = base_path('public/js/dashboard-help.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, ['Content-Type' => 'application/javascript; charset=utf-8']);
})->name('assets.helpjs');

Route::get('/js/dashboard-notifications.js', function () {
    $path = base_path('public/js/dashboard-notifications.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, ['Content-Type' => 'application/javascript; charset=utf-8']);
})->name('assets.notificationsjs');

// Compartir la ubicacion del prestador (GPS del navegador).
Route::get('/js/provider-gps.js', function () {
    $path = base_path('public/js/provider-gps.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, ['Content-Type' => 'application/javascript; charset=utf-8']);
})->name('assets.providergpsjs');

// Backoffice de dinero - Fase 1 (el controlador verifica Admin).
Route::prefix('admin/billing')->name('admin.billing.')->group(function () {
    Route::get('/fee-rules', [AdminBillingController::class, 'feeRules'])->name('fee-rules.index');
    Route::post('/fee-rules', [AdminBillingController::class, 'storeFeeRule'])->name('fee-rules.store');
    Route::put('/fee-rules/{rule}', [AdminBillingController::class, 'updateFeeRule'])->name('fee-rules.update');
    Route::delete('/fee-rules/{rule}', [AdminBillingController::class, 'destroyFeeRule'])->name('fee-rules.destroy');
    Route::get('/company', [AdminBillingController::class, 'companyMatrix'])->name('company.index');
    Route::put('/company', [AdminBillingController::class, 'updateCompanyMatrix'])->name('company.update');
    Route::get('/deposit-settings', [AdminBillingController::class, 'depositSettings'])->name('deposit-settings.index');
    Route::put('/deposit-settings', [AdminBillingController::class, 'updateDepositSettings'])->name('deposit-settings.update');
    Route::get('/settlements', [AdminBillingController::class, 'settlements'])->name('settlements.index');
    Route::post('/settlements', [AdminBillingController::class, 'createSettlement'])->name('settlements.store');
    Route::post('/settlements/{settlement}/pay', [AdminBillingController::class, 'paySettlement'])->name('settlements.pay');
    Route::post('/settlements/{settlement}/cancel', [AdminBillingController::class, 'cancelSettlement'])->name('settlements.cancel');
    Route::get('/ledger', [AdminBillingController::class, 'ledger'])->name('ledger.index');
    Route::get('/status', [AdminBillingController::class, 'operatingStatus'])->name('status');
    Route::get('/plans', [AdminBillingController::class, 'plans'])->name('plans.index');
    Route::get('/subscriptions', [AdminBillingController::class, 'subscriptions'])->name('subscriptions.index');
    Route::get('/providers/search', [AdminBillingController::class, 'searchProviders'])->name('providers.search');
    Route::post('/plans', [AdminBillingController::class, 'storePlan'])->name('plans.store');
    Route::put('/plans/{plan}', [AdminBillingController::class, 'updatePlan'])->name('plans.update');
    Route::get('/invoices', [AdminBillingController::class, 'invoices'])->name('invoices.index');
    Route::post('/invoices/{invoice}/pay', [AdminBillingController::class, 'payInvoice'])->name('invoices.pay');
    Route::post('/subscribe', [AdminBillingController::class, 'subscribe'])->name('subscribe');
    Route::post('/subscriptions/{subscription}/cancel', [AdminBillingController::class, 'cancelSubscription'])->name('subscriptions.cancel');
    Route::get('/charges', [AdminBillingController::class, 'charges'])->name('charges.index');
    Route::post('/charges', [AdminBillingController::class, 'registerCharge'])->name('charges.store');
    Route::post('/charges/{charge}/verify', [AdminBillingController::class, 'verifyCharge'])->name('charges.verify');
    Route::get('/wallet-types', [AdminBillingController::class, 'walletTypes'])->name('wallet-types.index');
    Route::post('/wallet-types', [AdminBillingController::class, 'storeWalletType'])->name('wallet-types.store');
    Route::put('/wallet-types/{walletType}', [AdminBillingController::class, 'updateWalletType'])->name('wallet-types.update');
    // Liquidaciones a prestadores (cobros MP recaudados por PideAca).
    Route::get('/payouts/summary', [App\Http\Controllers\AdminPayoutController::class, 'summary'])->name('payouts.summary');
    Route::get('/payouts/export', [App\Http\Controllers\AdminPayoutController::class, 'export'])->name('payouts.export');
    Route::post('/payouts/settle', [App\Http\Controllers\AdminPayoutController::class, 'settle'])->name('payouts.settle');
    Route::post('/payouts/{settlement}/sync', [App\Http\Controllers\AdminPayoutController::class, 'sync'])->name('payouts.sync');
});

Route::middleware('page:paginas')->group(function () {
    Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
    Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
    Route::put('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
    Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
});

Route::middleware('page:grupos')->group(function () {
    Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
    Route::post('/groups', [GroupController::class, 'store'])->name('groups.store');
    Route::put('/groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
});

Route::middleware('page:sub-grupos')->group(function () {
    Route::get('/subgroups', [SubGroupController::class, 'index'])->name('subgroups.index');
    Route::post('/subgroups', [SubGroupController::class, 'store'])->name('subgroups.store');
    Route::put('/subgroups/{subgroup}', [SubGroupController::class, 'update'])->name('subgroups.update');
    Route::delete('/subgroups/{subgroup}', [SubGroupController::class, 'destroy'])->name('subgroups.destroy');
});

Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
Route::put('/profile/provider', [ProfileController::class, 'updateProvider'])->name('profile.provider.update');
// Retiros de repartidores del comercio: el titular los aprueba o rechaza.
Route::get('/profile/provider/withdrawals', [ProfileController::class, 'providerWithdrawals'])->name('profile.provider.withdrawals.index');
Route::get('/profile/provider/auto-approve', [ProfileController::class, 'providerAutoApprove'])->name('profile.provider.auto-approve.show');
Route::put('/profile/provider/auto-approve', [ProfileController::class, 'updateProviderAutoApprove'])->name('profile.provider.auto-approve.update');
Route::post('/profile/provider/withdrawals/{withdrawal}/approve', [ProfileController::class, 'approveProviderWithdrawal'])->name('profile.provider.withdrawals.approve');
Route::post('/profile/provider/withdrawals/{withdrawal}/reject', [ProfileController::class, 'rejectProviderWithdrawal'])->name('profile.provider.withdrawals.reject');
Route::get('/profile/services', [ProviderServiceController::class, 'index'])->name('profile.services.index');
Route::post('/profile/services', [ProviderServiceController::class, 'store'])->name('profile.services.store');
Route::put('/profile/services/reorder', [ProviderServiceController::class, 'reorder'])->name('profile.services.reorder');
Route::put('/profile/services/{service}', [ProviderServiceController::class, 'update'])->name('profile.services.update');
Route::delete('/profile/services/{service}', [ProviderServiceController::class, 'destroy'])->name('profile.services.destroy');
Route::post('/profile/images', [ProfileController::class, 'storeImage'])->name('profile.images.store');
Route::delete('/profile/images/{image}', [ProfileController::class, 'destroyImage'])->name('profile.images.destroy');
Route::get('/profile/subgroups', [ProfileController::class, 'getProviderSubgroups'])->name('profile.subgroups.index');
Route::post('/profile/subgroups/toggle', [ProfileController::class, 'toggleProviderSubgroup'])->name('profile.subgroups.toggle');
Route::get('/profile/service-types', [ProfileController::class, 'getServiceTypes'])->middleware('page:ordenes-servicio,ordenes-gestion')->name('profile.service-types.index');
Route::post('/profile/service-types/toggle', [ProfileController::class, 'toggleServiceType'])->middleware('page:ordenes-servicio,ordenes-gestion')->name('profile.service-types.toggle');
Route::get('/profile/address', [ProfileController::class, 'getAddress'])->name('profile.address.index');
Route::put('/profile/address', [ProfileController::class, 'saveAddress'])->name('profile.address.update');
// Billeteras de cobro (Fase 1): CRUD propio + default + activar/desactivar.
Route::get('/profile/payout-accounts', [PayoutAccountController::class, 'index'])->name('profile.payout-accounts.index');
Route::get('/billing/matrix', [PayoutAccountController::class, 'matrix'])->name('billing.matrix');
Route::get('/profile/billing/status', [PayoutAccountController::class, 'status'])->name('profile.billing.status');
Route::get('/profile/payments/mp-dashboard', [ProviderPaymentsController::class, 'mpDashboard'])->name('profile.payments.mp-dashboard');
Route::get('/wallet-types', [PayoutAccountController::class, 'types'])->name('wallet-types.index');
Route::post('/profile/payout-accounts', [PayoutAccountController::class, 'store'])->name('profile.payout-accounts.store');
Route::put('/profile/payout-accounts/{account}', [PayoutAccountController::class, 'update'])->name('profile.payout-accounts.update');
Route::post('/profile/payout-accounts/{account}/default', [PayoutAccountController::class, 'setDefault'])->name('profile.payout-accounts.default');
Route::post('/profile/payout-accounts/{account}/deactivate', [PayoutAccountController::class, 'deactivate'])->name('profile.payout-accounts.deactivate');
Route::post('/profile/payout-accounts/{account}/reactivate', [PayoutAccountController::class, 'reactivate'])->name('profile.payout-accounts.reactivate');
Route::get('/countries', [ProfileController::class, 'getCountries'])->name('countries.index');
Route::get('/regions', [ProfileController::class, 'getRegions'])->name('regions.index');

// Checkout Mercado Pago (Fase 3, cuenta única recaudadora).
Route::middleware('auth')->group(function () {
    Route::post('/checkout/mercadopago/start', [MercadoPagoCheckoutController::class, 'start']);
    // Conexión OAuth del vendedor (split automático).
    Route::get('/billetera/mercadopago/connect', [MercadoPagoCheckoutController::class, 'connect'])->name('checkout.mp.seller-connect');
    Route::get('/billetera/mercadopago/status', [MercadoPagoCheckoutController::class, 'sellerStatus'])->name('checkout.mp.seller-status');
    Route::post('/billetera/mercadopago/disconnect', [MercadoPagoCheckoutController::class, 'disconnect'])->name('checkout.mp.seller-disconnect');
});
Route::get('/billetera/mercadopago/callback', [MercadoPagoCheckoutController::class, 'callback'])->name('checkout.mp.seller-callback');
Route::post('/webhooks/mercadopago', [MercadoPagoCheckoutController::class, 'webhook'])->name('checkout.mp.webhook')->withoutMiddleware([ValidateCsrfToken::class]);
Route::get('/checkout/return', [MercadoPagoCheckoutController::class, 'retorno'])->name('checkout.mp.return');
// Vuelta del pago desde la app movil: pagina puente que devuelve al deep
// link de la app (y si no esta instalada, al sitio web).
Route::get('/movil/pago', [MercadoPagoCheckoutController::class, 'retornoMovil'])->name('checkout.mp.return-movil');

// Modulo A - Fast Delivery
Route::get('/api/providers', [ProviderController::class, 'index'])->name('api.providers.index');
Route::post('/api/providers/{provider}/favorite', [ProviderController::class, 'toggleFavorite'])->name('api.providers.favorite');
Route::get('/api/providers/{provider}/catalog', [CatalogController::class, 'show'])->name('api.providers.catalog');
Route::get('/api/providers/{provider}/orders', [OrderController::class, 'index'])->name('api.providers.orders');
Route::get('/api/orders/mine', [OrderController::class, 'mine'])->name('api.orders.mine');
Route::post('/api/orders', [OrderController::class, 'store'])->name('api.orders.store');
Route::get('/api/orders/quote', [OrderController::class, 'quote'])->name('api.orders.quote');
Route::patch('/api/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('api.orders.status');
Route::get('/api/orders/{order}/driver-location', [OrderController::class, 'driverLocation'])->name('api.orders.driver-location');
Route::get('/api/orders/{order}/payment-status', [OrderController::class, 'paymentStatus'])->name('api.orders.payment-status');
Route::post('/api/orders/{order}/rate', [OrderController::class, 'rateOrder'])->name('api.orders.rate');
// PIN de entrega + disputas "no me llegó" (aditivo, no toca flujos existentes).
Route::post('/api/orders/{order}/disputes', [OrderDisputeController::class, 'store'])->name('api.orders.disputes.store');
Route::post('/api/orders/{order}/delivery-pin/regenerate', [OrderDisputeController::class, 'regeneratePin'])->name('api.orders.delivery-pin.regenerate');
Route::get('/api/admin/disputes', [OrderDisputeController::class, 'index'])->name('api.admin.disputes.index');
Route::post('/api/admin/disputes/{dispute}/resolve', [OrderDisputeController::class, 'resolve'])->name('api.admin.disputes.resolve');
Route::get('/api/me/addresses', [AddressController::class, 'mine'])->name('api.me.addresses');

// Modulo de inventario por comercio
Route::get('/api/v1/provider/inventory', [InventoryController::class, 'index'])->name('api.provider.inventory.index');
Route::put('/api/v1/provider/inventory/settings', [InventoryController::class, 'settings'])->name('api.provider.inventory.settings');
Route::post('/api/v1/provider/inventory/adjust', [InventoryController::class, 'adjust'])->name('api.provider.inventory.adjust');
Route::put('/api/v1/provider/inventory/products/{product}', [InventoryController::class, 'updateProduct'])->name('api.provider.inventory.product.update');
Route::get('/api/v1/provider/inventory/movements', [InventoryController::class, 'movements'])->name('api.provider.inventory.movements');

// Productos del comercio (mi catalogo) con su control de stock
Route::get('/api/v1/provider/products', [ProductController::class, 'index'])->name('api.provider.products.index');
Route::post('/api/v1/provider/products', [ProductController::class, 'store'])->name('api.provider.products.store');
Route::put('/api/v1/provider/products/{product}', [ProductController::class, 'update'])->name('api.provider.products.update');

// Mis promociones del prestador (gestion + exhibicion, Fase A sin dinero).
Route::get('/api/v1/provider/promos', [ProviderPromoController::class, 'index'])->name('api.provider.promos.index');
Route::post('/api/v1/provider/promos', [ProviderPromoController::class, 'store'])->name('api.provider.promos.store');
Route::put('/api/v1/provider/promos/{promo}', [ProviderPromoController::class, 'update'])->name('api.provider.promos.update');
Route::delete('/api/v1/provider/promos/{promo}', [ProviderPromoController::class, 'destroy'])->name('api.provider.promos.destroy');

// Mis pagos del prestador del Hogar (solo lectura: plan, estado y facturas).
Route::get('/api/v1/provider/membership', [ProviderMembershipController::class, 'show'])->name('api.provider.membership.show');

// Variantes (Individual / Grande / Familiar): el precio que paga el cliente
Route::post('/api/v1/provider/products/{product}/variants', [VariantController::class, 'store'])->name('api.provider.variants.store');
Route::put('/api/v1/provider/variants/{variant}', [VariantController::class, 'update'])->name('api.provider.variants.update');
Route::delete('/api/v1/provider/variants/{variant}', [VariantController::class, 'destroy'])->name('api.provider.variants.destroy');

// Agregados / Extras: grupos de opciones y sus opciones con precio extra
Route::post('/api/v1/provider/products/{product}/option-groups', [OptionController::class, 'storeGroup'])->name('api.provider.option-groups.store');
Route::put('/api/v1/provider/option-groups/{group}', [OptionController::class, 'updateGroup'])->name('api.provider.option-groups.update');
Route::delete('/api/v1/provider/option-groups/{group}', [OptionController::class, 'destroyGroup'])->name('api.provider.option-groups.destroy');
Route::post('/api/v1/provider/option-groups/{group}/options', [OptionController::class, 'storeOption'])->name('api.provider.options.store');
Route::put('/api/v1/provider/options/{option}', [OptionController::class, 'updateOption'])->name('api.provider.options.update');
Route::delete('/api/v1/provider/options/{option}', [OptionController::class, 'destroyOption'])->name('api.provider.options.destroy');

// Categorias y unidades de medida del catalogo
Route::post('/api/v1/provider/categories', [CategoryController::class, 'store'])->name('api.provider.categories.store');
Route::put('/api/v1/provider/categories/{category}', [CategoryController::class, 'update'])->name('api.provider.categories.update');
Route::delete('/api/v1/provider/categories/{category}', [CategoryController::class, 'destroy'])->name('api.provider.categories.destroy');
Route::get('/api/v1/provider/units', [UnitController::class, 'index'])->name('api.provider.units.index');

// Suscripciones y compras recurrentes
Route::get('/api/v1/provider/subscription-plans', [SubscriptionController::class, 'indexPlans'])->name('api.provider.subscription-plans.index');
Route::post('/api/v1/provider/subscription-plans', [SubscriptionController::class, 'storePlan'])->name('api.provider.subscription-plans.store');
Route::get('/api/v1/public/providers/{provider}/subscription-plans', [SubscriptionController::class, 'publicPlans'])->name('api.public.providers.subscription-plans.index');
Route::post('/api/v1/customer/subscriptions', [SubscriptionController::class, 'store'])->name('api.customer.subscriptions.store');
Route::get('/api/v1/customer/subscriptions', [SubscriptionController::class, 'index'])->name('api.customer.subscriptions.index');
Route::put('/api/v1/customer/subscriptions/{subscription}/status', [SubscriptionController::class, 'updateStatus'])->name('api.customer.subscriptions.status');
Route::put('/api/v1/customer/subscriptions/{subscription}/items', [SubscriptionController::class, 'updateItems'])->name('api.customer.subscriptions.items.update');
Route::get('/api/v1/provider/subscriptions/revenue', [SubscriptionController::class, 'revenue'])->name('api.provider.subscriptions.revenue');
Route::put('/api/v1/provider/subscription-payments/{payment}', [SubscriptionController::class, 'updatePayment'])->name('api.provider.subscription-payments.update');

// Motor de retencion automatica (reglas de recuperacion de clientes).
Route::get('/api/v1/provider/marketing/rules', [MarketingController::class, 'index'])->name('api.provider.marketing.rules.index');
Route::put('/api/v1/provider/marketing/rules', [MarketingController::class, 'update'])->name('api.provider.marketing.rules.update');

// Costos de receta y salud financiera del comercio.
Route::get('/api/v1/provider/supplies', [RecipeController::class, 'indexSupplies'])->name('api.provider.supplies.index');
Route::post('/api/v1/provider/supplies', [RecipeController::class, 'storeSupply'])->name('api.provider.supplies.store');
Route::delete('/api/v1/provider/supplies/{supply}', [RecipeController::class, 'destroySupply'])->name('api.provider.supplies.destroy');
Route::get('/api/v1/provider/financial-health', [RecipeController::class, 'financialHealth'])->name('api.provider.financial-health.index');
Route::get('/api/v1/provider/products/{product}/recipe', [RecipeController::class, 'showRecipe'])->name('api.provider.products.recipe.show');
Route::post('/api/v1/provider/products/{product}/recipe', [RecipeController::class, 'storeRecipe'])->name('api.provider.products.recipe.store');

// Reportes del negocio: Prestador (Merchant) y Cliente (Customer).
// La autenticacion y el rol se resuelven dentro del controlador, igual que
// el resto de los endpoints /api/v1 de este modulo.
Route::middleware('page:reportes')->group(function () {
    Route::get('/api/v1/provider/reports/margins', [ReportController::class, 'getMarginAndRecipeCost'])->name('api.provider.reports.margins');
    Route::get('/api/v1/provider/reports/mrr', [ReportController::class, 'getMRRAndSubscriptions'])->name('api.provider.reports.mrr');
    Route::get('/api/v1/provider/reports/commission-savings', [ReportController::class, 'getCommissionSavings'])->name('api.provider.reports.commission-savings');
    Route::get('/api/v1/provider/reports/ltv-risk', [ReportController::class, 'getLTVAndAtRiskCustomers'])->name('api.provider.reports.ltv-risk');
    Route::get('/api/v1/provider/reports/campaigns', [ReportController::class, 'getCampaignPerformance'])->name('api.provider.reports.campaigns');
    Route::get('/api/v1/provider/reports/demand-heatmap', [ReportController::class, 'getDemandHeatmap'])->name('api.provider.reports.demand-heatmap');
    Route::get('/api/v1/provider/reports/stock-forecast', [ReportController::class, 'getSubscriptionStockForecast'])->name('api.provider.reports.stock-forecast');
    Route::get('/api/v1/customer/reports/savings', [ReportController::class, 'getCustomerSavings'])->name('api.customer.reports.savings');
    Route::get('/api/v1/customer/reports/subscriptions', [ReportController::class, 'getActiveSubscriptions'])->name('api.customer.reports.subscriptions');
    Route::get('/api/v1/customer/reports/order-history', [ReportController::class, 'getOrderHistoryAndReorder'])->name('api.customer.reports.order-history');
    Route::get('/api/v1/customer/reports/nutritional', [ReportController::class, 'getNutritionalSummary'])->name('api.customer.reports.nutritional');
});

// Modulo B - solicitud de servicios (pagina "solicitar-servicio" del Cliente).
// El acceso a la API sigue la misma pagina que arma el menu del dashboard.
Route::middleware('page:solicitar-servicio')->group(function () {
    Route::get('/api/v1/service-subgroups', [ServiceBookingController::class, 'getServiceSubgroups'])->name('api.service-subgroups');
    Route::get('/api/v1/service-providers', [ServiceBookingController::class, 'getServiceProviders'])->name('api.service-providers');
    Route::post('/api/v1/customer/service-orders/emergency', [ServiceOrderController::class, 'requestEmergencyService'])->name('api.customer.service-orders.emergency');
    // Seguimiento en vivo de la urgencia recien enviada (polling de estado).
    Route::get('/api/v1/customer/service-orders/{serviceOrder}', [ServiceOrderController::class, 'showForCustomer'])->name('api.customer.service-orders.show');
    Route::post('/api/v1/customer/service-orders/scheduled', [ServiceBookingController::class, 'bookScheduledService'])->name('api.customer.service-orders.scheduled');
    Route::post('/api/v1/customer/service-orders/quote', [ServiceBookingController::class, 'requestQuote'])->name('api.customer.service-orders.quote');
});

// Modulo B - flujo de urgencias 24/7 (seguimiento y cierre del trabajo).
// La autenticacion y el rol (cliente / prestador) se resuelven dentro del
// controlador, igual que el resto de los endpoints /api/v1 de este proyecto.
Route::post('/api/v1/provider/service-orders/{serviceOrder}/accept', [ServiceOrderController::class, 'acceptEmergencyRequest'])->name('api.provider.service-orders.accept');
Route::post('/api/v1/provider/service-orders/{serviceOrder}/dispatch', [ServiceOrderController::class, 'dispatchService'])->name('api.provider.service-orders.dispatch');
// El prestador comparte su ubicacion en vivo mientras tiene un trabajo en camino.
Route::post('/api/v1/provider/service-orders/{serviceOrder}/gps', [ServiceOrderController::class, 'reportGps'])->name('api.provider.service-orders.gps');
Route::post('/api/v1/provider/service-orders/{serviceOrder}/onsite-estimate', [ServiceOrderController::class, 'addOnsiteEstimate'])->name('api.provider.service-orders.onsite-estimate');
// Detalle operativo de una orden (contacto, ubicacion, adjuntos, timeline).
// Se deja fuera del grupo con middleware de pagina porque lo usan tanto
// "Ordenes de Servicio" como "Gestionar Solicitudes".
Route::get('/api/v1/provider/service-orders/{serviceOrder}', [ServiceOrderController::class, 'showForProvider'])->name('api.provider.service-orders.show');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/approve-onsite-estimate', [ServiceOrderController::class, 'approveOnsiteEstimate'])->name('api.customer.service-orders.approve-onsite-estimate');

// Modulo B - citas programadas y presupuestos a medida.
Route::post('/api/v1/provider/service-orders/{serviceOrder}/quote-proposal', [ServiceBookingController::class, 'submitQuoteProposal'])->name('api.provider.service-orders.quote-proposal');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/accept-quote', [ServiceBookingController::class, 'acceptQuoteProposal'])->name('api.customer.service-orders.accept-quote');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/reject-quote', [ServiceBookingController::class, 'rejectQuote'])->name('api.customer.service-orders.reject-quote');

// Modulo B - cancelacion de orden por parte del cliente.
Route::post('/api/v1/customer/service-orders/{serviceOrder}/cancel', [ServiceOrderController::class, 'cancelService'])->name('api.customer.service-orders.cancel');

// Modulo B - cierre de trabajo, liberacion de escrow y calificaciones.
// El rol (merchant / customer) se valida dentro del controlador, igual que
// el resto de los endpoints /api/v1 del modulo.
Route::post('/api/v1/provider/service-orders/{serviceOrder}/complete', [ServiceOrderController::class, 'completeService'])->name('api.provider.service-orders.complete');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/confirm-release', [ServiceOrderController::class, 'confirmAndReleasePayment'])->name('api.customer.service-orders.confirm-release');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/rate', [ServiceOrderController::class, 'rateService'])->name('api.customer.service-orders.rate');
Route::post('/api/v1/provider/service-orders/{serviceOrder}/rate', [ServiceOrderController::class, 'rateService'])->name('api.provider.service-orders.rate');

// Modulo B - seguimiento en vivo y chat del trabajo. El cliente ve donde
// viene el prestador y ambos pueden escribirse; el rol se valida dentro del
// controlador (solo el cliente y el prestador de esa orden).
Route::get('/api/v1/customer/service-orders/{serviceOrder}/provider-location', [ServiceOrderController::class, 'providerLocation'])->name('api.customer.service-orders.provider-location');
Route::get('/api/v1/customer/service-orders/{serviceOrder}/messages', [ServiceChatController::class, 'index'])->name('api.customer.service-orders.messages.index');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/messages', [ServiceChatController::class, 'store'])->name('api.customer.service-orders.messages.store');
Route::post('/api/v1/customer/service-orders/{serviceOrder}/messages/read', [ServiceChatController::class, 'read'])->name('api.customer.service-orders.messages.read');
Route::get('/api/v1/provider/service-orders/{serviceOrder}/messages', [ServiceChatController::class, 'index'])->name('api.provider.service-orders.messages.index');
Route::post('/api/v1/provider/service-orders/{serviceOrder}/messages', [ServiceChatController::class, 'store'])->name('api.provider.service-orders.messages.store');
Route::post('/api/v1/provider/service-orders/{serviceOrder}/messages/read', [ServiceChatController::class, 'read'])->name('api.provider.service-orders.messages.read');

// Modulo B - el prestador consulta sus ordenes de servicio (pagina
// "Ordenes de Servicio"). El acceso sigue la pagina que arma el menu.
Route::middleware('page:ordenes-servicio')->group(function () {
    Route::get('/api/v1/provider/service-orders', [ServiceOrderController::class, 'indexForProvider'])->name('api.provider.service-orders.index');
});

// Feed unificado del panel "Ordenes y Gestion": servicios + pedidos del
// comercio en una sola respuesta (tabs, busqueda y filtros rapidos).
Route::get('/api/v1/provider/ordenes-gestion', [OrdenesGestionController::class, 'data'])
    ->middleware('page:ordenes-gestion')
    ->name('api.provider.ordenes-gestion');

// Modulo B - el cliente consulta sus propias ordenes de servicio (pagina
// "Mis Servicios"). El acceso sigue la pagina que arma el menu.
Route::middleware('page:mis-servicios')->group(function () {
    Route::get('/api/v1/customer/service-orders', [ServiceOrderController::class, 'indexForCustomer'])->name('api.customer.service-orders.index');
});

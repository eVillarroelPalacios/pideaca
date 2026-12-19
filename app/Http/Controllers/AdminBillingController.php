<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Charge;
use App\Models\FeeRule;
use App\Models\LedgerEntry;
use App\Models\MembershipInvoice;
use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Models\Settlement;
use App\Models\User;
use App\Services\BillingService;
use App\Services\MembershipService;
use App\Support\OperatingGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Backoffice de dinero - Fase 1 (solo Admin).
 *
 * Comisiones, matriz PideAca, liquidaciones manuales, libro y
 * suscripciones Hogar. Todo responde JSON para el panel web.
 */
class AdminBillingController extends Controller
{
    private function deny()
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        return null;
    }

    // ---------- Reglas de comisión ----------

    public function feeRules()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => FeeRule::orderBy('module')->orderBy('id')->get()->all(),
        ]);
    }

    public function storeFeeRule(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'module' => ['required', 'string', 'in:mercado,hogar'],
            'country' => ['nullable', 'string', 'size:2'],
            'currency' => ['nullable', 'string', 'size:3'],
            'percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'fixed_fee' => ['nullable', 'numeric', 'min:0'],
            'min_fee' => ['nullable', 'numeric', 'min:0'],
            'active' => ['nullable', 'boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);

        $rule = FeeRule::create([
            'module' => $data['module'],
            'country' => isset($data['country']) && $data['country'] !== '' ? strtoupper($data['country']) : null,
            'currency' => isset($data['currency']) && $data['currency'] !== '' ? strtoupper($data['currency']) : null,
            'percent' => $data['percent'],
            'fixed_fee' => $data['fixed_fee'] ?? 0,
            'min_fee' => $data['min_fee'] ?? 0,
            'active' => (bool) ($data['active'] ?? true),
            'valid_from' => $data['valid_from'] ?? null,
            'valid_to' => $data['valid_to'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Regla creada correctamente.',
            'rule' => $rule,
        ], 201);
    }

    public function updateFeeRule(Request $request, FeeRule $rule)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'fixed_fee' => ['sometimes', 'numeric', 'min:0'],
            'min_fee' => ['sometimes', 'numeric', 'min:0'],
            'active' => ['sometimes', 'boolean'],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
        ]);

        if (array_key_exists('country', $data)) {
            $data['country'] = $data['country'] !== null && $data['country'] !== '' ? strtoupper($data['country']) : null;
        }

        if (array_key_exists('currency', $data)) {
            $data['currency'] = $data['currency'] !== null && $data['currency'] !== '' ? strtoupper($data['currency']) : null;
        }

        $rule->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Regla actualizada. Rige para cobros nuevos.',
            'rule' => $rule->fresh(),
        ]);
    }

    public function destroyFeeRule(FeeRule $rule)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        // Los cobros ya hechos conservan sus montos; solo se suelta la
        // referencia a la regla para no dejar punteros colgados.
        Charge::where('fee_rule_id', $rule->id)->update(['fee_rule_id' => null]);
        $rule->delete();

        return response()->json([
            'success' => true,
            'message' => 'Regla eliminada. No afecta cobros ya hechos.',
        ]);
    }

    // ---------- Matriz PideAca ----------

    /**
     * Configuracion de la sena de servicios (porcentaje que se le cobra al
     * cliente cuando aprueba el presupuesto de un trabajo).
     */
    public function depositSettings()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'percent' => \App\Support\DepositSettings::percent(),
            ],
        ]);
    }

    public function updateDepositSettings(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        \App\Support\DepositSettings::savePercent((float) $data['percent']);

        return response()->json([
            'success' => true,
            'message' => 'Porcentaje de seña actualizado.',
            'data' => [
                'percent' => \App\Support\DepositSettings::percent(),
            ],
        ]);
    }

    public function companyMatrix()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => CompanySetting::orderBy('key')->pluck('value', 'key'),
        ]);
    }

    public function updateCompanyMatrix(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:500'],
        ]);

        foreach ($data['settings'] as $key => $value) {
            CompanySetting::set($key, $value !== '' ? $value : null);
        }

        return response()->json([
            'success' => true,
            'message' => 'Datos de la cuenta matriz actualizados.',
            'data' => CompanySetting::orderBy('key')->pluck('value', 'key'),
        ]);
    }

    // ---------- Liquidaciones ----------

    public function settlements(Request $request, BillingService $billing)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $query = Settlement::with('user:id,name,email')->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(100)->get(),
        ]);
    }

    public function createSettlement(Request $request, BillingService $billing)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'currency' => ['nullable', 'string', 'size:3'],
            'charge_ids' => ['required', 'array', 'min:1'],
            'charge_ids.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = User::findOrFail((int) $data['user_id']);

        try {
            $settlement = $billing->createSettlement(
                $user,
                strtoupper($data['currency'] ?? 'ARS'),
                array_map('intval', $data['charge_ids']),
                Auth::user(),
                $data['notes'] ?? null
            );
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
                'errors' => $e->validator->errors()->toArray(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Liquidación creada.',
            'settlement' => $settlement->load('items', 'user:id,name,email'),
        ], 201);
    }

    public function paySettlement(Request $request, Settlement $settlement, BillingService $billing)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
        ], [
            'reference.required' => 'Ingresá el comprobante de la transferencia.',
        ]);

        try {
            $settlement = $billing->paySettlement($settlement, $data['reference'], Auth::user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Liquidación pagada.',
            'settlement' => $settlement->load('items', 'user:id,name,email'),
        ]);
    }

    public function cancelSettlement(Settlement $settlement, BillingService $billing)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'message' => 'Liquidación cancelada.',
            'settlement' => $billing->cancelSettlement($settlement)->load('items'),
        ]);
    }

    public function ledger(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $query = LedgerEntry::with('user:id,name,email')->orderByDesc('id');

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('currency')) {
            $query->where('currency', strtoupper($request->input('currency')));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(200)->get(),
        ]);
    }

    public function operatingStatus(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $user = $request->filled('user_id')
            ? User::with(['status', 'typeUser', 'membershipSubscription'])->findOrFail((int) $request->input('user_id'))
            : Auth::user()->load(['status', 'typeUser', 'membershipSubscription']);

        return response()->json([
            'success' => true,
            'data' => OperatingGate::status($user, strtoupper($request->input('currency', 'ARS'))),
        ]);
    }

    // ---------- Tipos de billetera por país ----------

    public function walletTypes()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => \App\Models\WalletType::orderBy('country')->orderBy('id')->get()->all(),
        ]);
    }

    public function storeWalletType(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:100'],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['string', 'max:30'],
            'active' => ['nullable', 'boolean'],
        ]);

        $exists = \App\Models\WalletType::where('country', strtoupper($data['country']))
            ->where('code', strtolower(trim((string) $data['code'])))
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Ya existe ese tipo para el país.',
            ], 422);
        }

        $type = \App\Models\WalletType::create([
            'country' => strtoupper($data['country']),
            'code' => strtolower(trim((string) $data['code'])),
            'name' => trim($data['name']),
            'fields' => $data['fields'] ?? [],
            'active' => (bool) ($data['active'] ?? true),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tipo de billetera creado.',
            'wallet_type' => $type,
        ], 201);
    }

    public function updateWalletType(Request $request, \App\Models\WalletType $walletType)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'fields' => ['sometimes', 'nullable', 'array'],
            'fields.*' => ['string', 'max:30'],
            'active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        $walletType->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Tipo de billetera actualizado.',
            'wallet_type' => $walletType->fresh(),
        ]);
    }

    // ---------- Cobros manuales ----------

    public function charges(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $query = \App\Models\Charge::with('creator:id,name')->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('module')) {
            $query->where('module', $request->input('module'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(200)->get(),
        ]);
    }

    public function registerCharge(Request $request, BillingService $billing)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'module' => ['required', 'string', 'in:mercado,hogar'],
            'order_type' => ['required', 'string', 'in:order,service_order'],
            'order_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['required', 'string', 'in:transferencia,efectivo'],
            'reference' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        try {
            $charge = $billing->registerManualCharge(
                $data['module'],
                $data['order_type'],
                (int) $data['order_id'],
                (float) $data['amount'],
                $data['method'],
                $data['reference'] ?? null,
                strtoupper($data['currency'] ?? 'ARS'),
                Auth::user()
            );
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
                'errors' => $e->validator->errors()->toArray(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cobro registrado.',
            'charge' => $charge,
        ], 201);
    }

    public function verifyCharge(\App\Models\Charge $charge, BillingService $billing)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        try {
            $charge = $billing->verifyTransferCharge($charge, Auth::user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cobro verificado.',
            'charge' => $charge,
        ]);
    }

    // ---------- Planes y suscripciones Hogar ----------

    public function plans()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => \App\Models\MembershipPlan::orderBy('id')->get()->all(),
        ]);
    }

    /**
     * Prestadores suscriptos a planes Hogar (para la lista de
     * "Suscribir prestador"). Filtros opcionales por plan y estado.
     */
    public function subscriptions(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', 'exists:membership_plans,id'],
            'status' => ['nullable', 'string', 'in:active,cancelled'],
            'country' => ['nullable', 'string', 'in:AR,ES'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $query = MembershipSubscription::with([
            'user:id,name,email',
            'plan:id,name,price,currency',
        ])->orderByDesc('id');

        if (! empty($data['plan_id'])) {
            $query->where('membership_plan_id', (int) $data['plan_id']);
        }

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (! empty($data['country'])) {
            $query->whereHas('user.primaryAddress.country', fn ($c) => $c->where('iso_code', $data['country']));
        }

        if (! empty($data['user_id'])) {
            $query->where('user_id', (int) $data['user_id']);
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(200)->get(),
        ]);
    }

    /**
     * Buscador de prestadores del Hogar para el autocomplete de
     * "Suscribir prestador". Solo Admin, liviano (top 8) y filtrado por
     * nombre, email o telefono + pais (AR/ES segun la direccion
     * principal). Sin DNI/foto: esos datos no existen.
     */
    public function searchProviders(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'in:AR,ES'],
        ]);

        $q = trim((string) ($data['q'] ?? ''));
        $country = strtoupper((string) ($data['country'] ?? 'AR'));

        if (mb_strlen($q) < 2) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $like = '%'.$q.'%';

        $users = User::query()
            ->whereHas('typeUser', fn ($t) => $t->where('description', 'Prestador'))
            // Solo Hogar: tiene al menos un rubro y ninguno es del grupo
            // Comercio (misma regla que ProviderCommerce::isComercio,
            // invertida). Vale "Hogar", "Servicios del Hogar..." o cualquier
            // otro grupo no-comercio.
            ->whereHas('provider.subgroups')
            ->whereDoesntHave('provider.subgroups.group', fn ($g) => $g->whereRaw('LOWER(description) LIKE ?', ['comercio%']))
            ->whereHas('primaryAddress.country', fn ($c) => $c->where('iso_code', $country))
            // Un solo plan vigente: si ya tiene suscripcion activa no aparece
            // para suscribir (el cambio de plan es dar de baja + suscribir).
            ->whereDoesntHave('membershipSubscription', fn ($s) => $s->where('status', \App\Models\MembershipSubscription::STATUS_ACTIVE))
            ->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->with(['provider:id,user_id,business_name', 'provider.subgroups.group', 'primaryAddress.country:id,iso_code'])
            ->orderBy('name')
            ->limit(8)
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'business_name' => $u->provider->business_name ?? null,
                'country' => $u->primaryAddress?->country?->iso_code,
                'rubros' => $u->provider
                    ? $u->provider->subgroups->map(fn ($s) => $s->description)->filter()->take(2)->values()->all()
                    : [],
            ])
            ->values()
            ->all();

        return response()->json(['success' => true, 'data' => $users]);
    }

    public function storePlan(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'currency' => ['nullable', 'string', 'in:ARS,EUR'],
            'price' => ['required', 'numeric', 'min:0'],
            'billing_days' => ['nullable', 'integer', 'min:1'],
            'grace_days' => ['nullable', 'integer', 'min:1'],
            'active' => ['nullable', 'boolean'],
        ]);

        $plan = \App\Models\MembershipPlan::create([
            'name' => trim($data['name']),
            'module' => 'hogar',
            'currency' => strtoupper($data['currency'] ?? 'ARS'),
            'price' => $data['price'],
            'billing_days' => (int) ($data['billing_days'] ?? 30),
            'grace_days' => (int) ($data['grace_days'] ?? 15),
            'active' => (bool) ($data['active'] ?? true),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Plan creado correctamente.',
            'plan' => $plan,
        ], 201);
    }

    public function updatePlan(Request $request, \App\Models\MembershipPlan $plan)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'currency' => ['sometimes', 'string', 'in:ARS,EUR'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'billing_days' => ['sometimes', 'integer', 'min:1'],
            'grace_days' => ['sometimes', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }

        $plan->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Plan actualizado. Rige para facturas futuras.',
            'plan' => $plan->fresh(),
        ]);
    }

    public function invoices(Request $request)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $query = MembershipInvoice::with('user:id,name,email')->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(200)->get(),
        ]);
    }

    public function payInvoice(Request $request, MembershipInvoice $invoice, MembershipService $membership)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Factura marcada como pagada.',
            'invoice' => $membership->payInvoice($invoice, $data['reference'] ?? null)->load('user:id,name,email'),
        ]);
    }

    public function subscribe(Request $request, MembershipService $membership)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'plan_id' => ['required', 'integer', 'exists:membership_plans,id'],
        ]);

        try {
            $invoice = $membership->subscribe(
                User::findOrFail((int) $data['user_id']),
                \App\Models\MembershipPlan::findOrFail((int) $data['plan_id'])
            );
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Suscripción creada con su primera factura.',
            'invoice' => $invoice->load('user:id,name,email'),
        ], 201);
    }

    public function cancelSubscription(MembershipSubscription $subscription, MembershipService $membership)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'message' => 'Suscripción dada de baja. No se facturarán más períodos.',
            'subscription' => $membership->cancelSubscription($subscription),
        ]);
    }
}

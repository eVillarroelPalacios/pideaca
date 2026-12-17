<?php

namespace App\Http\Controllers;

use App\Models\Charge;
use App\Models\MpSellerAccount;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Panel "Mis Pagos": control de cobros por Mercado Pago del prestador.
 *
 * Solo lectura sobre la tabla charges existente (sin migraciones):
 * Hogar = cobros de service_orders del prestador; Comercio = cobros de
 * orders del comercio. La membresía sigue en su endpoint de siempre.
 */
class ProviderPaymentsController extends Controller
{
    public function mpDashboard(Request $request): JsonResponse
    {
        // Web (sesión) y app móvil (Sanctum): el usuario viene del guard
        // que resolvió la ruta; Auth::user() es el fallback web.
        $user = $request->user() ?? Auth::user();

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        // Backoffice: el admin puede ver el global con scope=all
        // (los prestadores normales ignoran el parámetro).
        if (method_exists($user, 'isAdmin') && $user->isAdmin() && $request->query('scope') === 'all') {
            return $this->adminDashboard($request);
        }

        $provider = $this->resolveAccountProvider($user);

        if (! $provider) {
            return response()->json([
                'success' => true,
                'sectors' => ['hogar' => false, 'comercio' => false],
                'mp_connected' => false,
                'kpis' => $this->emptyKpis(),
                'transactions' => [],
            ]);
        }

        $sectorFilter = (string) $request->query('sector', 'all');
        $statusFilter = (string) $request->query('status', 'all');
        $days = (int) $request->query('days', 30);
        $q = trim((string) $request->query('q', ''));

        if (! in_array($sectorFilter, ['all', 'hogar', 'mercado'], true)) {
            $sectorFilter = 'all';
        }
        if (! in_array($statusFilter, ['all', 'verified', 'pending_verification'], true)) {
            $statusFilter = 'all';
        }
        if ($days < 0 || $days > 365) {
            $days = 30;
        }

        $from = $days > 0 ? now()->startOfDay()->subDays($days - 1) : null;
        $statuses = $statusFilter === 'all'
            ? [Charge::STATUS_VERIFIED, Charge::STATUS_PENDING]
            : [$statusFilter];

        $hogar = Charge::query()
            ->select('charges.*')
            ->join('service_orders as so', 'so.id', '=', 'charges.order_id')
            ->where('charges.module', 'hogar')
            ->where('charges.order_type', 'service_order')
            ->where('charges.method', Charge::METHOD_MERCADOPAGO)
            ->where('so.merchant_id', $provider->id)
            ->whereIn('charges.status', $statuses)
            ->when($from, fn ($query) => $query->where('charges.created_at', '>=', $from))
            ->get()
            ->map(fn ($c) => $this->rowArray($c, 'hogar'));

        $mercado = Charge::query()
            ->select('charges.*')
            ->join('orders as o', 'o.id', '=', 'charges.order_id')
            ->where('charges.module', 'mercado')
            ->where('charges.order_type', 'order')
            ->where('charges.method', Charge::METHOD_MERCADOPAGO)
            ->where('o.provider_id', $provider->id)
            ->whereIn('charges.status', $statuses)
            ->when($from, fn ($query) => $query->where('charges.created_at', '>=', $from))
            ->get()
            ->map(fn ($c) => $this->rowArray($c, 'comercio'));

        // Colecciones base: merge() de Eloquent espera modelos (getKey).
        $all = collect($hogar->all())->merge(collect($mercado->all()));

        // Etiquetas servicio/cliente para el buscador y la tabla.
        $all = $this->attachLabels($all, $provider);

        // Búsqueda por ID de operación MP, cliente o servicio (sin acentos).
        if ($q !== '') {
            $qn = $this->normalizeSearch($q);
            $all = $all->filter(function ($row) use ($qn) {
                return str_contains($this->normalizeSearch((string) ($row['mp_id'] ?? '')), $qn)
                    || str_contains($this->normalizeSearch((string) ($row['label'] ?? '')), $qn)
                    || (string) $row['id'] === $qn;
            })->values();
        }

        // KPIs: sobre verificados, sin aplicar el filtro de sector
        // (el desglose por sector siempre se muestra completo).
        $verified = $all->where('status', Charge::STATUS_VERIFIED);
        $totalHogar = (float) $verified->where('sector', 'hogar')->sum('amount');
        $totalComercio = (float) $verified->where('sector', 'comercio')->sum('amount');
        $countHogar = $verified->where('sector', 'hogar')->count();
        $countComercio = $verified->where('sector', 'comercio')->count();
        $total = (float) $verified->sum('amount');
        $count = $verified->count();

        $kpis = [
            'total' => $total,
            'total_hogar' => $totalHogar,
            'total_comercio' => $totalComercio,
            'count' => $count,
            'count_hogar' => $countHogar,
            'count_comercio' => $countComercio,
            'avg' => $count > 0 ? $total / $count : 0.0,
            'avg_hogar' => $countHogar > 0 ? $totalHogar / $countHogar : 0.0,
            'avg_comercio' => $countComercio > 0 ? $totalComercio / $countComercio : 0.0,
            'net' => (float) $verified->sum('net'),
        ];

        $list = $all
            ->when($sectorFilter !== 'all', fn ($rows) => $rows->where('sector', $sectorFilter === 'hogar' ? 'hogar' : 'comercio'))
            ->sortByDesc('date')
            ->take(500)
            ->values();

        $modules = $provider->subgroups->map(function ($s) {
            return mb_strtoupper(trim((string) ($s->group?->module?->description ?? '')));
        })->filter()->unique()->values();

        return response()->json([
            'success' => true,
            'sectors' => [
                'hogar' => $modules->contains(fn ($m) => str_contains($m, 'HOGAR')),
                'comercio' => $modules->contains(fn ($m) => str_contains($m, 'MERCADO')),
            ],
            'mp_connected' => MpSellerAccount::where('user_id', $provider->user_id)->exists(),
            'kpis' => $kpis,
            'transactions' => $list,
        ]);
    }

    private function normalizeSearch(string $value): string
    {
        return strtr(mb_strtolower(trim($value)), [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);
    }

    private function emptyKpis(): array
    {
        return [
            'total' => 0.0,
            'total_hogar' => 0.0,
            'total_comercio' => 0.0,
            'count' => 0,
            'count_hogar' => 0,
            'count_comercio' => 0,
            'avg' => 0.0,
            'avg_hogar' => 0.0,
            'avg_comercio' => 0.0,
            'net' => 0.0,
            'fees' => 0.0,
            'fees_hogar' => 0.0,
            'fees_comercio' => 0.0,
        ];
    }

    /**
     * Vista global del administrador (Dinero → Cobros): el mismo panel
     * pero con todas las transacciones, KPIs de plataforma (incluidas
     * comisiones retenidas) y filtro opcional por prestador.
     */
    private function adminDashboard(Request $request): JsonResponse
    {
        $sectorFilter = (string) $request->query('sector', 'all');
        $statusFilter = (string) $request->query('status', 'all');
        $days = (int) $request->query('days', 30);
        $q = trim((string) $request->query('q', ''));
        $providerId = (int) $request->query('provider_id', 0);

        if (! in_array($sectorFilter, ['all', 'hogar', 'mercado'], true)) {
            $sectorFilter = 'all';
        }
        if (! in_array($statusFilter, ['all', 'verified', 'pending_verification'], true)) {
            $statusFilter = 'all';
        }
        if ($days < 0 || $days > 365) {
            $days = 30;
        }

        $from = $days > 0 ? now()->startOfDay()->subDays($days - 1) : null;
        $statuses = $statusFilter === 'all'
            ? [Charge::STATUS_VERIFIED, Charge::STATUS_PENDING]
            : [$statusFilter];

        $hogarQuery = Charge::query()
            ->select('charges.*')
            ->join('service_orders as so', 'so.id', '=', 'charges.order_id')
            ->where('charges.module', 'hogar')
            ->where('charges.order_type', 'service_order')
            ->where('charges.method', Charge::METHOD_MERCADOPAGO)
            ->whereIn('charges.status', $statuses)
            ->when($from, fn ($query) => $query->where('charges.created_at', '>=', $from))
            ->when($providerId > 0, fn ($query) => $query->where('so.merchant_id', $providerId));

        $mercadoQuery = Charge::query()
            ->select('charges.*')
            ->join('orders as o', 'o.id', '=', 'charges.order_id')
            ->where('charges.module', 'mercado')
            ->where('charges.order_type', 'order')
            ->where('charges.method', Charge::METHOD_MERCADOPAGO)
            ->whereIn('charges.status', $statuses)
            ->when($from, fn ($query) => $query->where('charges.created_at', '>=', $from))
            ->when($providerId > 0, fn ($query) => $query->where('o.provider_id', $providerId));

        $all = collect($hogarQuery->get()->map(fn ($c) => $this->rowArray($c, 'hogar'))->all())
            ->merge(collect($mercadoQuery->get()->map(fn ($c) => $this->rowArray($c, 'comercio'))->all()));

        $all = $this->attachLabels($all, new Provider);

        if ($q !== '') {
            $qn = $this->normalizeSearch($q);
            $all = $all->filter(function ($row) use ($qn) {
                return str_contains($this->normalizeSearch((string) ($row['mp_id'] ?? '')), $qn)
                    || str_contains($this->normalizeSearch((string) ($row['label'] ?? '')), $qn)
                    || str_contains($this->normalizeSearch((string) ($row['provider_name'] ?? '')), $qn)
                    || (string) $row['id'] === $qn;
            })->values();
        }

        $verified = $all->where('status', Charge::STATUS_VERIFIED);
        $totalHogar = (float) $verified->where('sector', 'hogar')->sum('amount');
        $totalComercio = (float) $verified->where('sector', 'comercio')->sum('amount');
        $countHogar = $verified->where('sector', 'hogar')->count();
        $countComercio = $verified->where('sector', 'comercio')->count();
        $total = (float) $verified->sum('amount');
        $count = $verified->count();

        $kpis = [
            'total' => $total,
            'total_hogar' => $totalHogar,
            'total_comercio' => $totalComercio,
            'count' => $count,
            'count_hogar' => $countHogar,
            'count_comercio' => $countComercio,
            'avg' => $count > 0 ? $total / $count : 0.0,
            'avg_hogar' => $countHogar > 0 ? $totalHogar / $countHogar : 0.0,
            'avg_comercio' => $countComercio > 0 ? $totalComercio / $countComercio : 0.0,
            'net' => (float) $verified->sum('net'),
            'fees' => (float) $verified->sum('fee'),
            'fees_hogar' => (float) $verified->where('sector', 'hogar')->sum('fee'),
            'fees_comercio' => (float) $verified->where('sector', 'comercio')->sum('fee'),
        ];

        $list = $all
            ->when($sectorFilter !== 'all', fn ($rows) => $rows->where('sector', $sectorFilter === 'hogar' ? 'hogar' : 'comercio'))
            ->sortByDesc('date')
            ->take(500)
            ->values();

        $providers = Provider::query()
            ->whereHas('user', fn ($uq) => $uq->whereHas('typeUser', fn ($tq) => $tq->whereRaw('LOWER(description) = ?', ['prestador'])))
            ->orderBy('business_name')
            ->get(['id', 'business_name'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->business_name])
            ->values();

        $mpConnected = false;
        if ($providerId > 0) {
            $ownerId = Provider::where('id', $providerId)->value('user_id');
            $mpConnected = $ownerId ? MpSellerAccount::where('user_id', $ownerId)->exists() : false;
        }

        return response()->json([
            'success' => true,
            'scope' => 'all',
            'sectors' => ['hogar' => true, 'comercio' => true],
            'mp_connected' => $mpConnected,
            'provider_id' => $providerId,
            'providers' => $providers,
            'kpis' => $kpis,
            'transactions' => $list,
        ]);
    }

    private function rowArray(Charge $charge, string $sector): array
    {
        return [
            'id' => (int) $charge->id,
            'mp_id' => $charge->transaction_reference ? (string) $charge->transaction_reference : '',
            'sector' => $sector,
            'provider_name' => '',
            'date' => $charge->created_at?->toIso8601String(),
            'label' => '',
            'method' => Charge::METHOD_MERCADOPAGO,
            'amount' => (float) $charge->amount,
            'fee' => (float) ($charge->fee ?? 0),
            'net' => (float) ($charge->net ?? 0),
            'currency' => $charge->currency ?? 'ARS',
            'status' => (string) $charge->status,
            '_order_id' => (int) $charge->order_id,
        ];
    }

    private function attachLabels($rows, Provider $provider): \Illuminate\Support\Collection
    {
        $hogarIds = $rows->where('sector', 'hogar')->pluck('_order_id')->unique()->values();
        $mercadoIds = $rows->where('sector', 'comercio')->pluck('_order_id')->unique()->values();

        $hogarLabels = [];
        $hogarProv = [];
        if ($hogarIds->isNotEmpty()) {
            $found = DB::table('service_orders as so')
                ->leftJoin('users as u', 'u.id', '=', 'so.customer_id')
                ->leftJoin('sub_groups as sg', 'sg.id', '=', 'so.sub_group_id')
                ->leftJoin('providers as p', 'p.id', '=', 'so.merchant_id')
                ->whereIn('so.id', $hogarIds)
                ->select('so.id', 'so.description as so_desc', 'sg.description as sg_desc', 'u.name as cust_name', 'p.business_name as prov_name')
                ->get();
            foreach ($found as $r) {
                $svc = trim((string) ($r->sg_desc ?: $r->so_desc)) ?: 'Servicio del hogar';
                if (mb_strlen($svc) > 48) {
                    $svc = mb_substr($svc, 0, 48) . '…';
                }
                $hogarLabels[(int) $r->id] = trim($svc . ($r->cust_name ? ' — ' . $r->cust_name : ''));
                $hogarProv[(int) $r->id] = trim((string) ($r->prov_name ?? ''));
            }
        }

        $mercadoLabels = [];
        $mercadoProv = [];
        if ($mercadoIds->isNotEmpty()) {
            $found = DB::table('orders as o')
                ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
                ->leftJoin('providers as p', 'p.id', '=', 'o.provider_id')
                ->whereIn('o.id', $mercadoIds)
                ->select('o.id', 'o.order_number', 'u.name as cust_name', 'p.business_name as prov_name')
                ->get();
            foreach ($found as $r) {
                $mercadoLabels[(int) $r->id] = trim('Pedido #' . ($r->order_number ?: $r->id) . ($r->cust_name ? ' — ' . $r->cust_name : ''));
                $mercadoProv[(int) $r->id] = trim((string) ($r->prov_name ?? ''));
            }
        }

        $arr = $rows->all();
        foreach ($arr as $i => $row) {
            $labels = $row['sector'] === 'hogar' ? $hogarLabels : $mercadoLabels;
            $provs = $row['sector'] === 'hogar' ? $hogarProv : $mercadoProv;
            $arr[$i]['label'] = $labels[$row['_order_id']] ?? ($row['sector'] === 'hogar' ? 'Servicio del hogar' : 'Pedido de comercio');
            $arr[$i]['provider_name'] = $provs[$row['_order_id']] ?? '';
            unset($arr[$i]['_order_id']);
        }

        return collect($arr);
    }

    private function resolveAccountPrincipal(User $user): ?User
    {
        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return $user;
        }

        $principalId = User::whereRaw('LOWER(email) = ?', [$email])->min('id');
        if (! $principalId || (int) $principalId === (int) $user->id) {
            return $user;
        }

        return User::find($principalId);
    }

    private function resolveAccountProvider(User $user): ?Provider
    {
        if ($user->provider) {
            return $user->provider;
        }

        $principal = $this->resolveAccountPrincipal($user);
        if (! $principal || (int) $principal->id === (int) $user->id) {
            return null;
        }

        return $principal->provider;
    }
}

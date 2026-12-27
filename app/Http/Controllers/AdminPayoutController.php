<?php

namespace App\Http\Controllers;

use App\Models\Settlement;
use App\Services\PayoutSettlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AdminPayoutController extends Controller
{
    private function deny()
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        return null;
    }

    private function filters(Request $request): array
    {
        return [
            'q' => (string) $request->input('q', ''),
            'sector' => (string) $request->input('sector', 'all'),
            'status' => (string) $request->input('status', 'all'),
            'period' => (string) $request->input('period', '30'),
        ];
    }

    public function summary(Request $request, PayoutSettlementService $service)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $service->summary($this->filters($request));

        return response()->json([
            'success' => true,
            'kpis' => $data['kpis'],
            'rows' => $data['rows'],
        ]);
    }

    public function export(Request $request, PayoutSettlementService $service)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $csv = $service->export($this->filters($request));
        $name = 'liquidaciones-pideaca-'.now()->format('Ymd-His').'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function settle(Request $request, PayoutSettlementService $service)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $data = $request->validate([
            'provider_ids' => ['required', 'array', 'min:1'],
            'provider_ids.*' => ['integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:200'],
            'sector' => ['nullable', 'string', 'in:all,hogar,comercio'],
            'period' => ['nullable', 'string', 'in:7,30,90,month,all'],
        ]);

        $filters = [
            'q' => (string) ($data['q'] ?? ''),
            'sector' => (string) ($data['sector'] ?? 'all'),
            'status' => 'pending',
            'period' => (string) ($data['period'] ?? '30'),
        ];

        try {
            $result = $service->settleMany($data['provider_ids'], $filters, Auth::user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
                'errors' => $e->validator->errors()->toArray(),
            ], 422);
        }

        $okCount = count($result['settlements']);
        $errCount = count($result['errors']);
        $message = $okCount > 0
            ? ($okCount === 1 ? 'Liquidación creada para 1 prestador.' : "Liquidaciones creadas para {$okCount} prestadores.")
            : 'No se pudo crear ninguna liquidación.';
        if ($errCount > 0) {
            $message .= " {$errCount} con error.";
        }

        return response()->json([
            'success' => $okCount > 0,
            'message' => $message,
            'settlements' => $result['settlements'],
            'errors' => $result['errors'],
        ], $okCount > 0 ? 200 : 422);
    }

    public function sync(Settlement $settlement, PayoutSettlementService $service)
    {
        if ($denied = $this->deny()) {
            return $denied;
        }

        $result = $service->syncPayout($settlement);

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => $result['message'] ?? ($result['ok'] ? 'Estado actualizado.' : 'No se pudo actualizar.'),
            'status' => $result['status'] ?? null,
            'settlement' => $result['settlement'] ?? null,
        ], ($result['ok'] ?? false) ? 200 : 422);
    }
}

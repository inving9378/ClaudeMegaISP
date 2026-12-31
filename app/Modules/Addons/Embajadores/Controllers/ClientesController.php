<?php

namespace App\Modules\Addons\Embajadores\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\Referral;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientesController extends Controller
{
    public function index()
    {
        return view('addon-embajadores::clientes.index');
    }

    public function data(Request $request): JsonResponse
    {
        $query = ClientReferralProfile::with([
                'client' => fn ($q) => $q->withoutEagerLoads()->select('id')
                    ->with('client_main_information:client_id,name,father_last_name,phone,email,estado'),
            ])
            ->whereNotNull('plan_type');

        if ($search = $request->input('search')) {
            $query->where(function ($w) use ($search) {
                $w->whereHas('client.client_main_information', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('father_last_name', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                })->orWhere('referral_code', $search);
            });
        }

        if ($plan = $request->input('plan_type')) {
            $query->where('plan_type', $plan);
        }

        if ($request->filled('eligible')) {
            $query->where('is_eligible', $request->boolean('eligible'));
        }

        $perPage = min((int) $request->input('per_page', 25), 100);
        $embajadores = $query->orderByDesc('total_commissions_earned')->paginate($perPage);

        $embajadores->getCollection()->each(function ($p) {
            $p->client?->setAppends([]);
            $p->client?->client_main_information?->setAppends([]);
        });

        return response()->json($embajadores);
    }

    public function tree(int $id): JsonResponse
    {
        $profile = ClientReferralProfile::where('client_id', $id)->first();
        if (! $profile) {
            return response()->json(['error' => 'Embajador no encontrado'], 404);
        }

        // chain_depth es absoluto (desde la raíz de la red): se cuentan 5 niveles desde ESTE embajador.
        $propia = (int) (Referral::where('referred_client_id', $id)->value('chain_depth') ?? 0);

        // Todos los referrals del subárbol, máximo 5 niveles bajo el embajador
        $referrals = Referral::where(function ($q) use ($id) {
                $q->where('embajador_id', $id)
                  ->orWhere('chain_path', 'like', "%/{$id}/%");
            })
            ->where('chain_depth', '<=', $propia + 5)
            ->select('embajador_id', 'referred_client_id', 'chain_depth')
            ->get();

        // IDs únicos del árbol
        $clientIds = collect([$id])
            ->merge($referrals->pluck('embajador_id'))
            ->merge($referrals->pluck('referred_client_id'))
            ->unique()->values();

        // Nombres
        $namesData = DB::table('client_main_information')
            ->whereIn('client_id', $clientIds)
            ->select('client_id', 'name', 'father_last_name')
            ->get()->keyBy('client_id');

        // Perfiles (código + plan)
        $profiles = ClientReferralProfile::whereIn('client_id', $clientIds)
            ->select('client_id', 'referral_code', 'plan_type')
            ->get()->keyBy('client_id');

        // Totales de comisiones aprobadas/aplicadas por beneficiario
        $commissions = DB::table('referral_commissions')
            ->whereIn('beneficiary_id', $clientIds)
            ->whereIn('status', ['approved', 'applied'])
            ->groupBy('beneficiary_id')
            ->selectRaw('beneficiary_id, SUM(commission_amount) as total')
            ->pluck('total', 'beneficiary_id');

        // Mapa de hijos: embajador_id => [referred_client_id, ...]
        $childMap = [];
        foreach ($referrals as $r) {
            $childMap[$r->embajador_id][] = $r->referred_client_id;
        }

        $buildNode = function (int $clientId, int $depth) use (&$buildNode, $namesData, $profiles, $commissions, $childMap) {
            $info    = $namesData->get($clientId);
            $profile = $profiles->get($clientId);
            $name    = $info ? trim(($info->name ?? '') . ' ' . ($info->father_last_name ?? '')) : "#$clientId";

            $node = [
                'id'               => $clientId,
                'name'             => $name,
                'referral_code'    => $profile?->referral_code,
                'plan_type'        => $profile?->plan_type,
                'depth'            => $depth,
                'commission_total' => (float) ($commissions[$clientId] ?? 0),
                'children'         => [],
            ];

            if (isset($childMap[$clientId]) && $depth < 5) {
                foreach ($childMap[$clientId] as $childId) {
                    $node['children'][] = $buildNode($childId, $depth + 1);
                }
            }

            return $node;
        };

        return response()->json($buildNode($id, 0));
    }

    /**
     * Resumen del perfil de embajador para la pestaña de la ficha de cliente
     * (id de cliente ISP, NO el PK del perfil que usa show()).
     */
    public function porClienteIsp(int $clientId): JsonResponse
    {
        $profile = ClientReferralProfile::with([
                'commissions' => fn($q) => $q->orderByDesc('id')->limit(5),
                'rewards' => fn($q) => $q->orderByDesc('id')->limit(5),
            ])
            ->where('client_id', $clientId)
            ->first();

        if (! $profile) {
            return response()->json(['profile' => null]);
        }

        $redSize = Referral::where('chain_path', 'like', "%/{$clientId}/%")->count();

        return response()->json([
            'profile'  => $profile,
            'red_size' => $redSize,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $profile = ClientReferralProfile::with([
                'client' => fn($q) => $q->withoutEagerLoads()->select('id')
                    ->with('client_main_information:client_id,name,father_last_name,phone,email,estado'),
                'referredClients' => fn($q) => $q->orderByDesc('id')->limit(20)
                    ->with(['referredClient' => fn($c) => $c->withoutEagerLoads()->select('id')
                        ->with('client_main_information:client_id,name,father_last_name')]),
                'commissions' => fn($q) => $q->orderByDesc('id')->limit(12),
                'rewards' => fn($q) => $q->orderByDesc('id')->limit(12),
            ])
            ->findOrFail($id);

        // Sin los $appends de Client (seller_name, etc. disparan consultas por cada cliente).
        $limpiar = function ($cliente) {
            $cliente?->setAppends([]);
            $cliente?->client_main_information?->setAppends([]);
        };
        $limpiar($profile->client);
        foreach ($profile->referredClients as $ref) {
            $limpiar($ref->referredClient);
        }

        $redSize = Referral::where('chain_path', 'like', "%/{$profile->client_id}/%")->count();

        return response()->json([
            'profile'  => $profile,
            'red_size' => $redSize,
        ]);
    }
}

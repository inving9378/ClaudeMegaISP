<?php

namespace App\Modules\Addons\Vendedores\Controllers\Vendors\Prospects;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Modules\Core\CRM\Models\CrmLeadInformation;
use Illuminate\Support\Facades\DB;

class ProspectController extends Controller
{
    /**
     * #2126: revisión de dueño. `null` = rol de administración (ve todo); en cualquier otro caso,
     * el `users.id` autenticado, que es lo que guarda `crm_lead_information.owner_id`.
     */
    private function soloDuenoId(): ?int
    {
        $actor = auth()->user();
        abort_if(! $actor, 401);

        return $actor->isAdmin() || $actor->isDevelopment() || $actor->isSuperAdmin() ? null : (int) $actor->id;
    }

    public function index()
    {
        $dueno = $this->soloDuenoId();
        $prospects = CrmLeadInformation::query()
            ->when($dueno !== null, fn ($query) => $query->where('owner_id', $dueno))
            ->get();
        return response()->json($prospects);
    }

    // Obtener los prospectos por vendedor
    public function getById($id)
    {
        $dueno = $this->soloDuenoId();
        abort_if($dueno !== null && (string) $id !== (string) $dueno, 403, 'No tienes autorización para consultar los prospectos de otra persona.');

        $prospects = DB::table('crm_main_information')
        ->join('crm_lead_information', 'crm_main_information.crm_id', '=', 'crm_lead_information.crm_id')
        ->where('crm_lead_information.owner_id', $id)
        ->select('crm_main_information.*', 'crm_lead_information.*')
        ->get();
        return response()->json($prospects);
    }

    // Obtener los prospectos por status 
    public function statusProspects($startDate = null, $endDate = null)
    {
        $dueno = $this->soloDuenoId();
        $query = CrmLeadInformation::query()
            ->when($dueno !== null, fn ($query) => $query->where('owner_id', $dueno));

        if ($startDate && $endDate) {
            $query->whereBetween('last_contacted', [$startDate, $endDate]);
        }

        $totalProspects = $query->count();

        $prospectsByStatus = $query->select('crm_status', DB::raw('count(*) as total'))
            ->groupBy('crm_status')
            ->get()
            ->map(function ($prospect) use ($totalProspects) {
                $prospect->percentage = round(($prospect->total / $totalProspects) * 100);
                return $prospect;
            });

        return response()->json($prospectsByStatus);
    }
}

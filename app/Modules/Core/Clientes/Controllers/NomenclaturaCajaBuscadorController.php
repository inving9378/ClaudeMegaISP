<?php

namespace App\Modules\Core\Clientes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use Illuminate\Http\Request;

/** #1931 — búsqueda paginada de cajas en Red con puertos libres, para el alta de servicio. */
class NomenclaturaCajaBuscadorController extends Controller
{
    public function buscar(Request $request, BuscadorNomenclaturaService $servicio)
    {
        $r = $servicio->buscar(
            $request->query('q'),
            (int) $request->query('page', 1),
            (int) $request->query('limite', 20),
            $request->filled('client_id') ? (int) $request->query('client_id') : null
        );
        // #1956: la ficha muestra la nomenclatura que el cliente ya tiene (aunque su caja esté en Proyectos).
        if ($request->filled('client_id')) {
            $r['actual'] = \App\Models\Nomenclature::where('client_id', (int) $request->query('client_id'))->value('name');
            // #3105: se avisa (todavía no se exige) que sin coordenadas no se puede trazar el drop.
            $r['sin_coordenadas'] = ! \App\Modules\Addons\MapaRed\Services\DropAutomaticoService::clienteTieneCoordenadas((int) $request->query('client_id'));
        }

        return response()->json($r);
    }

    /** #1933 — caja ligada a la nomenclatura del cliente (para el enlace de la ficha). */
    public function deCliente(Request $request, int $id, \App\Modules\Core\Clientes\Services\CajaDeNomenclaturaClienteService $servicio)
    {
        return response()->json($servicio->deCliente($id, $request->user()));
    }
}

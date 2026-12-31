<?php

namespace App\Modules\Core\Configuracion\Services;

use App\Models\Client;
use App\Models\Nomenclature;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use App\Modules\Core\Clientes\Services\PuertoNoDisponible;
use App\Services\LogService;

class NomenclatureAssignmentService
{
    public function assignClient($nomenclatureId, $clientId)
    {
        $nomenclature = Nomenclature::find($nomenclatureId);

        if ($nomenclature->client_id != null) {
            return [
                'success' => false,
                'errors' => [
                    'nomenclature_id' => ["Esta Nomenclatura esta siendo Usada"]
                ]
            ];
        }

        if ($nomenclature->estaReservada()) {
            return [
                'success' => false,
                'errors' => [
                    'nomenclature_id' => ["Esta Nomenclatura pertenece a una caja que aún está en Proyectos"]
                ]
            ];
        }

        $client = Client::find($clientId);
        $buscador = app(BuscadorNomenclaturaService::class);
        try {
            $anterior = $buscador->asignarFila((int) $nomenclature->id, (int) $clientId);
        } catch (PuertoNoDisponible $e) {
            return ['success' => false, 'errors' => ['nomenclature_id' => [$e->getMessage()]]];
        }

        (new LogService())->log($client, ($anterior
            ? 'Nomenclatura cambiada de ' . $anterior->name . ' a ' . $nomenclature->name
            : 'Nomenclatura Asignada ' . $nomenclature->name)
            . ' por ' . auth()->user()->name . ' desde el NomenclatureAssignmentService::assignClient');
        $aviso = $buscador->aviso;

        return ['success' => true, 'aviso' => $aviso];
    }
}

<?php

namespace Tests\Feature\Olts;

use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\GestionRed\Olt\Conectores\SmartOlt\VocabularioSmartOlt;
use App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt;
use App\Modules\Addons\GestionRed\Olt\Contratos\VocabularioOlt;
use App\Modules\Addons\GestionRed\Olt\ResultadoOlt;

/** Conector de pruebas: sin red. Devuelve los resultados en el orden en que se le dan. */
class ConectorFalso implements ConectorOlt
{
    public bool $escribe = true;
    /** @var ResultadoOlt[] */
    public array $resultados = [];
    public array $llamadas = [];

    public function nombre(): string
    {
        return 'Conector falso';
    }

    public function vocabulario(): VocabularioOlt
    {
        return new VocabularioSmartOlt();
    }

    public function puedeEscribir(): bool
    {
        return $this->escribe;
    }

    public function sincronizar(string $parte, ?int $oltId = null): ResultadoOlt
    {
        return $this->responder(['sincronizar', $parte, $oltId]);
    }

    public function estadoConexion(): array
    {
        return ['ok' => true, 'error' => ''];
    }

    public function reiniciarSeguimientoConexion(): void {}

    public function reiniciar(OltOnu $onu): ResultadoOlt
    {
        return $this->responder(['reiniciar', $onu->sn]);
    }

    public function cambiarPerfil(OltOnu $onu, array $datos): ResultadoOlt
    {
        return $this->responder(['cambiar_perfil', $onu->sn, $datos]);
    }

    public function autorizar(array $datos): ResultadoOlt
    {
        return $this->responder(['autorizar', $datos]);
    }

    private function responder(array $llamada): ResultadoOlt
    {
        $this->llamadas[] = $llamada;

        return array_shift($this->resultados) ?? ResultadoOlt::exito();
    }
}

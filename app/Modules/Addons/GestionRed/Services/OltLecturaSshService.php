<?php

namespace App\Modules\Addons\GestionRed\Services;

use App\Modules\Addons\GestionRed\Models\OltCredencial;
use App\Modules\Addons\GestionRed\Models\OltLectura;
use App\Modules\Addons\GestionRed\Models\OltLecturaConfig;
use App\Services\OltDriver\Huawei\ReadOnlyGuard;
use App\Services\OltDriver\Huawei\ReadOnlyViolationException;
use Closure;
use RuntimeException;

/**
 * Cliente SSH de SOLO LECTURA para OLTs (#1681, F0-OLT T1). Sin conexión real en esta fase:
 * el transporte se inyecta (`$transporte(array $cred, string $cmd, int $timeout): string`); sin
 * transporte no hay red. Orden de candados: interruptor apagado → lista blanca (ReadOnlyGuard,
 * display-only) → credenciales. Cada intento queda en `olt_lecturas`.
 */
class OltLecturaSshService
{
    public function __construct(
        private readonly ?Closure $transporte = null,
        private readonly ReadOnlyGuard $guard = new ReadOnlyGuard(),
    ) {}

    public function leer(int $oltId, string $comando): OltLectura
    {
        if (! OltLecturaConfig::activa()) {
            throw new RuntimeException('Lectura SSH de OLTs apagada (interruptor global).');
        }

        try {
            $this->guard->assertAllowed($comando);
        } catch (ReadOnlyViolationException $e) {
            return $this->registrar($oltId, $comando, 'bloqueada', null, 'Comando no permitido (solo lectura).');
        }

        $cred = OltCredencial::where('olt_id', $oltId)->first();
        if (! $cred) {
            return $this->registrar($oltId, $comando, 'error', null, 'La OLT no tiene credenciales.');
        }
        if ($this->transporte === null) {
            return $this->registrar($oltId, $comando, 'error', null, 'Sin transporte SSH configurado (fase sin red).');
        }

        try {
            $salida = ($this->transporte)(
                ['usuario' => $cred->usuario, 'password' => $cred->password, 'puerto' => $cred->puerto],
                $comando,
                (int) (OltLecturaConfig::query()->value('timeout_segundos') ?: 30)
            );
            return $this->registrar($oltId, $comando, 'ok', $salida, null);
        } catch (\Throwable $e) {
            return $this->registrar($oltId, $comando, 'error', null, mb_substr($e->getMessage(), 0, 500));
        }
    }

    private function registrar(int $oltId, string $cmd, string $estado, ?string $salida, ?string $error): OltLectura
    {
        return OltLectura::create([
            'olt_id' => $oltId, 'comando' => $cmd, 'estado' => $estado,
            'salida' => $salida, 'error' => $error, 'leida_at' => now(),
        ]);
    }
}

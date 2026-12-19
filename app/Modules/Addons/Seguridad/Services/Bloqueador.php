<?php

namespace App\Modules\Addons\Seguridad\Services;

use App\Modules\Addons\Seguridad\Models\Bloqueo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Altas y bajas de bloqueos. La base es la fuente de verdad; tras cada cambio se le deja al
 * agente root la lista completa (pedido/deseado.json) y él la aplica en unos segundos.
 *
 * Los bloqueos de fail2ban se registran aquí para el historial, pero los aplica fail2ban: al
 * quitar uno, se le pide al agente que fail2ban lo suelte.
 */
class Bloqueador
{
    public function __construct(private Agente $agente, private Protegidas $protegidas)
    {
    }

    /**
     * @param int|null $duracion segundos (temporal); null = para siempre
     *
     * @throws BloqueoRechazado
     */
    public function bloquear(string $ip, ?int $duracion, string $origen, ?string $motivo = null, ?int $usuarioId = null,
        ?string $servicio = null, ?string $ipQuienPide = null, bool $publicar = true): Bloqueo
    {
        $red = Red::parsear($ip);
        if ($red === null) {
            throw new BloqueoRechazado('No es una IP ni una red válida (ejemplos: 203.0.113.7, 203.0.113.0/24, 2001:db8::/48).');
        }
        $min = Red::prefijoMinimo($red['fam']);
        if ($red['len'] < $min) {
            throw new BloqueoRechazado("La red es demasiado grande: lo más amplio que se acepta es /$min.");
        }
        if ($origen === Bloqueo::MANUAL) {
            // A mano: con la lista recién leída. Una IP marcada confiable hace un momento (en otra
            // petición o mientras corre el recolector) ya no se puede bloquear, ni con su red.
            $this->protegidas->olvidar();
        }
        $protegida = $this->protegidas->motivo($red, $origen !== Bloqueo::MANUAL, $ipQuienPide);
        if ($protegida !== null) {
            throw new BloqueoRechazado("No se puede bloquear {$red['texto']}: $protegida.");
        }
        if ($duracion !== null && $duracion < 60) {
            throw new BloqueoRechazado('El bloqueo temporal debe durar al menos un minuto.');
        }

        $bloqueo = DB::transaction(function () use ($red, $duracion, $origen, $motivo, $usuarioId, $servicio) {
            $activos = Bloqueo::activos()->where('ip', $red['texto'])->where('origen', '!=', Bloqueo::FAIL2BAN)->lockForUpdate()->get();
            $permanente = $activos->firstWhere('tipo', Bloqueo::PERMANENTE);
            if ($permanente) {
                if ($duracion === null) {
                    return $permanente;
                }
                throw new BloqueoRechazado("{$red['texto']} ya está bloqueada para siempre.");
            }
            $hasta = $duracion !== null ? now()->addSeconds($duracion) : null;
            if ($origen !== Bloqueo::MANUAL && $activos->isNotEmpty() && $duracion !== null) {
                return $activos->first();
            }
            foreach ($activos as $a) {
                $a->update([
                    'quitado_en'     => now(),
                    'quitado_por'    => $usuarioId,
                    'quitado_motivo' => $duracion === null ? 'pasó a bloqueo permanente' : 'reemplazado por otro bloqueo',
                ]);
            }

            return Bloqueo::create([
                'ip'         => $red['texto'],
                'tipo'       => $duracion === null ? Bloqueo::PERMANENTE : Bloqueo::TEMPORAL,
                'origen'     => $origen,
                'servicio'   => $servicio,
                'motivo'     => $motivo !== null ? mb_substr($motivo, 0, 255) : null,
                'desde'      => now(),
                'hasta'      => $hasta,
                'creado_por' => $usuarioId,
            ]);
        });

        if ($bloqueo->wasRecentlyCreated) {
            activity('seguridad')
                ->causedBy($usuarioId)
                ->withProperties(['ip' => $bloqueo->ip, 'tipo' => $bloqueo->tipo, 'origen' => $origen, 'hasta' => $bloqueo->hasta?->toDateTimeString(), 'motivo' => $motivo])
                ->log($bloqueo->tipo === Bloqueo::PERMANENTE ? "Bloqueó para siempre {$bloqueo->ip}" : "Bloqueó {$bloqueo->ip} hasta {$bloqueo->hasta->format('d/m/Y H:i')}");
            if ($publicar) {
                $this->publicar();
            }
        }

        return $bloqueo;
    }

    public function quitar(Bloqueo $b, ?int $usuarioId, ?string $motivo = null, bool $publicar = true): void
    {
        if (! $b->activo()) {
            return;
        }
        $b->update([
            'quitado_en'     => now(),
            'quitado_por'    => $usuarioId,
            'quitado_motivo' => $motivo !== null && $motivo !== '' ? mb_substr($motivo, 0, 255) : 'desbloqueado a mano',
        ]);
        activity('seguridad')
            ->causedBy($usuarioId)
            ->withProperties(['ip' => $b->ip, 'bloqueo' => $b->id, 'origen' => $b->origen, 'motivo' => $motivo])
            ->log("Desbloqueó {$b->ip}");
        if ($publicar) {
            $this->publicar();
        }
    }

    /** Quita todos los bloqueos activos de esa IP exacta (los de fail2ban incluidos). */
    public function desbloquearIp(string $ip, ?int $usuarioId, ?string $motivo = null): int
    {
        $red = Red::parsear($ip);
        if ($red === null) {
            throw new BloqueoRechazado('No es una IP ni una red válida.');
        }
        $activos = Bloqueo::activos()->where('ip', $red['texto'])->get();
        foreach ($activos as $b) {
            $this->quitar($b, $usuarioId, $motivo, publicar: false);
        }
        if ($activos->isNotEmpty()) {
            $this->publicar();
        }

        return $activos->count();
    }

    /** El bloqueo activo que cubre a esta IP (el suyo o el de una red que la contiene). */
    public function activoPara(string $ip, ?Collection $activos = null): ?Bloqueo
    {
        $red = Red::parsear($ip);
        if ($red === null) {
            return null;
        }
        $activos ??= Bloqueo::activos()->get();
        $mejor = null;
        foreach ($activos as $b) {
            $r = Red::parsear($b->ip);
            if ($r && Red::contiene($r, $red)) {
                if ($mejor === null || $b->tipo === Bloqueo::PERMANENTE) {
                    $mejor = $b;
                }
            }
        }

        return $mejor;
    }

    /**
     * Deja al agente la lista completa de lo que debe estar bloqueado.
     *
     * @return bool false si el servicio de protección no está instalado (la base igual quedó bien)
     */
    public function publicar(): bool
    {
        $this->protegidas->olvidar();
        $bloqueos = Bloqueo::activos()->where('origen', '!=', Bloqueo::FAIL2BAN)->get(['id', 'ip', 'tipo', 'hasta'])
            ->map(fn (Bloqueo $b) => ['ip' => $b->ip, 'hasta' => $b->tipo === Bloqueo::PERMANENTE ? null : $b->hasta->getTimestamp()])
            ->values()->all();
        $f2b = Bloqueo::where('origen', Bloqueo::FAIL2BAN)->whereNotNull('quitado_por')
            ->where('quitado_en', '>=', now()->subDay())->get(['id', 'ip'])
            ->map(fn (Bloqueo $b) => ['id' => $b->id, 'ip' => $b->ip])->values()->all();

        return $this->agente->pedir([
            'version'         => 1,
            'generado'        => now()->toIso8601String(),
            'bloqueos'        => $bloqueos,
            'confiables'      => $this->protegidas->paraAgente(),
            'f2b_desbloquear' => $f2b,
        ]);
    }
}

<?php

namespace App\Modules\Addons\Talento\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1710 (R1/F1) — Motor de revisión de evidencia con reglas exactas (sin IA).
 *
 * SOLO ALERTA: nunca modifica la orden, la evidencia ni al cliente; únicamente escribe sus propias
 * alertas y deja la bitácora en talento_order_events (vía TalentoOrderEventRecorder).
 * Reglas (configurables por tipo de orden en talento_evidencia_reglas; sin fila = valores por defecto):
 *   evidencia_completa — faltan tipos de evidencia que pide el tipo de orden (solo al cerrar).
 *   ubicacion          — GPS de la app lejos de la referencia (caja, con respaldo del cliente) o GPS simulado.
 *   origen_galeria     — la foto vino de galería y no de cámara en vivo.
 * Semáforo de la orden (derivado): rojo si hay alerta abierta roja; amarillo si solo ámbar; verde si ninguna.
 */
class EvidenciaRevisionService
{
    // R1 (#1710) + R2 (#1711) + R3 (#1712).
    /**
     * 30-nov-2026: avisos que abren otros servicios (la velocidad medida en el MikroTik y la potencia de la ONU sin
     * verificar). La revisión de las fotos no los ve, así que no los da por corregidos.
     */
    public const REGLAS_EXTERNAS = ['velocidad', 'potencia_onu', 'potencia_caja', 'potencia_subida', 'potencia_tecnico_caja'];

    /** Cómo se llama cada aviso para el supervisor. */
    private const TITULOS = [
        'evidencia_completa' => 'Falta evidencia',
        'ubicacion'          => 'Foto lejos del cliente',
        'origen_galeria'     => 'Foto de la galería',
        'potencia'           => 'Lectura de potencia escrita',
        'foto_calidad'       => 'Foto de mala calidad',
        'foto_repetida'      => 'Foto repetida',
        'ia_foto_correcta'   => 'La foto no corresponde (IA)',
        'ia_direccion'       => 'Dirección distinta (IA)',
        'ia_titular'         => 'Titular distinto (IA)',
        'ia_fachada'         => 'Fachada (IA)',
        'ia_medidor'         => 'Medidor distinto a lo escrito (IA)',
        'velocidad'          => 'Velocidad medida',
        'potencia_onu'       => 'Potencia de la ONU',
        'potencia_caja'      => 'Potencia contra su caja',
        'potencia_subida'    => 'Subida de la ONU baja',
        'potencia_tecnico_caja' => 'Lectura del técnico contra su caja',
    ];

    public const REGLAS = ['evidencia_completa', 'ubicacion', 'origen_galeria', 'potencia', 'foto_calidad', 'foto_repetida', 'ia_foto_correcta', 'ia_direccion', 'ia_titular', 'ia_fachada', 'ia_medidor', 'bloqueo_cierre'];

    private const DEFECTOS = [
        'evidencia_completa' => ['activa' => true, 'severidad' => 'bloquea', 'parametros' => []],
        'ubicacion'          => ['activa' => true, 'severidad' => 'aviso', 'parametros' => ['distancia_m' => 300, 'referencia' => 'caja']],
        'origen_galeria'     => ['activa' => true, 'severidad' => 'aviso', 'parametros' => []],
        // #1711 (R2): potencia por longitud de onda y calidad de foto (rangos en dBm; tolerancia contra la esperada de la caja).
        'potencia'           => ['activa' => true, 'severidad' => 'aviso', 'parametros' => [
            'bajada_min' => -27.0, 'bajada_max' => -8.0, 'subida_min' => -30.0, 'subida_max' => -8.0,
            'diferencia_max_db' => 8.0, 'tolerancia_db' => 3.0,
        ]],
        'foto_calidad'       => ['activa' => true, 'severidad' => 'aviso', 'parametros' => EvidenciaFotoCalidad::DEFECTOS],
        'foto_repetida'      => ['activa' => true, 'severidad' => 'aviso', 'parametros' => ['distancia_hash_max' => 5]],
        // #1712 (R3): reglas con IA de visión; solo corren con el interruptor general encendido.
        'ia_foto_correcta'   => ['activa' => true, 'severidad' => 'aviso', 'parametros' => []],
        'ia_direccion'       => ['activa' => true, 'severidad' => 'aviso', 'parametros' => []],
        'ia_titular'         => ['activa' => true, 'severidad' => 'aviso', 'parametros' => []],
        'ia_fachada'         => ['activa' => true, 'severidad' => 'info', 'parametros' => []],
        // 14-dic-2026: la IA lee la foto del medidor y la compara con lo que escribió el técnico.
        'ia_medidor'         => ['activa' => true, 'severidad' => 'aviso', 'parametros' => []],
        // #1713 (R4/F3): interruptor del bloqueo de cierre por tipo de orden. APAGADO por default (modo solo alerta).
        'bloqueo_cierre'     => ['activa' => false, 'severidad' => 'bloquea', 'parametros' => []],
    ];

    /** @return array{semaforo:string, alertas:array} */
    public function revisar(string $origen, int $ordenId, string $momento = 'subida', ?int $actorId = null): array
    {
        if (! Schema::hasTable('talento_evidencia_alertas')) {
            return ['semaforo' => 'verde', 'alertas' => []];
        }
        $ctx = $this->contexto($origen, $ordenId);
        if (! $ctx) {
            return ['semaforo' => 'verde', 'alertas' => []];
        }

        $hallazgos = [];
        $regla = $this->regla($ctx->tipoId, 'evidencia_completa');
        if ($momento === 'cierre' && $regla['activa']) {
            $hallazgos = array_merge($hallazgos, $this->reglaCompleta($ctx, $regla));
        }
        $regla = $this->regla($ctx->tipoId, 'ubicacion');
        if ($regla['activa']) {
            $hallazgos = array_merge($hallazgos, $this->reglaUbicacion($ctx, $regla));
        }
        $regla = $this->regla($ctx->tipoId, 'origen_galeria');
        if ($regla['activa']) {
            $hallazgos = array_merge($hallazgos, $this->reglaGaleria($ctx, $regla));
        }

        $regla = $this->regla($ctx->tipoId, 'potencia');
        if ($regla['activa']) {
            $hallazgos = array_merge($hallazgos, $this->reglaPotencia($ctx, $regla));
        }
        $fotos = [];
        $regla = $this->regla($ctx->tipoId, 'foto_calidad');
        $reglaRep = $this->regla($ctx->tipoId, 'foto_repetida');
        if ($regla['activa'] || $reglaRep['activa']) {
            $fotos = $this->analizarFotos($ctx);
        }
        if ($regla['activa']) {
            $hallazgos = array_merge($hallazgos, $this->reglaFotoCalidad($fotos, $regla));
        }
        if ($reglaRep['activa']) {
            $hallazgos = array_merge($hallazgos, $this->reglaFotoRepetida($ctx, $fotos, $reglaRep));
        }

        $this->sincronizar($origen, $ordenId, $hallazgos, $momento === 'cierre', $actorId);

        return $this->estado($origen, $ordenId);
    }

    /**
     * #1713 (R4/F3): ¿el semáforo impide cerrar la orden? Solo si el interruptor 'bloqueo_cierre' del tipo está
     * encendido (por default apagado). Rojo abierto bloquea hasta corregir o hasta que un supervisor lo autorice;
     * ámbar solo avisa. Nunca modifica nada.
     * @return array{bloquea:bool, semaforo:string, rojas:array, avisos:array}
     */
    public function evaluarCierre(string $origen, int $ordenId): array
    {
        $vacio = ['bloquea' => false, 'semaforo' => 'verde', 'rojas' => [], 'avisos' => []];
        $ctx = $this->contexto($origen, $ordenId);
        if (! $ctx || ! $this->regla($ctx->tipoId, 'bloqueo_cierre')['activa']) {
            return $vacio;
        }
        $e = $this->estado($origen, $ordenId);
        $fmt = fn ($a) => ['id' => $a['id'], 'regla' => $a['regla'], 'mensaje' => $a['mensaje'], 'media_id' => $a['media_id']];
        $abiertas = array_filter($e['alertas'], fn ($a) => $a['estado'] === 'abierta');
        $rojas = array_values(array_map($fmt, array_filter($abiertas, fn ($a) => $a['semaforo'] === 'rojo')));
        $avisos = array_values(array_map($fmt, array_filter($abiertas, fn ($a) => $a['semaforo'] !== 'rojo')));

        return ['bloquea' => $rojas !== [], 'semaforo' => $e['semaforo'], 'rojas' => $rojas, 'avisos' => $avisos];
    }

    /**
     * 30-nov-2026 (Irving: los avisos van al supervisor): lo que ve el supervisor en su revisión (app y web). Solo los
     * abiertos, el rojo primero, con un título en palabras; y cuántos ya se resolvieron.
     * @return array{semaforo:string, abiertos:array<int,array>, resueltos:int}
     */
    public function avisos(string $origen, int $ordenId): array
    {
        $e = $this->estado($origen, $ordenId);
        $abiertos = array_values(array_filter($e['alertas'], fn ($a) => $a['estado'] === 'abierta'));
        usort($abiertos, fn ($a, $b) => ($a['semaforo'] === 'rojo' ? 0 : 1) <=> ($b['semaforo'] === 'rojo' ? 0 : 1));

        return [
            'semaforo' => $e['semaforo'],
            'abiertos' => array_map(fn ($a) => [
                'id' => (int) $a['id'],
                'regla' => $a['regla'],
                'titulo' => self::TITULOS[$a['regla']] ?? 'Aviso',
                'mensaje' => $a['mensaje'],
                'semaforo' => $a['semaforo'],
                'media_id' => $a['media_id'] !== null ? (int) $a['media_id'] : null,
                'detectada_at' => $a['detectada_at'],
            ], $abiertos),
            'resueltos' => count($e['alertas']) - count($abiertos),
        ];
    }

    /**
     * Para la lista de la revisión: cuántos avisos abiertos tiene cada orden y el peor color. Las que no tienen no
     * salen. @return array<int, array{n:int, semaforo:string}>
     */
    public function resumenAvisos(string $origen, array $ordenIds): array
    {
        if (! $ordenIds || ! Schema::hasTable('talento_evidencia_alertas')) {
            return [];
        }

        return DB::table('talento_evidencia_alertas')->where('origen', $origen)->whereIn('orden_id', $ordenIds)
            ->where('estado', 'abierta')
            ->selectRaw("orden_id, COUNT(*) as n, MAX(semaforo = 'rojo') as rojo")
            ->groupBy('orden_id')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->orden_id => ['n' => (int) $r->n, 'semaforo' => $r->rojo ? 'rojo' : 'amarillo']])
            ->all();
    }

    /** Alertas de la orden (más recientes primero) y su semáforo, para la pantalla. */
    public function estado(string $origen, int $ordenId): array
    {
        if (! Schema::hasTable('talento_evidencia_alertas')) {
            return ['semaforo' => 'verde', 'alertas' => []];
        }
        $alertas = DB::table('talento_evidencia_alertas')
            ->where('origen', $origen)->where('orden_id', $ordenId)
            ->orderByDesc('id')->get()
            ->map(fn ($a) => (array) $a + ['resultado_arr' => json_decode($a->resultado ?? 'null', true)])
            ->all();
        $abiertas = array_filter($alertas, fn ($a) => $a['estado'] === 'abierta');

        $semaforo = 'verde';
        foreach ($abiertas as $a) {
            if ($a['semaforo'] === 'rojo') { $semaforo = 'rojo'; break; }
            $semaforo = 'amarillo';
        }

        return ['semaforo' => $semaforo, 'alertas' => array_values($alertas)];
    }

    /** El supervisor autoriza o descarta una alerta abierta. Queda en bitácora con persona, fecha y motivo. */
    public function resolver(int $alertaId, string $estado, string $motivo, int $actorId, bool $comoSupervisorDirecto = false): array
    {
        if (! in_array($estado, ['autorizada', 'descartada'], true)) {
            return ['success' => false, 'message' => 'Alerta no encontrada o ya resuelta.', 'status_code' => 422];
        }
        if (trim($motivo) === '') {
            return ['success' => false, 'message' => 'El motivo es obligatorio.', 'status_code' => 422];
        }
        // #1918: transacción con candado; una segunda autorización devuelve el estado actual (idempotente).
        $a = DB::transaction(function () use ($alertaId, $estado, $motivo, $actorId, $comoSupervisorDirecto) {
            $a = DB::table('talento_evidencia_alertas')->where('id', $alertaId)->lockForUpdate()->first();
            if (! $a) {
                return null;
            }
            if ($a->estado === 'abierta') {
                DB::table('talento_evidencia_alertas')->where('id', $alertaId)->update([
                    'estado' => $estado, 'resuelta_at' => now(), 'resuelta_por' => $actorId,
                    'motivo_resolucion' => mb_substr($motivo, 0, 500), 'updated_at' => now(),
                ]);
                TalentoOrderEventRecorder::registrar($a->origen, (int) $a->orden_id, 'evidencia_autorizada', null, null, $actorId, $motivo,
                    ['alerta_id' => $alertaId, 'regla' => $a->regla, 'estado' => $estado, 'supervisor_directo' => $comoSupervisorDirecto]);
            } elseif ($a->estado !== $estado) {
                return false;
            }

            return $a;
        });
        if (! $a) {
            return ['success' => false, 'message' => 'Alerta no encontrada o ya resuelta.', 'status_code' => 422];
        }

        return ['success' => true] + $this->estado($a->origen, (int) $a->orden_id);
    }

    // ── Reglas ────────────────────────────────────────────────────────────────

    private function reglaCompleta(object $ctx, array $cfg): array
    {
        $requeridos = DB::table('talento_ot_type_evidence_requirements')
            ->where('ot_type_id', $ctx->tipoId)->whereNull('condition')->pluck('evidence_type_id')->map(fn ($v) => (int) $v);
        if ($requeridos->isEmpty()) {
            return [];
        }
        $subidos = DB::table('talento_work_order_media')->where($ctx->fk, $ctx->id)
            ->whereNotNull('evidence_type_id')->pluck('evidence_type_id')->map(fn ($v) => (int) $v)->unique();
        $firmas = DB::table('talento_evidence_types')->whereIn('id', $requeridos->all())->where('es_firma', true)->pluck('id')->map(fn ($v) => (int) $v);
        if ($firmas->isNotEmpty() && DB::table('talento_work_order_signatures')->where($ctx->fk, $ctx->id)->where('signer_type', 'client')->exists()) {
            $subidos = $subidos->merge($firmas)->unique();
        }
        $faltan = $requeridos->diff($subidos);
        if ($faltan->isEmpty()) {
            return [];
        }
        $nombres = DB::table('talento_evidence_types')->whereIn('id', $faltan->all())->pluck('name')->all();

        return [[
            'regla' => 'evidencia_completa', 'media_id' => null, 'semaforo' => $this->semaforo($cfg['severidad']),
            'mensaje' => 'Falta evidencia que pide este tipo de orden: ' . implode(', ', $nombres) . '.',
            'resultado' => ['faltantes' => $faltan->values()->all()],
        ]];
    }

    private function reglaUbicacion(object $ctx, array $cfg): array
    {
        $dist = (float) ($cfg['parametros']['distancia_m'] ?? 300);
        $ref  = $this->referencia($ctx, (string) ($cfg['parametros']['referencia'] ?? 'caja'));
        $out  = [];
        $medias = DB::table('talento_work_order_media')->where($ctx->fk, $ctx->id)->get(['id', 'captured_lat', 'captured_lng', 'is_mock_location']);
        foreach ($medias as $m) {
            if ($m->is_mock_location) {
                $out[] = ['regla' => 'ubicacion', 'media_id' => $m->id, 'semaforo' => 'rojo',
                    'mensaje' => 'La foto se tomó con ubicación simulada (GPS falso).', 'resultado' => ['gps_simulado' => true]];
                continue;
            }
            if ($ref === null || $m->captured_lat === null || $m->captured_lng === null) {
                continue;
            }
            $d = $this->haversine((float) $m->captured_lat, (float) $m->captured_lng, $ref['lat'], $ref['lng']);
            if ($d > $dist) {
                $out[] = ['regla' => 'ubicacion', 'media_id' => $m->id, 'semaforo' => $this->semaforo($cfg['severidad']),
                    'mensaje' => sprintf('La foto se tomó a %d m de la %s (máximo permitido %d m).', round($d), $ref['nombre'], $dist),
                    'resultado' => ['distancia_m' => round($d), 'max_m' => $dist, 'referencia' => $ref['clave']]];
            }
        }

        return $out;
    }

    private function reglaGaleria(object $ctx, array $cfg): array
    {
        $out = [];
        if (! Schema::hasColumn('talento_work_order_media', 'origen_captura')) {
            return $out;
        }
        $ids = DB::table('talento_work_order_media')->where($ctx->fk, $ctx->id)->where('origen_captura', 'galeria')->pluck('id');
        foreach ($ids as $id) {
            $out[] = ['regla' => 'origen_galeria', 'media_id' => $id, 'semaforo' => $this->semaforo($cfg['severidad']),
                'mensaje' => 'La foto viene de la galería, no de la cámara en vivo.', 'resultado' => ['origen' => 'galeria']];
        }

        return $out;
    }

    // ── R2 (#1711): potencia con longitud de onda y calidad de foto ───────────

    /** Rango y coherencia 1490/1310; compara la bajada contra la potencia ESPERADA de la caja (PotenciaEsperadaCajaService). */
    private function reglaPotencia(object $ctx, array $cfg): array
    {
        $p = $cfg['parametros'];
        $cols = ['id', 'potencia_dbm'];
        $tieneNm = Schema::hasColumn('talento_work_order_media', 'longitud_onda_nm');
        if ($tieneNm) {
            $cols[] = 'longitud_onda_nm';
        }
        $filas = DB::table('talento_work_order_media')->where($ctx->fk, $ctx->id)->whereNotNull('potencia_dbm')->get($cols);
        if ($filas->isEmpty()) {
            return [];
        }
        $sem = $this->semaforo($cfg['severidad']);
        $out = [];
        $porOnda = [];
        foreach ($filas as $f) {
            $nm = $tieneNm && $f->longitud_onda_nm ? (int) $f->longitud_onda_nm : 1490; // sin dato: se trata como bajada
            $v = (float) $f->potencia_dbm;
            if (! in_array($nm, [1490, 1310], true)) {
                $out[] = ['regla' => 'potencia', 'media_id' => $f->id, 'semaforo' => $sem,
                    'mensaje' => "La lectura trae una longitud de onda que no corresponde ({$nm} nm); se esperan 1490 (bajada) o 1310 (subida).",
                    'resultado' => ['longitud_onda_nm' => $nm]];
                continue;
            }
            $porOnda[$nm] = $v;
            $min = (float) ($nm === 1490 ? $p['bajada_min'] : $p['subida_min']);
            $max = (float) ($nm === 1490 ? $p['bajada_max'] : $p['subida_max']);
            if ($v < $min || $v > $max) {
                $out[] = ['regla' => 'potencia', 'media_id' => $f->id, 'semaforo' => $sem,
                    'mensaje' => sprintf('La potencia a %d nm (%.2f dBm) está fuera del rango esperado (%.1f a %.1f dBm).', $nm, $v, $min, $max),
                    'resultado' => ['longitud_onda_nm' => $nm, 'dbm' => $v, 'min' => $min, 'max' => $max]];
                continue;
            }
            if ($nm === 1490 && ($esp = $this->esperadaCaja($ctx)) !== null) {
                $tol = (float) $p['tolerancia_db'];
                if ($v < $esp['min'] - $tol || $v > $esp['max'] + $tol) {
                    $out[] = ['regla' => 'potencia', 'media_id' => $f->id, 'semaforo' => $sem,
                        'mensaje' => sprintf('La potencia medida (%.2f dBm) se aleja de la esperada de la caja (%.2f a %.2f dBm, tolerancia %.1f dB).', $v, $esp['min'], $esp['max'], $tol),
                        'resultado' => ['dbm' => $v, 'esperada_min' => $esp['min'], 'esperada_max' => $esp['max'], 'tolerancia_db' => $tol]];
                }
            }
        }
        if (isset($porOnda[1490], $porOnda[1310]) && abs($porOnda[1490] - $porOnda[1310]) > (float) $p['diferencia_max_db']) {
            $out[] = ['regla' => 'potencia', 'media_id' => null, 'semaforo' => $sem,
                'mensaje' => sprintf('Las lecturas de 1490 y 1310 nm no son coherentes entre sí (%.2f y %.2f dBm).', $porOnda[1490], $porOnda[1310]),
                'resultado' => ['bajada' => $porOnda[1490], 'subida' => $porOnda[1310], 'diferencia_max_db' => (float) $p['diferencia_max_db']]];
        }

        return $out;
    }

    /** @return array{min:float,max:float}|null null si la caja no tiene potencia esperada calculable (no se inventa) */
    private function esperadaCaja(object $ctx): ?array
    {
        if (! $ctx->cajaId) {
            return null;
        }
        try {
            $r = app(\App\Modules\Addons\MapaRed\Services\PotenciaEsperadaCajaService::class)->calcular((int) $ctx->cajaId);
        } catch (\Throwable) {
            return null;
        }
        $v = array_filter(array_column($r['salidas'] ?? [], 'esperado_dbm'), 'is_numeric');

        return $v ? ['min' => (float) min($v), 'max' => (float) max($v)] : null;
    }

    /** @return array<int,array> por media_id: ['analisis'=>?array,'hash'=>?string] (guarda la huella si falta) */
    private function analizarFotos(object $ctx): array
    {
        $tieneHash = Schema::hasColumn('talento_work_order_media', 'foto_hash');
        $cols = ['id', 'file_path', 'evidence_type_id'] + ($tieneHash ? [3 => 'foto_hash'] : []);
        $calc = new EvidenciaFotoCalidad();
        $out = [];
        foreach (DB::table('talento_work_order_media')->where($ctx->fk, $ctx->id)->get($cols) as $m) {
            $ruta = $m->file_path ? \Illuminate\Support\Facades\Storage::disk('local')->path($m->file_path) : '';
            $a = $calc->analizar($ruta);
            $hash = $a['hash'] ?? ($tieneHash ? $m->foto_hash : null);
            if ($a && $tieneHash && $m->foto_hash !== $hash) {
                DB::table('talento_work_order_media')->where('id', $m->id)->update(['foto_hash' => $hash]);
            }
            $out[$m->id] = ['analisis' => $a, 'hash' => $hash];
        }

        return $out;
    }

    private function reglaFotoCalidad(array $fotos, array $cfg): array
    {
        $p = $cfg['parametros'];
        $sem = $this->semaforo($cfg['severidad']);
        $out = [];
        foreach ($fotos as $id => $f) {
            $a = $f['analisis'];
            if (! $a) {
                continue;
            }
            $problemas = [];
            if ($a['brillo'] < (float) $p['brillo_min']) {
                $problemas[] = 'oscura';
            }
            if ($a['brillo'] >= (float) $p['brillo_min'] && $a['nitidez'] < (float) $p['nitidez_min']) {
                $problemas[] = 'borrosa';
            }
            if (min($a['ancho'], $a['alto']) < (int) $p['min_lado_px'] || $a['banda_vacia'] > (float) $p['banda_vacia_max']) {
                $problemas[] = 'cortada';
            }
            if ($problemas) {
                $out[] = ['regla' => 'foto_calidad', 'media_id' => $id, 'semaforo' => $sem,
                    'mensaje' => 'La foto se ve ' . implode(' y ', $problemas) . '; conviene volver a tomarla.',
                    'resultado' => ['problemas' => $problemas, 'brillo' => $a['brillo'], 'nitidez' => $a['nitidez'], 'banda_vacia' => $a['banda_vacia'], 'ancho' => $a['ancho'], 'alto' => $a['alto']]];
            }
        }

        return $out;
    }

    /** Foto repetida en la misma orden o reutilizada de otra (huella perceptual). */
    private function reglaFotoRepetida(object $ctx, array $fotos, array $cfg): array
    {
        if (! Schema::hasColumn('talento_work_order_media', 'foto_hash')) {
            return [];
        }
        $max = (int) $cfg['parametros']['distancia_hash_max'];
        $sem = $this->semaforo($cfg['severidad']);
        $out = [];
        $otras = null;
        $ids = array_keys($fotos);
        foreach ($fotos as $id => $f) {
            if (! $f['hash']) {
                continue;
            }
            foreach ($ids as $otro) {
                if ($otro < $id && ($fotos[$otro]['hash'] ?? null) && EvidenciaFotoCalidad::distancia($f['hash'], $fotos[$otro]['hash']) <= $max) {
                    $out[] = ['regla' => 'foto_repetida', 'media_id' => $id, 'semaforo' => $sem,
                        'mensaje' => 'Esta foto es igual a otra de la misma orden.', 'resultado' => ['alcance' => 'misma_orden', 'otra_media_id' => $otro]];
                    continue 2;
                }
            }
            $otras ??= DB::table('talento_work_order_media')->whereNotNull('foto_hash')
                ->where(fn ($q) => $q->whereNull($ctx->fk)->orWhere($ctx->fk, '!=', $ctx->id))
                ->get(['id', 'foto_hash', 'work_order_id', 'tarea_id']);
            foreach ($otras as $o) {
                if (EvidenciaFotoCalidad::distancia($f['hash'], $o->foto_hash) <= $max) {
                    $out[] = ['regla' => 'foto_repetida', 'media_id' => $id, 'semaforo' => $sem,
                        'mensaje' => 'Esta foto ya se usó en otra orden.', 'resultado' => ['alcance' => 'otra_orden', 'otra_media_id' => $o->id]];
                    break;
                }
            }
        }

        return $out;
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────────

    /**
     * #1712: abre una alerta nueva (si esa regla+foto no está ya resuelta) con su bitácora.
     * Lo usa también la revisión con IA, que NO cierra las alertas de las reglas exactas.
     */
    public function abrirAlerta(string $origen, int $ordenId, array $h, ?int $actorId): ?int
    {
        // Una alerta ya autorizada/descartada de la misma regla y foto no se vuelve a abrir.
        $existe = DB::table('talento_evidencia_alertas')->where('origen', $origen)->where('orden_id', $ordenId)
            ->where('regla', $h['regla'])->where('media_id', $h['media_id'])->whereIn('estado', ['abierta', 'autorizada', 'descartada'])->exists();
        if ($existe) {
            return null;
        }
        $id = DB::table('talento_evidencia_alertas')->insertGetId([
            'origen' => $origen, 'orden_id' => $ordenId, 'media_id' => $h['media_id'], 'regla' => $h['regla'],
            'semaforo' => $h['semaforo'], 'mensaje' => $h['mensaje'], 'resultado' => json_encode($h['resultado']),
            'estado' => 'abierta', 'detectada_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        TalentoOrderEventRecorder::registrar($origen, $ordenId, 'evidencia_alerta', null, null, $actorId, $h['mensaje'],
            ['alerta_id' => $id, 'regla' => $h['regla'], 'semaforo' => $h['semaforo']]);

        return $id;
    }

    /** Abre las alertas nuevas y marca «corregida» las abiertas que ya no se detectan. */
    private function sincronizar(string $origen, int $ordenId, array $hallazgos, bool $completo, ?int $actorId): void
    {
        $abiertas = DB::table('talento_evidencia_alertas')->where('origen', $origen)->where('orden_id', $ordenId)
            ->where('estado', 'abierta')->get();
        $clave = fn ($regla, $media) => $regla . '|' . ($media ?? 0);
        $porClave = $abiertas->keyBy(fn ($a) => $clave($a->regla, $a->media_id));
        $vistas = [];

        foreach ($hallazgos as $h) {
            $k = $clave($h['regla'], $h['media_id']);
            $vistas[$k] = true;
            if ($porClave->has($k)) {
                DB::table('talento_evidencia_alertas')->where('id', $porClave[$k]->id)->update([
                    'semaforo' => $h['semaforo'], 'mensaje' => $h['mensaje'],
                    'resultado' => json_encode($h['resultado']), 'updated_at' => now(),
                ]);
                continue;
            }
            $this->abrirAlerta($origen, $ordenId, $h, $actorId);
        }

        foreach ($porClave as $k => $a) {
            if (isset($vistas[$k])) {
                continue;
            }
            // Las alertas de IA (#1712) las maneja EvidenciaIaService, no se cierran aquí; las externas, tampoco.
            if (str_starts_with($a->regla, 'ia_') || in_array($a->regla, self::REGLAS_EXTERNAS, true)) {
                continue;
            }
            // «evidencia_completa» solo se re-evalúa al cerrar; en una subida no se toca.
            if ($a->regla === 'evidencia_completa' && ! $completo) {
                continue;
            }
            DB::table('talento_evidencia_alertas')->where('id', $a->id)->update([
                'estado' => 'corregida', 'resuelta_at' => now(), 'resuelta_por' => $actorId, 'updated_at' => now(),
            ]);
            TalentoOrderEventRecorder::registrar($origen, $ordenId, 'evidencia_corregida', null, null, $actorId, null,
                ['alerta_id' => $a->id, 'regla' => $a->regla]);
        }
    }

    private function contexto(string $origen, int $ordenId): ?object
    {
        if ($origen === 'task') {
            $t = DB::table('tasks')->where('id', $ordenId)->first(['id', 'talento_type_id', 'caja_id', 'client_main_information_id']);
            if (! $t) return null;

            return (object) ['id' => $t->id, 'fk' => 'tarea_id', 'tipoId' => (int) $t->talento_type_id,
                'cajaId' => $t->caja_id, 'infoId' => $t->client_main_information_id, 'lat' => null, 'lng' => null];
        }
        $w = DB::table('talento_work_orders')->where('id', $ordenId)->first(['id', 'type_id', 'caja_id', 'client_id', 'latitude', 'longitude']);
        if (! $w) return null;
        $infoId = $w->client_id ? DB::table('client_main_information')->where('client_id', $w->client_id)->value('id') : null;

        return (object) ['id' => $w->id, 'fk' => 'work_order_id', 'tipoId' => (int) $w->type_id,
            'cajaId' => $w->caja_id, 'infoId' => $infoId, 'lat' => $w->latitude, 'lng' => $w->longitude];
    }

    /** Referencia de ubicación. 'caja' (por defecto) con respaldo del cliente y luego de la orden. */
    private function referencia(object $ctx, string $pref): ?array
    {
        $caja = function () use ($ctx) {
            if (! $ctx->cajaId || ! Schema::hasTable('mapared_layers')) return null;
            $l = DB::table('mapared_layers')->where('id', $ctx->cajaId)->first(['lat', 'lng']);
            return ($l && $l->lat !== null && $l->lng !== null) ? ['clave' => 'caja', 'nombre' => 'caja', 'lat' => (float) $l->lat, 'lng' => (float) $l->lng] : null;
        };
        $cliente = function () use ($ctx) {
            if (! $ctx->infoId) return null;
            $g = DB::table('client_main_information')->where('id', $ctx->infoId)
                ->selectRaw(\App\Modules\Core\Clientes\Models\ClientMainInformation::sqlCoordenadas().' AS punto')->value('punto');
            if (! $g || ! preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $g, $m)) return null;
            return ['clave' => 'cliente', 'nombre' => 'ubicación del cliente', 'lat' => (float) $m[1], 'lng' => (float) $m[2]];
        };
        $orden = fn () => ($ctx->lat && $ctx->lng) ? ['clave' => 'orden', 'nombre' => 'ubicación de la orden', 'lat' => (float) $ctx->lat, 'lng' => (float) $ctx->lng] : null;

        $cadena = $pref === 'cliente' ? [$cliente, $caja, $orden] : ($pref === 'orden' ? [$orden, $caja, $cliente] : [$caja, $cliente, $orden]);
        foreach ($cadena as $f) {
            if ($r = $f()) return $r;
        }

        return null;
    }

    /** Configuración efectiva: fila del tipo, luego fila general (ot_type_id null), luego defecto. */
    public function regla(int $tipoId, string $clave): array
    {
        $def = self::DEFECTOS[$clave];
        if (! Schema::hasTable('talento_evidencia_reglas')) {
            return $def;
        }
        $fila = DB::table('talento_evidencia_reglas')->where('regla', $clave)->where('ot_type_id', $tipoId)->first()
            ?? DB::table('talento_evidencia_reglas')->where('regla', $clave)->whereNull('ot_type_id')->first();
        if (! $fila) {
            return $def;
        }

        return [
            'activa' => (bool) $fila->activa,
            'severidad' => $fila->severidad ?: $def['severidad'],
            'parametros' => array_merge($def['parametros'], json_decode($fila->parametros ?? '[]', true) ?: []),
        ];
    }

    public function semaforo(string $severidad): string
    {
        return $severidad === 'bloquea' ? 'rojo' : 'amarillo';
    }

    private function haversine(float $la1, float $ln1, float $la2, float $ln2): float
    {
        $a = sin(deg2rad($la1 - $la2) / 2) ** 2 + cos(deg2rad($la2)) * cos(deg2rad($la1)) * sin(deg2rad($ln1 - $ln2) / 2) ** 2;

        return 6371000 * 2 * asin(sqrt($a));
    }
}

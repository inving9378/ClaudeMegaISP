<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IAPricingService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * #1712 (R3/F2) — Revisión de evidencia con IA de visión, SOLO ALERTA.
 *
 *  - Nunca modifica la orden, la evidencia ni al cliente: solo abre alertas (EvidenciaRevisionService::abrirAlerta).
 *  - La IA se usa SOLO por el módulo IA (clave `talento.evidencia_ia`); sin clientes HTTP ni llaves propias.
 *  - Privacidad: el texto leído (nombre, calle) NO se guarda ni se loguea; solo el resultado de la comparación.
 *  - Costo por foto en talento_evidencia_ia_usos; al llegar al tope mensual se deja de llamar a la IA
 *    (las reglas exactas de R1 siguen) y se deja el aviso a los administradores. Desde el 10-dic-2026 el tope es 0 por
 *    default = sin tope (TALENTO_EVIDENCIA_IA_TOPE_USD lo vuelve a poner).
 *  - Interruptor general `config('talento.evidencia_ia.enabled')`, apagado por default.
 */
class EvidenciaIaService
{
    public const CLAVE_IA = 'talento.evidencia_ia';

    /** «Empresarial» = pyme + dedicado; «negocio» queda aparte (decisión de Irving en #1715). */
    private const FACHADA_DE_TIPO = ['residencial' => 'residencial', 'negocio' => 'negocio', 'pyme' => 'empresarial', 'dedicado' => 'empresarial'];

    /** 14-dic-2026: diferencia entre el medidor de la foto y lo escrito que se toma como redondeo. */
    private const TOLERANCIA_MEDIDOR_DB = 0.1;

    public function __construct(private EvidenciaRevisionService $reglas) {}

    public function activa(): bool
    {
        return (bool) config('talento.evidencia_ia.enabled') && Schema::hasTable('talento_evidencia_ia_usos');
    }

    /** @return array{activa:bool, mes:string, gastado_usd:float, tope_usd:float, tope_alcanzado:bool, aviso_admin:bool} */
    public function estadoGasto(): array
    {
        $mes = now()->format('Y-m');
        $tope = (float) config('talento.evidencia_ia.tope_mensual_usd', 0); // 0 = sin tope
        $gastado = Schema::hasTable('talento_evidencia_ia_usos')
            ? (float) DB::table('talento_evidencia_ia_usos')->where('mes', $mes)->where('tipo', 'foto')->sum('costo_usd') : 0.0;

        return [
            'activa' => $this->activa(), 'mes' => $mes, 'gastado_usd' => round($gastado, 4), 'tope_usd' => $tope,
            'tope_alcanzado' => $tope > 0 && $gastado >= $tope,
            'aviso_admin' => Schema::hasTable('talento_evidencia_ia_usos')
                && DB::table('talento_evidencia_ia_usos')->where('mes', $mes)->where('tipo', 'tope_alcanzado')->exists(),
        ];
    }

    /** Revisa las fotos de la orden que aún no pasaron por la IA. Nunca lanza. @return int alertas abiertas */
    public function revisar(string $origen, int $ordenId, ?int $actorId = null): int
    {
        try {
            return $this->revisarInterno($origen, $ordenId, $actorId);
        } catch (\Throwable $e) {
            Log::warning('Revisión de evidencia con IA falló (#1712): ' . $e->getMessage());

            return 0;
        }
    }

    private function revisarInterno(string $origen, int $ordenId, ?int $actorId): int
    {
        if (! $this->activa() || ! Schema::hasTable('talento_evidencia_alertas')) {
            return 0;
        }
        $fk = $origen === 'task' ? 'tarea_id' : 'work_order_id';
        $tipoOrden = $origen === 'task'
            ? (int) DB::table('tasks')->where('id', $ordenId)->value('talento_type_id')
            : (int) DB::table('talento_work_orders')->where('id', $ordenId)->value('type_id');

        $hechas = DB::table('talento_evidencia_ia_usos')->where('origen', $origen)->where('orden_id', $ordenId)
            ->where('tipo', 'foto')->pluck('media_id')->all();
        $medias = DB::table('talento_work_order_media as m')
            ->leftJoin('talento_evidence_types as et', 'et.id', '=', 'm.evidence_type_id')
            ->where("m.$fk", $ordenId)->whereNotIn('m.id', $hechas ?: [0])
            ->orderBy('m.id')->limit((int) config('talento.evidencia_ia.max_fotos_por_revision', 8))
            ->get(['m.id', 'm.type', 'm.file_path', 'et.name as evidencia', 'm.potencia_dbm', 'et.es_lectura_dbm']);

        $cliente = $this->cliente($origen, $ordenId);
        $abiertas = 0;
        foreach ($medias as $m) {
            if ($this->estadoGasto()['tope_alcanzado']) {
                $this->avisarTope();
                break;
            }
            $rol = $this->rolDeFoto($m);
            $ver = array_filter([
                'foto'      => $this->reglas->regla($tipoOrden, 'ia_foto_correcta')['activa'],
                'titular'   => $rol === 'titular' && $this->reglas->regla($tipoOrden, 'ia_titular')['activa'],
                'direccion' => in_array($rol, ['fachada', 'domicilio'], true) && $this->reglas->regla($tipoOrden, 'ia_direccion')['activa'],
                'fachada'   => $rol === 'fachada' && $this->reglas->regla($tipoOrden, 'ia_fachada')['activa'],
                // 14-dic-2026: la foto de la lectura dBm: qué número marca el medidor.
                'medidor'   => ! empty($m->es_lectura_dbm) && $m->potencia_dbm !== null && $this->reglas->regla($tipoOrden, 'ia_medidor')['activa'],
            ]);
            if (! $ver) {
                continue;
            }
            $r = $this->preguntar($m, $rol, array_keys($ver), $origen, $ordenId);
            if ($r === null) {
                continue;
            }
            foreach ($this->hallazgos($m, $rol, $r, $cliente, $tipoOrden, array_keys($ver)) as $h) {
                if ($this->reglas->abrirAlerta($origen, $ordenId, $h, $actorId)) {
                    $abiertas++;
                    // 14-dic-2026: el medidor no dice lo que escribió el técnico: se le reporta directo al supervisor.
                    if ($h['regla'] === 'ia_medidor') {
                        app(AvisoPotenciaCaja::class)->avisar($origen, $ordenId, AvisoPotenciaCaja::MOTIVO_MEDIDOR, $h['mensaje'], $actorId);
                    }
                }
            }
        }

        return $abiertas;
    }

    /** Qué papel juega la foto: titular (INE), fachada, domicilio (comprobante) u otra. */
    private function rolDeFoto(object $m): string
    {
        $txt = mb_strtolower(($m->type ?? '') . ' ' . ($m->evidencia ?? ''));
        if (str_contains($txt, 'ine_front')) return 'titular';
        if (preg_match('/fachada|facade/u', $txt)) return 'fachada';
        if (str_contains($txt, 'proof_address') || str_contains($txt, 'domicilio')) return 'domicilio';

        return 'otra';
    }

    private function preguntar(object $m, string $rol, array $verificar, string $origen, int $ordenId): ?array
    {
        $path = in_array($m->type, \App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia::SENSITIVE_TYPES, true)
            ? Crypt::decryptString($m->file_path) : $m->file_path;
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }
        $mime = Storage::disk('local')->mimeType($path) ?: 'image/jpeg';
        $esperado = trim((string) ($m->evidencia ?: $m->type));

        $sistema = 'Eres un revisor de evidencia fotográfica de instalaciones de telecomunicaciones. '
            . 'Responde SOLO un objeto JSON, sin texto extra. NUNCA inventes: si algo no se lee o no se ve con claridad, '
            . 'usa null y confianza "baja". Ante la duda, confianza "baja".';
        $pide = ['"foto_corresponde": true|false|null, "foto_confianza": "alta|media|baja"'];
        if (in_array('titular', $verificar, true)) {
            $pide[] = '"nombre_completo": texto tal como aparece en la identificación o null, "nombre_confianza": "alta|media|baja"';
        }
        if (in_array('direccion', $verificar, true)) {
            $pide[] = '"calle": calle visible o null, "numero": número exterior visible o null, "direccion_confianza": "alta|media|baja"';
        }
        if (in_array('fachada', $verificar, true)) {
            $pide[] = '"tipo_fachada": "residencial|negocio|empresarial|null", "fachada_confianza": "alta|media|baja"';
        }
        if (in_array('medidor', $verificar, true)) {
            $pide[] = '"medidor_dbm": el número en dBm que muestra la pantalla del medidor de potencia (negativo, p. ej. -21.35) o null, "medidor_confianza": "alta|media|baja"';
        }
        $msg = "La foto debería corresponder a: «{$esperado}» (por ejemplo ONU, drop, fachada, etiqueta o medición). "
            . 'Devuelve un JSON con estas claves: ' . implode('; ', $pide) . '.';

        $r = $this->llamarIa($msg, $mime, base64_encode(Storage::disk('local')->get($path)), $sistema);
        $this->medir($origen, $ordenId, (int) $m->id, $r);

        return IA::json((string) ($r['texto'] ?? ''));
    }

    /** Único punto que llama a la IA (módulo IA, clave talento.evidencia_ia); las pruebas lo sustituyen por un simulado. */
    protected function llamarIa(string $mensaje, string $mime, string $base64, string $sistema): array
    {
        // 10-dic-2026: los modelos nuevos (Claude Haiku 5.5, Opus 5.5…) razonan antes de contestar y ese razonamiento cuenta dentro de max_tokens; con poco margen la respuesta salía cortada.
        return IA::enviar(self::CLAVE_IA, $mensaje, [['mime' => $mime, 'data' => $base64]], $sistema, [], ['max_tokens' => 2048]);
    }

    private function medir(string $origen, int $ordenId, int $mediaId, array $r): void
    {
        $in = (int) ($r['tokens_input'] ?? 0);
        $out = (int) ($r['tokens_output'] ?? 0);
        $modelo = (string) ($r['modelo'] ?? '');
        DB::table('talento_evidencia_ia_usos')->insert([
            'mes' => now()->format('Y-m'), 'origen' => $origen, 'orden_id' => $ordenId, 'media_id' => $mediaId, 'tipo' => 'foto',
            'modelo' => $modelo, 'tokens_input' => $in, 'tokens_output' => $out,
            'costo_usd' => app(IAPricingService::class)->calcularCosto($modelo, $in, $out), 'created_at' => now(),
        ]);
    }

    /** Deja el aviso a los administradores una sola vez por mes (lo muestra el estado del gasto y el log). */
    private function avisarTope(): void
    {
        $mes = now()->format('Y-m');
        if (DB::table('talento_evidencia_ia_usos')->where('mes', $mes)->where('tipo', 'tope_alcanzado')->exists()) {
            return;
        }
        DB::table('talento_evidencia_ia_usos')->insert(['mes' => $mes, 'tipo' => 'tope_alcanzado', 'created_at' => now()]);
        Log::warning('Tope mensual de la IA de visión de evidencia alcanzado (#1712): se deja de llamar a la IA; las reglas exactas siguen.');
    }

    /** @return array<int, array> hallazgos en el formato de EvidenciaRevisionService */
    private function hallazgos(object $m, string $rol, array $r, ?object $cliente, int $tipoOrden, array $verificar): array
    {
        $out = [];
        $nuevo = fn (string $regla, string $semaforo, string $mensaje, array $res) =>
            ['regla' => $regla, 'media_id' => $m->id, 'semaforo' => $semaforo, 'mensaje' => $mensaje, 'resultado' => $res];
        $conf = fn ($k) => in_array($r[$k] ?? 'baja', ['alta', 'media', 'baja'], true) ? $r[$k] : 'baja';
        $sev = fn (string $regla) => $this->reglas->semaforo($this->reglas->regla($tipoOrden, $regla)['severidad']);

        // (e) la foto corresponde a lo solicitado. Con confianza baja NO se alerta: ante la duda, no se acusa.
        if (in_array('foto', $verificar, true) && ($r['foto_corresponde'] ?? null) === false && $conf('foto_confianza') !== 'baja') {
            $out[] = $nuevo('ia_foto_correcta', $sev('ia_foto_correcta'), 'La foto no parece corresponder a la evidencia solicitada. Revísala.',
                ['confianza' => $conf('foto_confianza')]);
        }
        // (g) titular: se compara y NO se guarda el texto leído.
        if (in_array('titular', $verificar, true) && $cliente && ! empty($r['nombre_completo'])) {
            $p = $this->coincidenciaNombre((string) $r['nombre_completo'], $cliente->nombre);
            if ($p < 0.75 && $conf('nombre_confianza') !== 'baja') {
                $out[] = $nuevo('ia_titular', $sev('ia_titular'), 'El nombre de la identificación no coincide con el titular registrado.',
                    ['coincidencia' => round($p, 2), 'confianza' => $conf('nombre_confianza')]);
            }
        }
        // (f) dirección: número y calle visibles contra lo registrado; no se guarda el texto leído.
        if (in_array('direccion', $verificar, true) && $cliente && ($cliente->calle || $cliente->numero)) {
            $calleOk = empty($r['calle']) || ! $cliente->calle || $this->coincidenciaNombre((string) $r['calle'], $cliente->calle) >= 0.6;
            $numOk = empty($r['numero']) || ! $cliente->numero || $this->norm((string) $r['numero']) === $this->norm($cliente->numero);
            if ((! $calleOk || ! $numOk) && $conf('direccion_confianza') !== 'baja') {
                $out[] = $nuevo('ia_direccion', $sev('ia_direccion'), 'La calle o el número visibles no coinciden con la dirección registrada.',
                    ['calle_coincide' => $calleOk, 'numero_coincide' => $numOk, 'confianza' => $conf('direccion_confianza')]);
            }
        }
        // (i) 14-dic-2026: el número del medidor contra lo que escribió el técnico (se tolera el redondeo, 0.1 dB).
        if (in_array('medidor', $verificar, true) && $m->potencia_dbm !== null && is_numeric($r['medidor_dbm'] ?? null)
            && $conf('medidor_confianza') !== 'baja') {
            $leido = round((float) $r['medidor_dbm'], 2);
            $escrito = round((float) $m->potencia_dbm, 2);
            if ($leido < 0 && abs($leido - $escrito) > self::TOLERANCIA_MEDIDOR_DB) {
                $out[] = $nuevo('ia_medidor', $sev('ia_medidor'),
                    "La foto del medidor marca {$leido} dBm y el técnico escribió {$escrito} dBm.",
                    ['leido_dbm' => $leido, 'escrito_dbm' => $escrito, 'confianza' => $conf('medidor_confianza')]);
            }
        }
        // (h) fachada: solo SUGERENCIA con su duda; nunca cambia la bandera del cliente.
        if (in_array('fachada', $verificar, true) && $cliente && in_array($r['tipo_fachada'] ?? null, ['residencial', 'negocio', 'empresarial'], true)) {
            $registrado = self::FACHADA_DE_TIPO[$cliente->tipo] ?? null;
            if ($registrado && $registrado !== $r['tipo_fachada'] && $conf('fachada_confianza') !== 'baja') {
                $out[] = $nuevo('ia_fachada', $sev('ia_fachada'),
                    "Sugerencia: la fachada parece de tipo {$r['tipo_fachada']} y el cliente está registrado como {$registrado}. Solo es una sugerencia; no se cambió nada.",
                    ['sugerida' => $r['tipo_fachada'], 'registrado' => $registrado, 'confianza' => $conf('fachada_confianza')]);
            }
        }

        return $out;
    }

    private function cliente(string $origen, int $ordenId): ?object
    {
        $clientId = $origen === 'task'
            ? DB::table('tasks')->where('id', $ordenId)->value('client_main_information_id')
            : DB::table('talento_work_orders')->where('id', $ordenId)->value('client_id');
        $q = DB::table('client_main_information as c')
            ->leftJoin('client_additional_information as a', 'a.client_id', '=', 'c.client_id');
        $cols = ['c.name', 'c.father_last_name', 'c.mother_last_name', 'c.street', 'c.external_number'];
        if (Schema::hasColumn('client_additional_information', 'tipo_cliente')) {
            $cols[] = 'a.tipo_cliente';
        }
        $fila = $origen === 'task' ? $q->where('c.id', $clientId)->first($cols) : $q->where('c.client_id', $clientId)->first($cols);
        if (! $fila) {
            return null;
        }

        return (object) [
            'nombre' => trim("{$fila->name} {$fila->father_last_name} {$fila->mother_last_name}"),
            'calle' => $fila->street, 'numero' => $fila->external_number, 'tipo' => $fila->tipo_cliente ?? null,
        ];
    }

    /** Minúsculas, sin acentos ni signos. */
    private function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** Fracción de las palabras del registrado que aparecen en lo leído (sin acentos, sin importar el orden). */
    public function coincidenciaNombre(string $leido, string $registrado): float
    {
        $a = array_filter(explode(' ', $this->norm($registrado)), fn ($t) => strlen($t) > 1);
        $b = explode(' ', $this->norm($leido));
        if (! $a) {
            return 1.0;
        }

        return count(array_intersect($a, $b)) / count($a);
    }
}

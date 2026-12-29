<?php

namespace App\Modules\Addons\VoIP\Services;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Support\Carbon;

/**
 * Estado REAL de cada troncal en Asterisk, en palabras de la pantalla.
 *
 * Una sola consulta a la consola (`pjsip show registrations`), que contesta al instante aun con
 * la central saturada. Antes cada troncal pedía `PJSIPShowRegistrationsOutbound` por AMI: con
 * el ataque SIP del 3-dic esa acción no devolvía nada en 12 s y la pantalla decía «Sin bloque
 * en Asterisk» de una troncal que sí estaba registrada.
 *
 * Si no está registrada, el motivo sale del log de Asterisk (lo último que dijo de esa
 * registración): el proveedor no contesta, rechazó la contraseña, etc.
 *
 * Estados: registrada · registrando · rechazada · cargando · sin_cargar · por_ip · inactiva · sin_central
 */
class EstadoTroncales
{
    /** Cuánto del final del log de Asterisk se lee para buscar el motivo (bytes). */
    private const COLA_LOG = 6 * 1024 * 1024;

    /** @param  string|null  $rutaLog  solo para pruebas; por omisión, el log de Asterisk */
    public function __construct(private AmiClient $ami, private ?string $rutaLog = null) {}

    /**
     * @param  iterable<Troncal>  $troncales
     * @return array<int, array{estado: string, texto: string, detalle: ?string, vence_en: ?int}>
     */
    public function de(iterable $troncales): array
    {
        $troncales = collect($troncales);
        $conRegistro = $troncales->filter(fn (Troncal $t) => $t->activo && $t->tipo === 'registro');

        $registros = [];
        $sinCentral = null;
        if ($conRegistro->isNotEmpty()) {
            try {
                $registros = self::leerRegistraciones($this->ami->comando('pjsip show registrations'));
            } catch (\Throwable $e) {
                $sinCentral = $e->getMessage();
            }
        }
        $pendiente = AsteriskProvisioningService::pendienteDesde(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES);
        $motivos = $conRegistro->isNotEmpty() && $sinCentral === null ? $this->motivosDelLog($conRegistro) : [];

        $estados = [];
        foreach ($troncales as $t) {
            $estados[$t->id] = $this->estadoDe($t, $registros, $motivos, $sinCentral, $pendiente);
        }

        return $estados;
    }

    private function estadoDe(Troncal $t, array $registros, array $motivos, ?string $sinCentral, ?Carbon $pendiente): array
    {
        if (! $t->activo) {
            return self::estado('inactiva', 'Apagada', 'No está en Asterisk: no hace ni recibe llamadas.');
        }
        if ($t->tipo !== 'registro') {
            return $t->provisionado_at
                ? self::estado('por_ip', 'Lista (por IP)', "No se registra: Asterisk acepta y manda llamadas a {$t->host}.")
                : self::estado('sin_cargar', 'Sin cargar', 'Todavía no está en Asterisk. Pulsa «Aplicar en Asterisk».');
        }
        if ($sinCentral !== null) {
            return self::estado('sin_central', 'Sin respuesta de Asterisk', "No se pudo preguntar a la central: {$sinCentral}");
        }

        $reg = $registros["trunk_reg_{$t->id}"] ?? null;
        if ($reg === null) {
            if ($pendiente === null) {
                return self::estado('sin_cargar', 'Sin cargar', 'Asterisk no la tiene. Pulsa «Aplicar en Asterisk»; si sigue así, «Sincronizar con Asterisk» en Extensiones.');
            }
            $minutos = (int) $pendiente->diffInMinutes(now());

            // Pasado un rato no se promete que «ya casi»: se dice cuánto lleva y qué hacer.
            return $minutos < AsteriskProvisioningService::MINUTOS_CARGANDO
                ? self::estado('cargando', 'Cargando en Asterisk…', 'Asterisk la está cargando; con la central saturada puede tardar un par de minutos. Se revisa sola cada minuto.')
                : self::estado('sin_cargar', 'Sin cargar', "Asterisk lleva {$minutos} min sin poder cargarla (sigue ocupado; se reintenta cada minuto). Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.");
        }

        $motivo = $motivos[$t->id] ?? null;
        // Mientras intenta, solo cuenta un fallo reciente y posterior a la última vez que se aplicó la
        // troncal: uno de antes habla de lo que tenía antes (p. ej. la contraseña que se acaba de
        // corregir) y hacía creer que el cambio no había servido.
        $desdeAplicada = $t->provisionado_at?->diffInSeconds(now());
        $reciente = $motivo && $motivo['hace'] !== null && $motivo['hace'] <= 300
            && ($desdeAplicada === null || $motivo['hace'] < $desdeAplicada);

        return match ($reg['estado']) {
            'Registered' => self::estado('registrada', 'Registrada', "El proveedor la aceptó ({$reg['servidor']}).", $reg['vence_en']),
            'Rejected', 'Stopped' => self::estado('rechazada', 'Rechazada', $motivo['texto'] ?? 'El proveedor no la aceptó. Revisa usuario y contraseña.'),
            default => $reciente
                ? self::estado('rechazada', 'No registra', $motivo['texto'] . ' Asterisk lo vuelve a intentar cada minuto.')
                : self::estado('registrando', 'Registrando…', 'Asterisk ya la cargó y está pidiendo el registro al proveedor.'),
        };
    }

    private static function estado(string $estado, string $texto, ?string $detalle, ?int $venceEn = null): array
    {
        return ['estado' => $estado, 'texto' => $texto, 'detalle' => $detalle, 'vence_en' => $venceEn];
    }

    /**
     * `pjsip show registrations` → [trunk_reg_N => [estado, servidor, vence_en]].
     *
     * @return array<string, array{estado: string, servidor: string, vence_en: ?int}>
     */
    public static function leerRegistraciones(string $salida): array
    {
        $registros = [];
        foreach (preg_split('/\r?\n/', $salida) as $linea) {
            if (preg_match('/^\s*(\S+?)\/(\S+)\s+\S+\s+(Registered|Unregistered|Rejected|Stopped)\b(?:\s+\(exp\.\s*(\d+)s( ago)?\))?/', $linea, $m)) {
                // «exp. 40s» = su siguiente intento es en 40 s; «exp. 40s ago» = le tocaba hace 40 s
                // (hay un envío esperando respuesta, o ya no hay nada programado).
                $vencido = isset($m[5]);
                $registros[$m[1]] = [
                    'estado'      => $m[3],
                    'servidor'    => $m[2],
                    'vence_en'    => isset($m[4]) && ! $vencido ? (int) $m[4] : null,
                    'vencio_hace' => $vencido ? (int) $m[4] : null,
                ];
            }
        }

        return $registros;
    }

    /**
     * Lo último que dijo Asterisk de la registración de cada troncal, traducido.
     *
     * @return array<int, array{texto: string, hace: ?int}>  hace = segundos desde esa línea
     */
    private function motivosDelLog($troncales): array
    {
        // Con un ataque el log es casi todo intentos de registro ajenos: se quitan al leer.
        $log = LogAsterisk::cola(self::COLA_LOG, fn ($l) => str_contains($l, 'res_pjsip_outbound_registration'), $this->rutaLog);
        $motivos = [];
        foreach ($troncales as $t) {
            $cliente = "sip:{$t->usuario}@{$t->host}";
            for ($i = count($log->lineas) - 1; $i >= 0; $i--) {
                if (str_contains($log->lineas[$i], $cliente)) {
                    $motivos[$t->id] = ['texto' => self::traducirMotivo($log->lineas[$i]), 'hace' => $log->hace($log->lineas[$i])];
                    break;
                }
            }
        }

        return $motivos;
    }

    /** Traduce una línea del log de Asterisk sobre una registración que falló. */
    public static function traducirMotivo(string $linea): string
    {
        if (str_contains($linea, 'No response received')) {
            return 'El proveedor no contesta: revisa el host y el puerto, y que el servidor tenga salida a internet.';
        }
        if (preg_match("/response '(\\d{3})'/", $linea, $m)) {
            $codigo = (int) $m[1];

            return match (true) {
                in_array($codigo, [401, 403, 407], true) => "El proveedor rechazó el usuario o la contraseña (código {$codigo}).",
                $codigo === 404 => 'El proveedor no reconoce ese usuario (código 404).',
                $codigo >= 500 => "El proveedor está fallando (código {$codigo}).",
                default => "El proveedor respondió con el código {$codigo}.",
            };
        }
        if (stripos($linea, 'resolve') !== false || stripos($linea, 'DNS') !== false) {
            return 'No se encontró el host del proveedor (DNS): revisa que esté bien escrito.';
        }

        return 'Asterisk reportó: ' . trim(preg_replace('/^\[[^\]]*\]\s*\S+\s*/', '', $linea));
    }
}

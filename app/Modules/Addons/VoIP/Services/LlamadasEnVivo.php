<?php

namespace App\Modules\Addons\VoIP\Services;

use App\Modules\Core\Voice\AmiClient;

/**
 * ¿Ese número está ahora mismo en una llamada del teléfono de esta persona? (12-dic, auditoría)
 *
 * La ventana del teléfono pide la ficha del cliente con solo un número. Quien no tiene permiso de
 * ver clientes solo la recibe si de verdad está hablando con ese número: se le pregunta a la central
 * (AMI CoreShowChannels, solo lectura) por los canales de SUS extensiones.
 */
class LlamadasEnVivo
{
    public function __construct(private ?AmiClient $ami = null)
    {
    }

    /**
     * @param  list<string>  $extensiones  números de las extensiones de la persona (son su endpoint PJSIP)
     * @return bool|null  null = no se pudo preguntar a la central
     */
    public function numeroEnLlamadaDe(array $extensiones, string $numero): ?bool
    {
        $llamada = $this->llamadaDe($extensiones, $numero);

        return $llamada === null ? null : $llamada !== false;
    }

    /**
     * La llamada de esas extensiones con $numero, si la hay ahora mismo.
     *
     * @param  list<string>  $extensiones
     * @param  float|null  $espera  tope en segundos para preguntar (AmiClient::conEspera); null = el de siempre
     * @return array{externo: string}|false|null  externo = el canal de la troncal (el del cliente); false = no
     *                                            hay; null = no se pudo preguntar a la central
     */
    public function llamadaDe(array $extensiones, string $numero, ?float $espera = null): array|false|null
    {
        if ($extensiones === []) {
            return false;
        }
        try {
            $crudo = $this->preguntar('CoreShowChannels', [], true, $espera);
        } catch (\Throwable) {
            return null;
        }
        if (! str_contains($crudo, 'Response: Success')) {
            return null;
        }

        return self::buscar($crudo, $extensiones, $numero) ?? false;
    }

    /** Una variable de un canal vivo (Getvar, solo lectura); null si no la tiene o no se pudo leer. */
    public function variable(string $canal, string $variable, ?float $espera = null): ?string
    {
        if (! preg_match('#^PJSIP/[A-Za-z0-9_.\-]+-[0-9a-f]+$#', $canal) || ! preg_match('/^[A-Z_]+$/', $variable)) {
            return null;
        }
        try {
            $crudo = $this->preguntar('Getvar', ['Channel' => $canal, 'Variable' => $variable], false, $espera);
        } catch (\Throwable) {
            return null;
        }
        if (! str_contains($crudo, 'Response: Success') || ! preg_match('/^Value:\s?(.*)$/m', $crudo, $m)) {
            return null;
        }
        $valor = trim($m[1]);

        return $valor === '' ? null : $valor;
    }

    /** Compatibilidad: ¿hay llamada? (la regla está en buscar()). */
    public static function hayLlamada(string $crudo, array $extensiones, string $numero): bool
    {
        return self::buscar($crudo, $extensiones, $numero) !== null;
    }

    /**
     * En la respuesta de CoreShowChannels, la llamada de esas extensiones con $numero. Revisión del 12-dic:
     *  - El canal que la central abre HACIA el teléfono (Dial o una cola: Application AppDial/AppQueue) cuenta
     *    con quien llama o con quién está conectado, aunque siga sonando: la ventana sale al timbrar.
     *  - El canal que el propio teléfono abrió (marcó él) solo cuenta si ya está unido a la otra parte
     *    (BridgeId): antes bastaba marcar el número y colgar, o marcar uno que la central rechaza, para ver la
     *    ficha de cualquiera. Ahí cuenta con quién está conectado o lo que marcó; su propio CallerID no.
     *  - Y en los dos casos, en esa llamada (mismo Linkedid) tiene que haber una troncal: una llamada entre
     *    teléfonos de la casa no trae a un cliente, y una extensión sin CallerID fijo manda el que quiera.
     *
     * @return array{externo: string}|null
     */
    public static function buscar(string $crudo, array $extensiones, string $numero): ?array
    {
        $extensiones = array_map('strval', $extensiones);
        $canales = self::canales($crudo);
        foreach ($canales as $c) {
            if (! preg_match('#^PJSIP/(.+)-[0-9a-f]+$#i', $c['Channel'] ?? '', $m) || ! in_array($m[1], $extensiones, true)) {
                continue;
            }
            $haciaElTelefono = in_array($c['Application'] ?? '', self::HACIA_EL_TELEFONO, true);
            if (! $haciaElTelefono && trim($c['BridgeId'] ?? '') === '') {
                continue;
            }
            $campos = $haciaElTelefono ? ['CallerIDNum', 'ConnectedLineNum'] : ['ConnectedLineNum', 'Exten'];
            $coincide = false;
            foreach ($campos as $campo) {
                $coincide = $coincide || self::mismoNumero($c[$campo] ?? '', $numero);
            }
            if (! $coincide) {
                continue;
            }
            $externo = self::troncalDe($canales, (string) ($c['Linkedid'] ?? ''));
            if ($externo !== null) {
                return ['externo' => $externo];
            }
        }

        return null;
    }

    /** Lo que corre en el canal que la central abre hacia un teléfono (Dial y colas). */
    private const HACIA_EL_TELEFONO = ['AppDial', 'AppDial2', 'AppQueue'];

    /** El canal de una troncal (servnet, trunk_N: no son solo dígitos como una extensión) en esa llamada. */
    private static function troncalDe(array $canales, string $linkedid): ?string
    {
        if ($linkedid === '') {
            return null;
        }
        foreach ($canales as $c) {
            if (($c['Linkedid'] ?? '') === $linkedid
                && preg_match('#^PJSIP/([^/]+)-[0-9a-f]+$#i', $c['Channel'] ?? '', $m) && ! ctype_digit($m[1])) {
                return $c['Channel'];
            }
        }

        return null;
    }

    /** @return list<array<string, string>> un arreglo de campos por cada evento CoreShowChannel */
    private static function canales(string $crudo): array
    {
        $canales = [];
        foreach (preg_split("/\r?\n\r?\n/", $crudo) as $bloque) {
            $campos = [];
            foreach (preg_split("/\r?\n/", $bloque) as $linea) {
                if (preg_match('/^([A-Za-z]+):\s?(.*)$/', $linea, $m)) {
                    $campos[$m[1]] = trim($m[2]);
                }
            }
            if (($campos['Event'] ?? '') === 'CoreShowChannel') {
                $canales[] = $campos;
            }
        }

        return $canales;
    }

    private function ami(): AmiClient
    {
        return $this->ami ?? app(AmiClient::class);
    }

    private function preguntar(string $accion, array $datos, bool $lista, ?float $espera): string
    {
        $ami = $this->ami();
        $que = fn (AmiClient $a) => $a->send($accion, $datos, $lista);

        return $espera === null ? $que($ami) : $ami->conEspera($espera, $que);
    }

    /** Mismo número aunque uno traiga lada (+52, 52) o espacios: se comparan los últimos 10 dígitos. */
    public static function mismoNumero(string $a, string $b): bool
    {
        $a = preg_replace('/\D/', '', $a);
        $b = preg_replace('/\D/', '', $b);
        if (strlen($a) < 7 || strlen($b) < 7) {
            return false;
        }

        return strlen($a) >= 10 && strlen($b) >= 10 ? substr($a, -10) === substr($b, -10) : $a === $b;
    }
}

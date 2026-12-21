<?php

namespace App\Modules\Core\Voice;

use Illuminate\Support\Facades\Cache;

/**
 * El historial SIP de Asterisk (`pjsip set history`): la conversación de la central con el proveedor,
 * que es donde se ve por qué rechazó una llamada (Asterisk no lo escribe en messages.log).
 *
 * 21-dic: el Sandbox de Campañas lo enciende solo en cada prueba. Como lo pueden usar varios a la vez
 * (dos pruebas seguidas, o el «Diagnóstico» de VoIP), cada quien se apunta con usar() y se borra con
 * soltar(): se vacía solo si nadie más lo está usando y se apaga cuando ya nadie lo usa. Encendido guarda
 * en memoria todo el tráfico de la central, así que nunca se queda así: si quien lo pidió se cae, o la
 * central no confirma que se apagó, lo apaga apagarSiVencio() (cron).
 *
 * Los comandos van dentro del mismo candado que la lista: si no, el «off» de una prueba que termina podía
 * llegar después del «on» de la que empieza.
 */
class HistorialSip
{
    private const USOS = 'asterisk.historial_sip.usos';

    /** Segundos para cada comando de encender y apagar: una central lenta no detiene la llamada. */
    private const ESPERA = 2.0;

    /** Mensajes que se guardan de una llamada (con repeticiones, una normal no pasa de 15). */
    private const MAX_MENSAJES = 30;

    public function __construct(private AmiClient $ami)
    {
    }

    /**
     * Empieza a grabar para $quien, a lo más $segundos.
     *
     * @throws \RuntimeException si la central no confirma que está grabando
     */
    public function usar(string $quien, int $segundos): void
    {
        $this->conCandado(function () use ($quien, $segundos) {
            $otros = array_diff_key(self::vigentes(self::usos()), [$quien => 0]);
            // Primero se apunta y luego se enciende: si algo falla en medio, el cron sabe que hay que apagarlo.
            self::anotar($otros + [$quien => time() + $segundos]);
            if ($otros === []) {
                $this->mandar('clear', 'cleared');
            }
            $this->mandar('on', 'enabled');
        });
    }

    /**
     * $quien ya terminó: si nadie más lo usa, se apaga. Lo grabado se queda para leerlo hasta la siguiente
     * vez, salvo con $vaciar.
     */
    public function soltar(string $quien, bool $vaciar = false): void
    {
        $this->conCandado(function () use ($quien, $vaciar) {
            $quedan = array_diff_key(self::vigentes(self::usos()), [$quien => 0]);
            if ($quedan === []) {
                // Mientras la central no confirme, queda anotado como vencido y el cron lo vuelve a intentar.
                self::anotar(['por-apagar' => 0]);
                $this->mandar('off', 'disabled');
                if ($vaciar) {
                    $this->mandar('clear', 'cleared');
                }
            }
            self::anotar($quedan);
        });
    }

    /** Cron: si a alguien se le pasó el plazo o quedó sin apagar, se apaga. No le habla a la central si no hace falta. */
    public function apagarSiVencio(): void
    {
        $usos = self::usos();
        if ($usos !== [] && count(self::vigentes($usos)) < count($usos)) {
            $this->soltar('');
        }
    }

    /**
     * La conversación SIP de una llamada que salió a $numero desde $desde (hora unix): lo que se mandó y lo que
     * contestó el proveedor, en orden. Vacío si no salió nada.
     *
     * @param  int  $posicion  cuál de las llamadas a ese número: 0, la primera (dos clientes de prueba pueden
     *                         tener el mismo teléfono, y no terminan en el orden en que se marcaron)
     * @return list<array{hora: int, sale: bool, con: string, linea: string, texto: string}>
     *
     * @throws \RuntimeException si no se pudo leer: no saber no es lo mismo que «no salió nada»
     */
    public function conversacion(string $numero, int $desde, int $posicion = 0): array
    {
        $numero = preg_replace('/\D/', '', $numero);
        if ($numero === '') {
            return [];
        }
        $llamadas = [];
        foreach ($this->lista('sip.msg.request.method = INVITE') as $n => $i) {
            // Solo las que salen y a ese número: «INVITE sip:5512345678@proveedor SIP/2.0».
            if (! $i['sale'] || $i['hora'] < $desde || ! preg_match('/^INVITE sips?:\+?' . $numero . '@/', $i['linea'])) {
                continue;
            }
            // El Call-ID va dentro de un comando de la consola: solo lo que puede traer uno.
            if (! preg_match('/^(?:Call-ID|i):\s*([A-Za-z0-9.@_+-]+)\s*$/mi', $this->mensaje($n), $c) || in_array($c[1], $llamadas, true)) {
                continue;
            }
            $llamadas[] = $c[1];
            if (count($llamadas) > $posicion) {
                break;
            }
        }
        if (! isset($llamadas[$posicion])) {
            return [];
        }
        $mensajes = [];
        foreach (array_slice($this->lista("sip.msg.call-id = {$llamadas[$posicion]}"), 0, self::MAX_MENSAJES, true) as $num => $m) {
            $mensajes[] = $m + ['texto' => self::sinClave($this->mensaje($num))];
        }

        return $mensajes;
    }

    /** Corre $que con un tope de $segundos para cada comando: quien no puede quedarse esperando a la central. */
    public function conEspera(float $segundos, callable $que): mixed
    {
        return $this->ami->conEspera($segundos, fn () => $que($this));
    }

    /** @return array<int, array{hora: int, sale: bool, con: string, linea: string}> */
    private function lista(string $filtro): array
    {
        $salida = $this->ami->comando("pjsip show history where {$filtro}");
        // Vacía también trae su encabezado. Sin él, la consola no contestó (AmiClient da «» si se tarda).
        if (! preg_match('/^(?:No\.\s+Timestamp|<--- History Entry )/m', $salida)) {
            throw new \RuntimeException('la central no enseñó su historial SIP');
        }

        return self::leerLista($salida);
    }

    /** Un mensaje completo del historial, sin el encabezado que le pone Asterisk. */
    private function mensaje(int $numero): string
    {
        $salida = $this->ami->comando("pjsip show history entry {$numero}");

        return trim((string) preg_replace('/^.*?<--- History Entry[^\n]*--->[^\n]*\n/s', '', str_replace("\r", '', $salida)));
    }

    /**
     * `pjsip show history …` → [número => mensaje]. Asterisk lo da como lista, pero cuando el filtro deja UN
     * solo mensaje lo da completo: se leen los dos. Pura: probada en tests/Unit.
     *
     * @return array<int, array{hora: int, sale: bool, con: string, linea: string}>
     */
    public static function leerLista(string $salida): array
    {
        $salida = str_replace("\r", '', $salida);
        $lista = [];
        if (preg_match_all('/^(\d{5,})\s+(\d+)\s+\*?\s*(<==|==>)\s+(\S+)\s+(.*)$/m', $salida, $m, PREG_SET_ORDER)) {
            foreach ($m as $e) {
                $lista[(int) $e[1]] = ['hora' => (int) $e[2], 'sale' => $e[3] === '==>', 'con' => $e[4], 'linea' => trim($e[5])];
            }
        }
        if (preg_match_all('/^<--- History Entry (\d+) (Received from|Sent to) (\S+) at (\d+) --->[^\n]*\n(.*)$/m', $salida, $m, PREG_SET_ORDER)) {
            foreach ($m as $e) {
                $lista[(int) $e[1]] = ['hora' => (int) $e[4], 'sale' => $e[2] === 'Sent to', 'con' => $e[3], 'linea' => trim($e[5])];
            }
        }
        ksort($lista);

        return $lista;
    }

    /** El mensaje sin la respuesta cifrada de la contraseña: con ella se puede adivinar una contraseña débil. */
    public static function sinClave(string $mensaje): string
    {
        return (string) preg_replace('/^((?:Proxy-)?Authorization:.*?\bresponse=")[^"]*"/mi', '$1(oculta)"', $mensaje);
    }

    /** @return array<string, int> */
    private static function vigentes(array $usos): array
    {
        return array_filter($usos, fn ($hasta) => $hasta > time());
    }

    /** @return array<string, int> quién lo usa y hasta cuándo (hora unix) */
    private static function usos(): array
    {
        return (array) Cache::get(self::USOS, []);
    }

    private static function anotar(array $usos): void
    {
        $usos === [] ? Cache::forget(self::USOS) : Cache::put(self::USOS, $usos, now()->addDay());
    }

    /** `pjsip set history on|off|clear`, y que Asterisk confirme que lo hizo. */
    private function mandar(string $que, string $confirma): void
    {
        $dijo = $this->ami->conEspera(self::ESPERA, fn () => $this->ami->comando("pjsip set history {$que}"));
        if (! str_contains($dijo, $confirma)) {
            throw new \RuntimeException("la central no confirmó «pjsip set history {$que}»");
        }
    }

    /** De uno en uno. El candado dura más que los comandos que van dentro. */
    private function conCandado(callable $que): void
    {
        Cache::lock(self::USOS . '.candado', 30)->block(5, $que);
    }
}

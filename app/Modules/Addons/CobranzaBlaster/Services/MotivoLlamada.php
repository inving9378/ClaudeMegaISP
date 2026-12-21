<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

/**
 * Por qué no salió una llamada, en palabras (21-dic, pedido del Sandbox). Antes solo decía «Falló».
 *
 * Lo sabe de dos lados: de la conversación con el proveedor (HistorialSip), que es lo más completo, o, si no
 * se grabó, del código que Asterisk da al colgar y el listener guarda en la bitácora de la llamada (`TechCause`
 * es el código SIP; `Cause`, la causa de telefonía). Pura: probada en tests/Unit.
 */
class MotivoLlamada
{
    /**
     * De la conversación con el proveedor; null si no hay nada que explicar (contestó, o timbró y nadie contestó).
     *
     * @param  list<array{sale: bool, linea: string, texto: string}>  $mensajes
     */
    public static function deSip(array $mensajes): ?string
    {
        $conClave = false;
        $invites = 0;
        $avance = 0;       // la última respuesta 1xx
        $final = null;     // [código, texto, razón]
        foreach ($mensajes as $m) {
            if ($m['sale'] && str_starts_with($m['linea'], 'INVITE ')) {
                $invites++;
                $conClave = (bool) preg_match('/^(?:Proxy-)?Authorization:/mi', $m['texto']);
                $final = null;   // otro intento: vale lo que se conteste a este
                $avance = 0;
                continue;
            }
            if ($m['sale'] || ! preg_match('/^SIP\/2\.0 (\d{3}) ?(.*)$/', $m['linea'], $r)
                || ! preg_match('/^CSeq:\s*\d+\s+INVITE\b/mi', $m['texto'])) {
                continue;
            }
            $codigo = (int) $r[1];
            if ($codigo < 200) {
                $avance = max($avance, $codigo);
                continue;
            }
            $razon = preg_match('/^Reason:.*?\btext="([^"]+)"/mi', $m['texto'], $t) || preg_match('/^Warning:\s*\d+\s+\S+\s+"([^"]+)"/mi', $m['texto'], $t)
                ? trim($t[1]) : null;
            $final = [$codigo, trim($r[2]), $razon];
        }

        if ($invites === 0) {
            return null;
        }
        // El 487 es que la cortó la central, cansada de esperar: lo que cuenta es hasta dónde llegó.
        if ($final === null || $final[0] === 487) {
            return match (true) {
                $avance === 0   => 'El proveedor no contestó: Asterisk le mandó la llamada y no llegó ninguna respuesta. Puede ser la red, el router o que no reconozca la IP desde la que sales.',
                $avance === 100 => 'El proveedor recibió la llamada, pero no la hizo sonar ni dijo por qué.',
                default         => null,   // timbró y nadie contestó
            };
        }
        [$codigo, $texto, $razon] = $final;
        if ($codigo < 300) {
            return null;   // contestó
        }

        return self::explicar($codigo, $texto, $conClave, $razon);
    }

    /**
     * De la bitácora de la llamada, de lo que dejó el listener al colgar. null si no dice nada.
     *
     * @param  iterable<array{evento: string, payload: ?array}>  $eventos  en orden
     */
    public static function deEventos(iterable $eventos): ?string
    {
        $colgo = null;
        foreach ($eventos as $e) {
            $p = (array) ($e['payload'] ?? []);
            if ($e['evento'] === 'HANGUP') {
                $colgo = $p;
            }
        }
        if ($colgo !== null) {
            $sip = (int) ($colgo['TechCause'] ?? 0);
            // El 480 y el 487 los pone Asterisk al cansarse de esperar, aunque el proveedor no haya dicho nada; el 408,
            // cuando no llegó respuesta (comprobado con Asterisk 22.11 y un proveedor que no contesta).
            if (in_array($sip, [480, 487], true)) {
                return null;
            }
            if ($sip === 408) {
                return 'El proveedor no contestó a tiempo (código 408).';
            }
            // También los pone Asterisk cuando no encuentra el servidor del proveedor o no se puede conectar a él.
            if (in_array($sip, [502, 503], true)) {
                return "La llamada no se completó (código {$sip}): el proveedor no la pudo atender, o la central no encontró su servidor.";
            }
            if ($sip >= 300 && $sip < 700) {
                return self::explicar($sip);
            }
            $causa = (int) ($colgo['Cause'] ?? 0);
            // 0 y 16 son un cuelgue normal; 17, ocupado; 18 y 19, no contestó.
            if (! in_array($causa, [0, 16, 17, 18, 19], true)) {
                $dijo = trim((string) ($colgo['Cause-txt'] ?? ''));

                return 'La llamada no se completó: Asterisk anotó «' . ($dijo !== '' ? $dijo : 'sin descripción') . "» (causa {$causa}).";
            }
        }

        return null;
    }

    /** Lo que significa la respuesta del proveedor. $conClave: si la llamada ya llevaba la contraseña (null: no se sabe). */
    public static function explicar(int $codigo, string $texto = '', ?bool $conClave = null, ?string $razon = null): string
    {
        $dijo = '«' . trim("{$codigo} {$texto}") . '»';
        $que = match (true) {
            in_array($codigo, [401, 407], true) => match ($conClave) {
                true    => "El proveedor rechazó el usuario y la contraseña (contestó {$dijo}). Revísalos en Config. VoIP.",
                false   => "El proveedor pidió usuario y contraseña (contestó {$dijo}) y la línea no los mandó. Revisa en Config. VoIP cómo se conecta, o pide al proveedor que autorice la IP.",
                default => "El proveedor no aceptó la línea (contestó {$dijo}): el usuario y la contraseña, o la IP desde la que sales.",
            },
            $codigo === 402 => "El proveedor dice que la cuenta no tiene saldo o crédito (contestó {$dijo}).",
            $codigo === 403 => "El proveedor no permite esta llamada (contestó {$dijo}). Puede ser la cuenta, la IP desde la que sales o el identificador: pregúntale con este registro.",
            in_array($codigo, [404, 410, 484, 604], true) => "El proveedor no encontró el número (contestó {$dijo}). Revisa que esté bien escrito.",
            in_array($codigo, [408, 504], true) => "El proveedor no pudo entregar la llamada a tiempo (contestó {$dijo}).",
            $codigo === 480 => "El teléfono no está disponible (el proveedor contestó {$dijo}).",
            in_array($codigo, [415, 488, 606], true) => "El proveedor no aceptó el audio que ofrece la central (contestó {$dijo}).",
            in_array($codigo, [486, 600], true) => "El teléfono está ocupado (el proveedor contestó {$dijo}).",
            $codigo === 603 => "La llamada fue rechazada (el proveedor contestó {$dijo}).",
            $codigo >= 500 && $codigo < 600 => "El proveedor contestó {$dijo}: es un error de su servidor. Copia el registro y mándaselo.",
            default => "El proveedor rechazó la llamada (contestó {$dijo}).",
        };

        return $razon ? "{$que} Motivo que dio: «{$razon}»." : $que;
    }
}

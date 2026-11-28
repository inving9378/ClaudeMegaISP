<?php

namespace App\Services\Ensayo;

use Illuminate\Database\ConnectionInterface;

/**
 * #1998 — busca lo que la lista de campos pudo dejar fuera. Solo lee, y solo devuelve
 * nombres de columna y conteos: NUNCA un valor.
 */
class RevisionColumnas
{
    private const NOMBRE_SOSPECHOSO = '/(e?mail|correo|phone|tel[eé]fono|^tel|celular|whatsapp|client_?name|cliente_nombre|apellido|father_last|mother_last|rfc|curp|nss|clabe|passw|secret|token|address|direcci|^calle|street|titular|contacto|firma|signature|photo|foto)/i';

    private const CORREO_REAL = '[A-Za-z0-9._%+-]+@(?!ejemplo\.invalid)[A-Za-z0-9-]+\.[A-Za-z]{2,}';

    /** Diez dígitos seguidos o en bloques 3-3-4. Los falsos empiezan en 55 y se descartan. */
    private const TELEFONO = '/(?<![\d.\-])(?!55\d{8})\d{3}[ -]?\d{3}[ -]?\d{4}(?![\d.\-])/';

    private const TIPOS = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json'];

    public function __construct(private Anonimizador $anonimizador, private array $lista) {}

    /** @return list<array{tabla:string,columna:string,por_nombre:bool,correos:int,telefonos:int}> */
    public function pendientes(ConnectionInterface $db, int $muestra = 200): array
    {
        $esquema = $this->anonimizador->esquema($db); // pasa por la guarda
        $vaciadas = array_flip($this->lista['vaciar']);
        $patron = $this->lista['vaciar_patron'] ?? null;
        $hallazgos = [];

        foreach ($esquema as $tabla => $columnas) {
            if (isset($vaciadas[$tabla]) || ($patron && preg_match($patron, $tabla))) {
                continue;
            }
            foreach ($columnas as $columna => $info) {
                if (isset($this->lista['columnas'][$tabla][$columna]) || ! in_array($info['tipo'], self::TIPOS, true)) {
                    continue;
                }

                $valores = $db->select(
                    "select `{$columna}` v from `{$tabla}` where `{$columna}` is not null limit " . max(1, $muestra)
                );
                $correos = $telefonos = 0;
                foreach ($valores as $fila) {
                    $texto = substr((string) $fila->v, 0, 4000);
                    $correos += preg_match('/' . self::CORREO_REAL . '/', $texto);
                    $telefonos += preg_match(self::TELEFONO, $texto);
                }

                // Una columna sospechosa por nombre pero sin datos no aporta nada al reporte.
                $porNombre = $valores !== [] && preg_match(self::NOMBRE_SOSPECHOSO, $columna) === 1;
                if ($porNombre || $correos || $telefonos) {
                    $hallazgos[] = compact('tabla', 'columna', 'correos', 'telefonos') + ['por_nombre' => $porNombre];
                }
            }
        }

        return $hallazgos;
    }
}

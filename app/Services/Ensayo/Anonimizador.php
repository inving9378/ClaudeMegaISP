<?php

namespace App\Services\Ensayo;

use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;

/**
 * #1998 — sustituye los datos personales de la base de ensayo según `config('ensayo')`.
 *
 * Cada valor falso sale de un HMAC del valor original (normalizado) con una sal que no está en
 * el repo: el mismo original produce el mismo falso en todas las tablas, así las ligas por usuario
 * o teléfono siguen cuadrando. IDs, relaciones y coordenadas no se tocan.
 */
class Anonimizador
{
    /** `{h}` = SHA2 del original con la sal. Los métodos sin `{h}` escriben un valor fijo. */
    private const METODOS = [
        'persona' => "CONCAT('Persona ', SUBSTR({h},1,8))",
        'apellido' => "CONCAT('Apellido', SUBSTR({h},1,6))",
        'empresa' => "CONCAT('Empresa ', SUBSTR({h},1,8))",
        'usuario' => "CONCAT('u', SUBSTR({h},1,14))",
        'correo' => "CONCAT('c', SUBSTR({h},1,12), '@ejemplo.invalid')",
        'telefono' => "CONCAT('55', LPAD(MOD(CONV(SUBSTR({h},1,12),16,10), 100000000), 8, '0'))",
        'direccion' => "CONCAT('Calle ', SUBSTR({h},1,6))",
        'numero' => 'MOD(CONV(SUBSTR({h},1,6),16,10), 900) + 100',
        'documento' => 'UPPER(SUBSTR({h},1,12))',
        'secreto' => 'SUBSTR({h},1,16)',
        'archivo' => "CONCAT('ensayo/', SUBSTR({h},1,16))",
        'clabe' => "LPAD(CONV(SUBSTR({h},1,13),16,10), 18, '0')",
        'cuatro_digitos' => "'0000'",
        'codigo_postal' => "'00000'",
        'rfc' => "'XAXX010101000'",
        'curp' => "'XEXX010101HNEXXXA4'",
        'fecha' => "'1990-01-01'",
        'texto' => "'[anonimizado]'",
        'json' => "'{}'",
        // Ni bcrypt ni base64 válido: ninguna contraseña la satisface.
        'clave_inutil' => "'!'",
        'nulo' => null,
    ];

    private const TIPOS_TEXTO = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];

    public function __construct(
        private GuardaBaseEnsayo $guarda,
        private array $lista,
        private string $sal,
    ) {}

    public static function metodos(): array
    {
        return array_keys(self::METODOS);
    }

    /** Huella de lo que se aprueba: qué se vacía, qué se sustituye, cómo y qué se conserva. */
    public function huella(): string
    {
        $aprobable = array_intersect_key($this->lista, array_flip(['vaciar', 'vaciar_patron', 'columnas', 'conservar']));

        return substr(hash('sha256', json_encode([$aprobable, self::METODOS])), 0, 16);
    }

    /**
     * Qué haría la ejecución en esta base. Solo lee.
     *
     * @return array{vaciar: array<string,int>, columnas: list<array>, ausentes: list<string>}
     */
    public function plan(ConnectionInterface $db): array
    {
        $this->guarda->exigir($db);
        $esquema = $this->esquema($db);
        $plan = ['vaciar' => [], 'columnas' => [], 'ausentes' => []];

        foreach ($this->tablasAVaciar($esquema) as $tabla) {
            if (! isset($esquema[$tabla])) {
                $plan['ausentes'][] = $tabla;
                continue;
            }
            $plan['vaciar'][$tabla] = (int) $db->selectOne("select count(*) n from `{$tabla}`")->n;
        }

        foreach ($this->lista['columnas'] as $tabla => $columnas) {
            if (isset($plan['vaciar'][$tabla])) {
                continue;
            }
            foreach ($columnas as $columna => $metodo) {
                if (! array_key_exists($metodo, self::METODOS)) {
                    throw new InvalidArgumentException("Método desconocido «{$metodo}» en {$tabla}.{$columna}.");
                }
                $info = $esquema[$tabla][$columna] ?? null;
                if ($info === null) {
                    $plan['ausentes'][] = "{$tabla}.{$columna}";
                    continue;
                }
                $plan['columnas'][] = [
                    'tabla' => $tabla,
                    'columna' => $columna,
                    'metodo' => $metodo,
                    'filas' => (int) $db->selectOne("select count(*) n from `{$tabla}` where " . $this->condicion($columna, $info))->n,
                    'info' => $info,
                ];
            }
        }

        return $plan;
    }

    /** Escribe. Vuelve a pasar por la guarda a través de plan(). */
    public function aplicar(ConnectionInterface $db): array
    {
        $plan = $this->plan($db);
        $db->statement('set foreign_key_checks = 0');

        try {
            foreach (array_keys($plan['vaciar']) as $tabla) {
                $db->delete("delete from `{$tabla}`");
            }
            foreach ($plan['columnas'] as $c) {
                if ($c['filas'] === 0) {
                    continue;
                }
                [$expresion, $parametros] = $this->expresion($c['columna'], $c['metodo'], $c['info']);
                $db->update(
                    "update `{$c['tabla']}` set `{$c['columna']}` = {$expresion} where " . $this->condicion($c['columna'], $c['info']),
                    $parametros
                );
            }
        } finally {
            $db->statement('set foreign_key_checks = 1');
        }

        return $plan;
    }

    private function expresion(string $columna, string $metodo, array $info): array
    {
        $sql = self::METODOS[$metodo];

        if ($sql === null) {
            return [$info['nula'] ? 'null' : "''", []];
        }

        $parametros = [];
        if (str_contains($sql, '{h}')) {
            $sql = str_replace('{h}', "SHA2(CONCAT(?, LOWER(TRIM(`{$columna}`))), 256)", $sql);
            $parametros[] = $this->sal;
        }

        if ($info['largo'] !== null && in_array($info['tipo'], self::TIPOS_TEXTO, true)) {
            $sql = "LEFT({$sql}, {$info['largo']})";
        }

        return [$sql, $parametros];
    }

    /** Los vacíos se quedan vacíos. Comparar una fecha o un JSON contra '' falla en modo estricto. */
    private function condicion(string $columna, array $info): string
    {
        $noNulo = "`{$columna}` is not null";

        return in_array($info['tipo'], self::TIPOS_TEXTO, true) ? "{$noNulo} and `{$columna}` <> ''" : $noNulo;
    }

    private function tablasAVaciar(array $esquema): array
    {
        $porPatron = empty($this->lista['vaciar_patron'])
            ? []
            : preg_grep($this->lista['vaciar_patron'], array_keys($esquema));

        return array_values(array_unique(array_merge($this->lista['vaciar'], $porPatron)));
    }

    /** @return array<string, array<string, array{tipo:string,largo:?int,nula:bool}>> */
    public function esquema(ConnectionInterface $db): array
    {
        $this->guarda->exigir($db);

        $filas = $db->select(
            "select c.table_name t, c.column_name c, c.data_type d, c.character_maximum_length l, c.is_nullable n
             from information_schema.columns c
             join information_schema.tables x on x.table_schema = c.table_schema and x.table_name = c.table_name
             where c.table_schema = database() and x.table_type = 'BASE TABLE'
             order by c.table_name, c.ordinal_position"
        );

        $esquema = [];
        foreach ($filas as $f) {
            $esquema[$f->t][$f->c] = [
                'tipo' => strtolower($f->d),
                'largo' => $f->l === null ? null : (int) $f->l,
                'nula' => $f->n === 'YES',
            ];
        }

        return $esquema;
    }
}

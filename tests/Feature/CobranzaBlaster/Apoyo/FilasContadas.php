<?php

namespace Tests\Feature\CobranzaBlaster\Apoyo;

/**
 * Cuenta cuántas filas trae cada consulta a PHP (12-dic): se pone como clase de los statements de la
 * conexión (PDO::ATTR_STATEMENT_CLASS). Sirve para probar que el Dashboard ya no trae todo el rango.
 */
class FilasContadas extends \PDOStatement
{
    /** @var array<int, array{sql: string, filas: int}> */
    public static array $consultas = [];

    protected function __construct()
    {
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $filas = parent::fetchAll($mode, ...$args);
        self::$consultas[] = ['sql' => $this->queryString, 'filas' => count($filas)];

        return $filas;
    }

    /** Lo más que trajo una sola consulta a las tablas de Campañas. */
    public static function maximoDeCampanas(): int
    {
        return (int) collect(self::$consultas)
            ->filter(fn ($c) => str_contains($c['sql'], 'cobranza_'))
            ->max('filas');
    }
}

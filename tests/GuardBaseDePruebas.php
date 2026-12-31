<?php

namespace Tests;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

/**
 * EL CANDADO DE LA BASE DE PRUEBAS (incidente del 2026-08-25).
 *
 * ── QUÉ PASÓ ────────────────────────────────────────────────────────────────────────────────────
 *
 * `phpunit.xml` declaraba `DB_DATABASE=megaisp` — la base de DEV, la misma que usa la app — y
 * `Tests\TestCase::setUp()` corre `migrate:fresh --seed`. Es decir: correr la suite borraba dev
 * entera, y era la configuración por defecto del repo. El 2026-08-25 a las 18:14 una terminal del
 * circuito corrió phpunit mientras trabajaba el item #171 y `megaisp` quedó en **0 tablas**: el
 * `migrate` de vuelta no reconstruyó nada porque el guardrail de migraciones (fail-closed,
 * commiteado minutos antes en ese mismo worktree) no podía leer la tabla `migrations`… que el
 * propio `migrate:fresh` acababa de borrar.
 *
 * ── POR QUÉ UN CANDADO Y NO SÓLO CORREGIR EL XML ────────────────────────────────────────────────
 *
 * Cambiar `phpunit.xml` arregla el caso de hoy y se cae solo el día que alguien lo edite, restaure
 * un `phpunit.xml` viejo, exporte `DB_DATABASE` en su shell o corra la suite con otro archivo de
 * configuración. El XML es la CONFIGURACIÓN; esto es el CANDADO. Misma forma que el resto del
 * circuito: la regla vive UNA vez, y se aplica en el único punto por el que pasa todo test que
 * llega a tocar la base (`Tests\CreatesApplication::createApplication()`), no repartida en cada
 * clase base — que es justo como se cayó la regla que sí existía (estaba en la memoria de CC, y
 * las seis terminales no leen esa memoria).
 *
 * ── LA REGLA ────────────────────────────────────────────────────────────────────────────────────
 *
 * El nombre de la base contra la que corre la suite tiene que terminar en `_test` (o ser SQLite en
 * memoria, que no puede destruir nada). **No hay lista de excepciones a propósito:** una lista de
 * excepciones se llena, y basta una entrada mal puesta para volver al 18:14.
 *
 * Si el nombre no se puede determinar, se BLOQUEA. No saber contra qué base se va a correr
 * `migrate:fresh --seed` es exactamente el caso peligroso, no uno benigno.
 */
final class GuardBaseDePruebas
{
    /** Lo que hace que una base sea de pruebas: su nombre lo dice. */
    public const SUFIJO_OBLIGATORIO = '_test';

    /** SQLite en memoria no tiene nada que destruir; es el único nombre que pasa sin sufijo. */
    public const EN_MEMORIA = ':memory:';

    /**
     * #1054 — base aparte para las pruebas que recrean la base (RefreshDatabase/DatabaseMigrations):
     * su `migrate:fresh` ya no borra los datos de catálogo de `megaisp_test`. La crea root de MySQL
     * una vez; ver docs/bitacora/2026-10-30-item-1054.md.
     */
    public const BASE_QUE_SE_RECREA = 'megaisp_fresh_test';

    /**
     * Bases de pruebas POR TERMINAL (20-nov, script `deploy/circuito/bases-prueba-por-terminal.sh` que
     * corrió Irving como root). Antes las seis terminales compartían `megaisp_test` y un solo candado:
     * las pruebas corrían de una en una y las vueltas se cortaban por tiempo esperando turno.
     *
     * Dentro de un slot del circuito (`/home/meganet/circuito/wt-N`) la suite usa SOLO
     * `megaisp_wtN_test` (o `megaisp_wtN_fresh_test` para las que recrean la base) y rechaza
     * cualquier otra, incluida la compartida. Fuera de los slots nada cambia.
     * `MEGAISP_TERMINAL=wt-N` sirve para verificar una base desde fuera de su slot; dentro de un slot,
     * si no coincide con la carpeta, se bloquea.
     */
    public const PATRON_SLOT = '#/circuito/wt-([1-6])(?:/|$)#';

    /** Número de terminal (1–6) del árbol que corre la suite, o null si no es un slot del circuito. */
    public static function terminalActual(string $raizDelArbol): ?int
    {
        $raiz = realpath($raizDelArbol) ?: $raizDelArbol;
        $porCarpeta = preg_match(self::PATRON_SLOT, $raiz, $m) ? (int) $m[1] : null;
        $porEntorno = preg_match('/^wt-([1-6])$/', (string) getenv('MEGAISP_TERMINAL'), $e) ? (int) $e[1] : null;

        if ($porCarpeta !== null && $porEntorno !== null && $porCarpeta !== $porEntorno) {
            throw new RuntimeException("SUITE DETENIDA: el árbol es del slot wt-{$porCarpeta} pero MEGAISP_TERMINAL dice wt-{$porEntorno}.");
        }

        return $porCarpeta ?? $porEntorno;
    }

    /** La única base que puede usar la terminal N. */
    public static function baseDeTerminal(int $terminal, bool $recreaLaBase): string
    {
        return $recreaLaBase ? "megaisp_wt{$terminal}_fresh_test" : "megaisp_wt{$terminal}_test";
    }

    /** Dentro de un slot, la base tiene que ser EXACTAMENTE la suya; nunca la compartida ni la de otra terminal. */
    public static function verificarTerminal(?int $terminal, ?string $nombre, bool $recreaLaBase): void
    {
        if ($terminal === null) {
            return;
        }
        $esperada = self::baseDeTerminal($terminal, $recreaLaBase);
        if (trim((string) $nombre) !== $esperada) {
            throw new RuntimeException("SUITE DETENIDA: la terminal wt-{$terminal} solo puede usar {$esperada}; la configurada es " . (trim((string) $nombre) ?: '(no se pudo determinar)') . '.');
        }
    }

    /**
     * ¿Este nombre de base es seguro para una suite que corre `migrate:fresh`?
     *
     * `null`/vacío devuelve false a propósito (fail-closed): la ausencia de dato NO es permiso.
     */
    public static function esBaseDePruebas(?string $nombre): bool
    {
        $nombre = trim((string) $nombre);

        if ($nombre === '') {
            return false;
        }

        if ($nombre === self::EN_MEMORIA) {
            return true;
        }

        return str_ends_with($nombre, self::SUFIJO_OBLIGATORIO);
    }

    /**
     * Bloquea si el nombre no es de una base de pruebas. Lanza — no `exit` — para que el fallo se
     * vea como un error de la suite y no como una corrida verde a medias.
     */
    public static function verificar(?string $nombre): void
    {
        if (self::esBaseDePruebas($nombre)) {
            return;
        }

        throw new RuntimeException(self::mensaje($nombre));
    }

    /**
     * El nombre DEFINITIVO sale de la app ya arrancada (`config`), no de `getenv`: para cuando esto
     * corre, phpunit ya aplicó su bloque `<php><env>`, el `.env` ya se leyó y cualquier override
     * ya está resuelto. Preguntarle al entorno daría una respuesta distinta a la que usará el
     * migrador, y una comprobación que mira otra cosa que el peligro no es una comprobación.
     */
    public static function verificarApp(Application $app, ?int $terminal = null, bool $recreaLaBase = false): void
    {
        $config = $app->make('config');
        $conexion = (string) $config->get('database.default');
        $nombre = $config->get("database.connections.{$conexion}.database");

        self::verificar($nombre);
        self::verificarTerminal($terminal, $nombre, $recreaLaBase);
    }

    /** Resultado ya comprobado en este proceso (la suite crea la app una vez por prueba). */
    private static bool $catalogoVerificado = false;

    /**
     * #2990 — chequeo previo del catálogo: una base de pruebas que NO se recrea (p. ej. `megaisp_test`
     * con DatabaseTransactions) depende de que `permissions` y `roles` tengan filas. Con 0, las
     * pruebas fallan con 403/errores falsos y nadie sabe por qué (#2985). Solo LEE y avisa: no siembra.
     * Si no se puede consultar (sin conexión, tabla ausente) no bloquea: eso lo reportará la prueba.
     */
    public static function verificarCatalogo(Application $app): void
    {
        if (self::$catalogoVerificado) {
            return;
        }
        try {
            $db = $app->make('db');
            $permisos = (int) $db->table('permissions')->count();
            $roles = (int) $db->table('roles')->count();
        } catch (\Throwable $e) {
            return;
        }
        if ($permisos > 0 && $roles > 0) {
            self::$catalogoVerificado = true;

            return;
        }
        $base = (string) $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');

        throw new RuntimeException(implode(PHP_EOL, [
            '',
            "  SUITE DETENIDA: la base de pruebas {$base} tiene permissions={$permisos} y roles={$roles}.",
            '  Sin catálogo de permisos/roles las pruebas fallan por motivos falsos (403, rol inexistente).',
            '  Qué hacer: sembrar el catálogo en la base de pruebas (nunca en dev/prod), p. ej.',
            '    DB_DATABASE='.$base.' php artisan db:seed --force',
            '  o correr la suite en una base que sí lo tenga (la de tu terminal, megaisp_wtN_test).',
            '',
        ]));
    }

    private static function mensaje(?string $nombre): string
    {
        $visto = trim((string) $nombre) === '' ? '(no se pudo determinar)' : $nombre;

        return implode(PHP_EOL, [
            '',
            '  ╔══════════════════════════════════════════════════════════════════════════════╗',
            '  ║  SUITE DETENIDA: la base configurada NO es una base de pruebas.              ║',
            '  ╚══════════════════════════════════════════════════════════════════════════════╝',
            '',
            "  Base configurada: {$visto}",
            '  Requisito:        el nombre debe terminar en "'.self::SUFIJO_OBLIGATORIO.'" (o ser '.self::EN_MEMORIA.').',
            '',
            '  Tests\TestCase::setUp() corre `migrate:fresh --seed`, y RefreshDatabase hace lo',
            '  mismo: correr la suite contra la base de la app la deja en cero. Así se perdió',
            '  `megaisp` el 2026-08-25 18:14.',
            '',
            '  Qué hacer:',
            '    1. `phpunit.xml` debe declarar <env name="DB_DATABASE" value="megaisp_test"/>.',
            '    2. Si la base no existe (hace falta root de MySQL, una sola vez):',
            '         CREATE DATABASE megaisp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;',
            '         GRANT ALL PRIVILEGES ON megaisp_test.* TO \'megaisp_user\'@\'localhost\';',
            '',
            '  Este candado NO se salta editando el XML: vive en tests/GuardBaseDePruebas.php.',
            '',
        ]);
    }
}

<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        // Terminal del circuito (slot /home/meganet/circuito/wt-N) o null fuera de los slots.
        $terminal = GuardBaseDePruebas::terminalActual(dirname(__DIR__));

        self::esperarTurnoDePruebas($terminal);
        self::esperarTurnoPesado();

        $app = require __DIR__.'/../bootstrap/app.php';

        // Las pruebas que RECREAN la base (RefreshDatabase / DatabaseMigrations) van a su propia base:
        // `migrate:fresh` borraba los datos de catálogo de `megaisp_test`, de los que dependen las
        // pruebas con DatabaseTransactions (#1054). Si esa base no existe, fallan sin tocar nada.
        $recreaLaBase = array_intersect(
            [\Illuminate\Foundation\Testing\RefreshDatabase::class, \Illuminate\Foundation\Testing\DatabaseMigrations::class],
            class_uses_recursive($this)
        ) !== [];

        // Primera revisión, en cuanto se lee la configuración y antes de registrar los
        // providers: ninguno alcanza a abrir una conexión a una base que no es de pruebas.
        $app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($recreaLaBase, $terminal) {
            $conexion = (string) $app['config']->get('database.default');
            if ($terminal !== null) {
                // Cada terminal, SU base (20-nov): nunca la compartida ni la de otra terminal.
                $base = GuardBaseDePruebas::baseDeTerminal($terminal, $recreaLaBase);
                $app['config']->set("database.connections.{$conexion}.database", $base);
                // Los subprocesos (artisan desde una prueba) heredan la misma base.
                putenv("DB_DATABASE={$base}");
                $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $base;
            } elseif ($recreaLaBase) {
                $app['config']->set("database.connections.{$conexion}.database", GuardBaseDePruebas::BASE_QUE_SE_RECREA);
            }
            GuardBaseDePruebas::verificarApp($app, $terminal, $recreaLaBase);
        });

        $app->make(Kernel::class)->bootstrap();

        // EL CANDADO DE LA BASE DE PRUEBAS. Va aquí, y no en Tests\TestCase, porque éste es el
        // ÚNICO punto por el que pasan las dos familias de tests del repo: las que extienden
        // Tests\TestCase (cuyo setUp corre `migrate:fresh --seed`) y las que extienden la
        // TestCase de Illuminate usando este trait (varias de ésas usan RefreshDatabase, que
        // hace exactamente lo mismo). Ponerlo en la clase base habría dejado fuera a la mitad.
        //
        // Segunda revisión, DESPUÉS del bootstrap y ANTES de devolver la app: cubre un provider
        // que cambie la conexión al arrancar, y todavía no corrió `setUpTraits()`, que es donde
        // RefreshDatabase dispara el migrate. Ver tests/GuardBaseDePruebas.php.
        GuardBaseDePruebas::verificarApp($app, $terminal, $recreaLaBase);

        // #2990: las bases que no se recrean necesitan su catálogo de permisos/roles (solo lee y avisa).
        if (! $recreaLaBase) {
            GuardBaseDePruebas::verificarCatalogo($app);
        }

        return $app;
    }

    /** Modo revisión (#3162): una vez por proceso, después del candado de la base. Ver TurnoPesado. */
    private static function esperarTurnoPesado(): void
    {
        if (! array_key_exists('__megaisp_turno_pesado', $GLOBALS)) {
            $GLOBALS['__megaisp_turno_pesado'] = TurnoPesado::tomar(
                getenv('MEGAISP_RUNTIME_CIRCUITO') ?: '/home/meganet/circuito'
            );
        }
    }

    /**
     * Candado ENTRE PROCESOS de la suite. `megaisp_test` y `megaisp_fresh_test` son una sola base cada
     * una, compartida por todas las terminales del circuito y las sesiones; cada corrida la reconstruye
     * o la llena, así que dos `php artisan test` a la vez se borran datos entre sí y dan fallas falsas
     * (pasó el 13-nov con dos terminales de la serie del site, #1399). Se toma una vez por proceso y lo
     * suelta el sistema al terminar el proceso; la siguiente corrida espera su turno en vez de chocar.
     * Ruta: `MEGAISP_CANDADO_PRUEBAS` o `<tmp>/megaisp-pruebas.lock`. Desde el 20-nov cada terminal del
     * circuito tiene su base y su candado (`<tmp>/megaisp-pruebas-wtN.lock`): ya no esperan unas a otras.
     */
    private static function esperarTurnoDePruebas(?int $terminal = null): void
    {
        // UNA vez por PROCESO, no por clase: un `static` dentro de un método de trait es una copia por
        // cada clase que usa el trait (Tests\TestCase y las que usan CreatesApplication directo), y la
        // segunda clase volvía a pedir el candado con otro descriptor y se bloqueaba a sí misma.
        if (array_key_exists('__megaisp_candado_pruebas', $GLOBALS)) {
            return;
        }
        $ruta = getenv('MEGAISP_CANDADO_PRUEBAS')
            ?: sys_get_temp_dir() . ($terminal !== null ? "/megaisp-pruebas-wt{$terminal}.lock" : '/megaisp-pruebas.lock');
        $candado = @fopen($ruta, 'c');
        $GLOBALS['__megaisp_candado_pruebas'] = $candado ?: true;
        if ($candado === false) {
            return; // sin archivo no hay candado posible; se corre como antes
        }
        if (! flock($candado, LOCK_EX | LOCK_NB)) {
            fwrite(STDERR, "\n[pruebas] Otra corrida usa la base de pruebas; esperando turno ({$ruta})…\n");
            flock($candado, LOCK_EX);
        }
    }
}
